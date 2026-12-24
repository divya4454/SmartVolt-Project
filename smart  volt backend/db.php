<?php
/**
 * SmartVolt+ Database & Supabase Integration Layer
 *
 * Uses direct PostgreSQL PDO (when ext-pdo_pgsql is enabled) and falls back
 * transparently to Supabase PostgREST over HTTPS. Auth operations always
 * integrate with Supabase Auth (/auth/v1/*) so accounts stay in sync across
 * web, PHP, and Android clients.
 */

require_once __DIR__ . '/config.php';

/**
 * Normalize PostgreSQL / JSON boolean values.
 */
function to_bool($val): bool
{
    if (is_bool($val)) {
        return $val;
    }
    if (is_int($val)) {
        return $val === 1;
    }
    $str = strtolower(trim((string)$val));
    return in_array($str, ['1', 't', 'true', 'yes', 'on'], true);
}

/**
 * Execute an HTTP request against Supabase (uses cURL, with stream fallback).
 */
function supabase_http(
    string $method,
    string $path,
    ?array $body = null,
    ?string $bearerToken = null,
    array $extraHeaders = [],
    bool $useSecret = false
): array {
    $url = rtrim(SUPABASE_URL, '/') . $path;
    $apiKey = $useSecret ? SUPABASE_SECRET_KEY : SUPABASE_PUBLISHABLE_KEY;

    $headers = [
        'apikey: ' . $apiKey,
        'Content-Type: application/json',
        'Accept: application/json',
    ];
    if ($bearerToken !== null && $bearerToken !== '') {
        $headers[] = 'Authorization: Bearer ' . $bearerToken;
    } elseif ($useSecret) {
        $headers[] = 'Authorization: Bearer ' . SUPABASE_SECRET_KEY;
    }
    foreach ($extraHeaders as $h) {
        $headers[] = $h;
    }

    $payload = $body !== null ? json_encode($body) : null;
    $status = 0;
    $raw = '';
    $err = '';

    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, strtoupper($method));
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_TIMEOUT, 20);
        if ($payload !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
        }
        $resp = curl_exec($ch);
        if ($resp === false) {
            $err = curl_error($ch);
        } else {
            $raw = $resp;
        }
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
    } else {
        $opts = [
            'http' => [
                'method' => strtoupper($method),
                'header' => implode("\r\n", $headers),
                'ignore_errors' => true,
                'timeout' => 20,
            ],
        ];
        if ($payload !== null) {
            $opts['http']['content'] = $payload;
        }
        $ctx = stream_context_create($opts);
        $resp = @file_get_contents($url, false, $ctx);
        if ($resp === false) {
            $err = 'Unable to connect to Supabase endpoint.';
        } else {
            $raw = $resp;
        }
        if (!empty($http_response_header) && preg_match('#HTTP/\S+\s+(\d{3})#', $http_response_header[0], $m)) {
            $status = (int)$m[1];
        }
    }

    $decoded = null;
    if ($raw !== '') {
        $decoded = json_decode($raw, true);
    }

    return [
        'status' => $status,
        'data' => $decoded,
        'raw' => $raw,
        'error' => $err,
    ];
}

/**
 * Generate a standard RFC 4122 UUID v4 string.
 */
function generate_uuid(): string
{
    $data = random_bytes(16);
    $data[6] = chr((ord($data[6]) & 0x0f) | 0x40);
    $data[8] = chr((ord($data[8]) & 0x3f) | 0x80);
    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
}

/**
 * Return a cached MySQL PDO connection for local XAMPP (throws friendly error on failure).
 */
function get_mysql_pdo(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
        MYSQL_HOST,
        MYSQL_PORT,
        MYSQL_DB
    );
    $pdo = new PDO($dsn, MYSQL_USER, MYSQL_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    return $pdo;
}

/**
 * Return a cached PostgreSQL PDO connection if pdo_pgsql is available & reachable.
 */
function get_pg_pdo(): ?PDO
{
    static $attempted = false;
    static $pdo = null;

    if ($attempted) {
        return $pdo;
    }
    $attempted = true;

    if (!extension_loaded('pdo_pgsql')) {
        return null;
    }

    try {
        $dsn = sprintf(
            'pgsql:host=%s;port=%s;dbname=%s;sslmode=require',
            DB_HOST,
            DB_PORT,
            DB_NAME
        );
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_TIMEOUT => 5,
        ]);
    } catch (Throwable $e) {
        $pdo = null;
    }

    return $pdo;
}

/**
 * Helper to pick auth token for PostgREST calls.
 */
function rest_token(): ?string
{
    return $_SESSION['access_token'] ?? null;
}

/**
 * Extract readable error message from Supabase Auth/REST response.
 */
function extract_supabase_error(array $res, string $fallback = 'Operation failed.'): string
{
    if (!empty($res['error'])) {
        return $res['error'];
    }
    $d = $res['data'];
    if (is_array($d)) {
        foreach (['msg', 'error_description', 'message', 'error'] as $k) {
            if (!empty($d[$k]) && is_string($d[$k])) {
                return $d[$k];
            }
        }
    }
    return $fallback;
}

/* ============================================================================
 * AUTHENTICATION (Supabase Auth /auth/v1/*)
 * ========================================================================== */

function auth_signup(string $email, string $password, string $fullName, string $phone, string $homeType): array
{
    if (DB_DRIVER === 'mysql') {
        try {
            $pdo = get_mysql_pdo();
            $normEmail = strtolower(trim($email));

            $chk = $pdo->prepare('SELECT id FROM users WHERE email = :email LIMIT 1');
            $chk->execute([':email' => $normEmail]);
            if ($chk->fetch()) {
                return ['ok' => false, 'error' => 'An account with this email already exists.'];
            }

            $userId = generate_uuid();
            $hash = password_hash($password, PASSWORD_DEFAULT);

            $pdo->beginTransaction();
            $insUser = $pdo->prepare('INSERT INTO users (id, email, password_hash) VALUES (:id, :email, :hash)');
            $insUser->execute([
                ':id' => $userId,
                ':email' => $normEmail,
                ':hash' => $hash,
            ]);

            $insProf = $pdo->prepare(
                'INSERT INTO profiles (id, full_name, phone_number, home_type, tariff)
                 VALUES (:id, :full_name, :phone_number, :home_type, :tariff)'
            );
            $insProf->execute([
                ':id' => $userId,
                ':full_name' => $fullName,
                ':phone_number' => $phone,
                ':home_type' => $homeType,
                ':tariff' => DEFAULT_TARIFF,
            ]);
            $pdo->commit();

            return [
                'ok' => true,
                'user' => [
                    'id' => $userId,
                    'email' => $normEmail,
                    'user_metadata' => [
                        'full_name' => $fullName,
                        'phone_number' => $phone,
                        'home_type' => $homeType,
                    ],
                ],
                'access_token' => 'local-mysql',
                'refresh_token' => '',
            ];
        } catch (Throwable $e) {
            if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            return ['ok' => false, 'error' => 'Database error: ' . $e->getMessage()];
        }
    }

    $res = supabase_http('POST', '/auth/v1/signup', [
        'email' => $email,
        'password' => $password,
        'data' => [
            'full_name' => $fullName,
            'phone_number' => $phone,
            'home_type' => $homeType,
        ],
    ]);

    if ($res['status'] < 200 || $res['status'] >= 300 || !is_array($res['data'])) {
        return ['ok' => false, 'error' => extract_supabase_error($res, 'Registration failed.')];
    }

    $data = $res['data'];
    $user = $data['user'] ?? ($issetId = isset($data['id']) ? $data : null);
    $accessToken = $data['access_token'] ?? null;

    if (!empty($user['id'])) {
        // Ensure a corresponding row exists in public.profiles
        db_upsert_profile($user['id'], [
            'full_name' => $fullName,
            'phone_number' => $phone,
            'home_type' => $homeType,
            'tariff' => DEFAULT_TARIFF,
        ], $accessToken);
    }

    return [
        'ok' => true,
        'user' => $user,
        'access_token' => $accessToken,
        'refresh_token' => $data['refresh_token'] ?? null,
    ];
}

function auth_login(string $email, string $password): array
{
    if (DB_DRIVER === 'mysql') {
        try {
            $pdo = get_mysql_pdo();
            $normEmail = strtolower(trim($email));

            $stmt = $pdo->prepare(
                'SELECT u.id, u.email, u.password_hash, p.full_name, p.phone_number, p.home_type
                 FROM users u
                 LEFT JOIN profiles p ON p.id = u.id
                 WHERE u.email = :email
                 LIMIT 1'
            );
            $stmt->execute([':email' => $normEmail]);
            $row = $stmt->fetch();

            if (!$row || !password_verify($password, (string)$row['password_hash'])) {
                return ['ok' => false, 'error' => 'Invalid email or password.'];
            }

            $_SESSION['access_token'] = 'local-mysql';
            $_SESSION['refresh_token'] = '';
            $_SESSION['user'] = [
                'id' => $row['id'],
                'email' => $row['email'],
                'user_metadata' => [
                    'full_name' => $row['full_name'] ?? 'User',
                    'phone_number' => $row['phone_number'] ?? '',
                    'home_type' => $row['home_type'] ?? 'Apartment',
                ],
            ];

            return ['ok' => true, 'user' => $_SESSION['user']];
        } catch (Throwable $e) {
            return ['ok' => false, 'error' => 'Database error: ' . $e->getMessage()];
        }
    }

    $res = supabase_http('POST', '/auth/v1/token?grant_type=password', [
        'email' => $email,
        'password' => $password,
    ]);

    if ($res['status'] < 200 || $res['status'] >= 300 || empty($res['data']['access_token'])) {
        return ['ok' => false, 'error' => extract_supabase_error($res, 'Invalid email or password.')];
    }

    $data = $res['data'];
    $_SESSION['access_token'] = $data['access_token'];
    $_SESSION['refresh_token'] = $data['refresh_token'] ?? '';
    $_SESSION['user'] = $data['user'] ?? [];

    return ['ok' => true, 'user' => $_SESSION['user']];
}

function auth_forgot_password(string $email): array
{
    if (DB_DRIVER === 'mysql') {
        try {
            $pdo = get_mysql_pdo();
            $normEmail = strtolower(trim($email));

            $stmt = $pdo->prepare('SELECT id FROM users WHERE email = :email LIMIT 1');
            $stmt->execute([':email' => $normEmail]);
            $user = $stmt->fetch();

            if (!$user) {
                return ['ok' => false, 'error' => 'No account found with that email address.'];
            }

            $token = bin2hex(random_bytes(24));
            $expiresAt = date('Y-m-d H:i:s', time() + 3600);

            $ins = $pdo->prepare(
                'INSERT INTO password_resets (user_id, token, expires_at) VALUES (:uid, :token, :exp)'
            );
            $ins->execute([
                ':uid' => $user['id'],
                ':token' => $token,
                ':exp' => $expiresAt,
            ]);

            return ['ok' => true, 'reset_token' => $token];
        } catch (Throwable $e) {
            return ['ok' => false, 'error' => 'Database error: ' . $e->getMessage()];
        }
    }

    $res = supabase_http('POST', '/auth/v1/recover', [
        'email' => $email,
    ]);

    if ($res['status'] < 200 || $res['status'] >= 300) {
        return ['ok' => false, 'error' => extract_supabase_error($res, 'Could not send reset link.')];
    }

    return ['ok' => true];
}

function auth_reset_password_with_token(string $token, string $newPassword): array
{
    if (DB_DRIVER !== 'mysql') {
        return ['ok' => false, 'error' => 'Token reset is only used in local MySQL mode.'];
    }

    try {
        $pdo = get_mysql_pdo();
        $stmt = $pdo->prepare(
            'SELECT id, user_id FROM password_resets
             WHERE token = :token AND used = 0 AND expires_at >= :now
             LIMIT 1'
        );
        $stmt->execute([
            ':token' => $token,
            ':now' => date('Y-m-d H:i:s'),
        ]);
        $row = $stmt->fetch();

        if (!$row) {
            return ['ok' => false, 'error' => 'Reset link is invalid or has expired.'];
        }

        $hash = password_hash($newPassword, PASSWORD_DEFAULT);
        $pdo->beginTransaction();
        $updUser = $pdo->prepare('UPDATE users SET password_hash = :hash WHERE id = :uid');
        $updUser->execute([':hash' => $hash, ':uid' => $row['user_id']]);

        $updTok = $pdo->prepare('UPDATE password_resets SET used = 1 WHERE id = :id');
        $updTok->execute([':id' => $row['id']]);
        $pdo->commit();

        return ['ok' => true];
    } catch (Throwable $e) {
        if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return ['ok' => false, 'error' => 'Database error: ' . $e->getMessage()];
    }
}

function auth_logout(?string $accessToken): void
{
    if (DB_DRIVER !== 'mysql' && $accessToken) {
        supabase_http('POST', '/auth/v1/logout', null, $accessToken);
    }
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            $params['secure'],
            $params['httponly']
        );
    }
    session_destroy();
}

/* ============================================================================
 * PROFILES TABLE
 * ========================================================================== */

function db_get_profile(string $userId, ?array $userMeta = null): array
{
    $defaults = [
        'id' => $userId,
        'full_name' => $userMeta['full_name'] ?? 'User',
        'phone_number' => $userMeta['phone_number'] ?? '',
        'home_type' => $userMeta['home_type'] ?? 'Apartment',
        'tariff' => DEFAULT_TARIFF,
    ];

    if (DB_DRIVER === 'mysql') {
        try {
            $pdo = get_mysql_pdo();
            $stmt = $pdo->prepare('SELECT * FROM profiles WHERE id = :id LIMIT 1');
            $stmt->execute([':id' => $userId]);
            $row = $stmt->fetch();
            if ($row) {
                $row['tariff'] = isset($row['tariff']) ? (float)$row['tariff'] : DEFAULT_TARIFF;
                return array_merge($defaults, $row);
            }
        } catch (Throwable $e) {
            // Fall back to defaults if query fails
        }
        return $defaults;
    }

    $pdo = get_pg_pdo();
    if ($pdo) {
        try {
            $stmt = $pdo->prepare('SELECT * FROM public.profiles WHERE id = :id LIMIT 1');
            $stmt->execute([':id' => $userId]);
            $row = $stmt->fetch();
            if ($row) {
                $row['tariff'] = isset($row['tariff']) ? (float)$row['tariff'] : DEFAULT_TARIFF;
                return array_merge($defaults, $row);
            }
            return $defaults;
        } catch (Throwable $e) {
            // Fall through to REST API
        }
    }

    $res = supabase_http(
        'GET',
        '/rest/v1/profiles?id=eq.' . rawurlencode($userId) . '&select=*&limit=1',
        null,
        rest_token(),
        [],
        rest_token() === null
    );
    if ($res['status'] >= 200 && $res['status'] < 300 && !empty($res['data'][0])) {
        $row = $res['data'][0];
        $row['tariff'] = isset($row['tariff']) ? (float)$row['tariff'] : DEFAULT_TARIFF;
        return array_merge($defaults, $row);
    }

    return $defaults;
}

function db_upsert_profile(string $userId, array $fields, ?string $tokenOverride = null): array
{
    $allowed = ['full_name', 'phone_number', 'home_type', 'tariff'];
    $clean = [];
    foreach ($allowed as $col) {
        if (array_key_exists($col, $fields)) {
            $clean[$col] = $col === 'tariff' ? (float)$fields[$col] : (string)$fields[$col];
        }
    }
    if (empty($clean)) {
        return ['ok' => true];
    }

    if (DB_DRIVER === 'mysql') {
        try {
            $pdo = get_mysql_pdo();
            $cols = array_merge(['id'], array_keys($clean));
            $placeholders = array_map(fn($c) => ':' . $c, $cols);
            $updates = array_map(fn($c) => "$c = VALUES($c)", array_keys($clean));

            $sql = sprintf(
                'INSERT INTO profiles (%s) VALUES (%s) ON DUPLICATE KEY UPDATE %s',
                implode(', ', $cols),
                implode(', ', $placeholders),
                implode(', ', $updates)
            );
            $params = [':id' => $userId];
            foreach ($clean as $k => $v) {
                $params[':' . $k] = $v;
            }
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            return ['ok' => true];
        } catch (Throwable $e) {
            return ['ok' => false, 'error' => 'Failed to update profile: ' . $e->getMessage()];
        }
    }

    $pdo = get_pg_pdo();
    if ($pdo) {
        try {
            $cols = array_merge(['id'], array_keys($clean));
            $placeholders = array_map(fn($c) => ':' . $c, $cols);
            $updates = array_map(fn($c) => "$c = EXCLUDED.$c", array_keys($clean));

            $sql = sprintf(
                'INSERT INTO public.profiles (%s) VALUES (%s) ON CONFLICT (id) DO UPDATE SET %s',
                implode(', ', $cols),
                implode(', ', $placeholders),
                implode(', ', $updates)
            );
            $params = [':id' => $userId];
            foreach ($clean as $k => $v) {
                $params[':' . $k] = $v;
            }
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            return ['ok' => true];
        } catch (Throwable $e) {
            // Fall through to REST API
        }
    }

    $payload = array_merge(['id' => $userId], $clean);
    $tok = $tokenOverride ?? rest_token();
    $res = supabase_http(
        'POST',
        '/rest/v1/profiles',
        $payload,
        $tok,
        ['Prefer: resolution=merge-duplicates,return=representation'],
        $tok === null
    );
    if ($res['status'] >= 200 && $res['status'] < 300) {
        return ['ok' => true];
    }
    return ['ok' => false, 'error' => extract_supabase_error($res, 'Failed to update profile.')];
}

/* ============================================================================
 * USER APPLIANCES TABLE
 * ========================================================================== */

function normalize_appliance(array $row): array
{
    $row['power_watts'] = (int)($row['power_watts'] ?? 0);
    $row['usage_hours_day'] = (float)($row['usage_hours_day'] ?? 0);
    $row['days_per_month'] = (int)($row['days_per_month'] ?? 30);
    if ($row['days_per_month'] <= 0) {
        $row['days_per_month'] = 30;
    }
    $row['is_on'] = to_bool($row['is_on'] ?? false);
    $row['category'] = $row['category'] ?: 'Other';
    return $row;
}

function db_get_appliances(string $userId): array
{
    if (DB_DRIVER === 'mysql') {
        try {
            $pdo = get_mysql_pdo();
            $stmt = $pdo->prepare('SELECT * FROM user_appliances WHERE user_id = :uid ORDER BY created_at ASC');
            $stmt->execute([':uid' => $userId]);
            return array_map('normalize_appliance', $stmt->fetchAll());
        } catch (Throwable $e) {
            return [];
        }
    }

    $pdo = get_pg_pdo();
    if ($pdo) {
        try {
            $stmt = $pdo->prepare('SELECT * FROM public.user_appliances WHERE user_id = :uid ORDER BY created_at ASC');
            $stmt->execute([':uid' => $userId]);
            return array_map('normalize_appliance', $stmt->fetchAll());
        } catch (Throwable $e) {
            // Fall through to REST
        }
    }

    $res = supabase_http(
        'GET',
        '/rest/v1/user_appliances?user_id=eq.' . rawurlencode($userId) . '&select=*&order=created_at.asc',
        null,
        rest_token(),
        [],
        rest_token() === null
    );
    if ($res['status'] >= 200 && $res['status'] < 300 && is_array($res['data'])) {
        return array_map('normalize_appliance', $res['data']);
    }
    return [];
}

function db_get_appliance(string $userId, string $id): ?array
{
    if (DB_DRIVER === 'mysql') {
        try {
            $pdo = get_mysql_pdo();
            $stmt = $pdo->prepare('SELECT * FROM user_appliances WHERE id = :id AND user_id = :uid LIMIT 1');
            $stmt->execute([':id' => $id, ':uid' => $userId]);
            $row = $stmt->fetch();
            return $row ? normalize_appliance($row) : null;
        } catch (Throwable $e) {
            return null;
        }
    }

    $pdo = get_pg_pdo();
    if ($pdo) {
        try {
            $stmt = $pdo->prepare('SELECT * FROM public.user_appliances WHERE id = :id AND user_id = :uid LIMIT 1');
            $stmt->execute([':id' => $id, ':uid' => $userId]);
            $row = $stmt->fetch();
            return $row ? normalize_appliance($row) : null;
        } catch (Throwable $e) {
            // Fall through to REST
        }
    }

    $res = supabase_http(
        'GET',
        '/rest/v1/user_appliances?id=eq.' . rawurlencode($id) . '&user_id=eq.' . rawurlencode($userId) . '&select=*&limit=1',
        null,
        rest_token(),
        [],
        rest_token() === null
    );
    if ($res['status'] >= 200 && $res['status'] < 300 && !empty($res['data'][0])) {
        return normalize_appliance($res['data'][0]);
    }
    return null;
}

function db_save_appliance(string $userId, array $data, ?string $id = null): array
{
    $name = trim((string)($data['name'] ?? ''));
    $category = trim((string)($data['category'] ?? 'Other')) ?: 'Other';
    $watts = max(0, (int)($data['power_watts'] ?? 0));
    $hours = max(0, (float)($data['usage_hours_day'] ?? 0));
    $days = max(1, min(31, (int)($data['days_per_month'] ?? 30)));
    $isOn = to_bool($data['is_on'] ?? false);

    if ($name === '') {
        return ['ok' => false, 'error' => 'Appliance name is required.'];
    }

    if (DB_DRIVER === 'mysql') {
        try {
            $pdo = get_mysql_pdo();
            if ($id !== null && $id !== '') {
                $stmt = $pdo->prepare(
                    'UPDATE user_appliances
                     SET name = :name, category = :category, power_watts = :watts,
                         usage_hours_day = :hours, days_per_month = :days, is_on = :is_on
                     WHERE id = :id AND user_id = :uid'
                );
                $stmt->execute([
                    ':name' => $name,
                    ':category' => $category,
                    ':watts' => $watts,
                    ':hours' => $hours,
                    ':days' => $days,
                    ':is_on' => $isOn ? 1 : 0,
                    ':id' => $id,
                    ':uid' => $userId,
                ]);
            } else {
                $stmt = $pdo->prepare(
                    'INSERT INTO user_appliances (id, user_id, name, category, power_watts, usage_hours_day, days_per_month, is_on)
                     VALUES (:id, :uid, :name, :category, :watts, :hours, :days, :is_on)'
                );
                $stmt->execute([
                    ':id' => generate_uuid(),
                    ':uid' => $userId,
                    ':name' => $name,
                    ':category' => $category,
                    ':watts' => $watts,
                    ':hours' => $hours,
                    ':days' => $days,
                    ':is_on' => $isOn ? 1 : 0,
                ]);
            }
            return ['ok' => true];
        } catch (Throwable $e) {
            return ['ok' => false, 'error' => 'Failed to save appliance: ' . $e->getMessage()];
        }
    }

    $pdo = get_pg_pdo();
    if ($pdo) {
        try {
            if ($id !== null && $id !== '') {
                $stmt = $pdo->prepare(
                    'UPDATE public.user_appliances
                     SET name = :name, category = :category, power_watts = :watts,
                         usage_hours_day = :hours, days_per_month = :days, is_on = :is_on
                     WHERE id = :id AND user_id = :uid'
                );
                $stmt->execute([
                    ':name' => $name,
                    ':category' => $category,
                    ':watts' => $watts,
                    ':hours' => $hours,
                    ':days' => $days,
                    ':is_on' => $isOn ? 'true' : 'false',
                    ':id' => $id,
                    ':uid' => $userId,
                ]);
            } else {
                $stmt = $pdo->prepare(
                    'INSERT INTO public.user_appliances (user_id, name, category, power_watts, usage_hours_day, days_per_month, is_on)
                     VALUES (:uid, :name, :category, :watts, :hours, :days, :is_on)'
                );
                $stmt->execute([
                    ':uid' => $userId,
                    ':name' => $name,
                    ':category' => $category,
                    ':watts' => $watts,
                    ':hours' => $hours,
                    ':days' => $days,
                    ':is_on' => $isOn ? 'true' : 'false',
                ]);
            }
            return ['ok' => true];
        } catch (Throwable $e) {
            // Fall through to REST
        }
    }

    $payload = [
        'user_id' => $userId,
        'name' => $name,
        'category' => $category,
        'power_watts' => $watts,
        'usage_hours_day' => $hours,
        'days_per_month' => $days,
        'is_on' => $isOn,
    ];

    if ($id !== null && $id !== '') {
        $res = supabase_http(
            'PATCH',
            '/rest/v1/user_appliances?id=eq.' . rawurlencode($id) . '&user_id=eq.' . rawurlencode($userId),
            $payload,
            rest_token(),
            ['Prefer: return=minimal'],
            rest_token() === null
        );
    } else {
        $res = supabase_http(
            'POST',
            '/rest/v1/user_appliances',
            $payload,
            rest_token(),
            ['Prefer: return=minimal'],
            rest_token() === null
        );
    }

    if ($res['status'] >= 200 && $res['status'] < 300) {
        return ['ok' => true];
    }
    return ['ok' => false, 'error' => extract_supabase_error($res, 'Failed to save appliance.')];
}

function db_toggle_appliance(string $userId, string $id, bool $isOn): array
{
    if (DB_DRIVER === 'mysql') {
        try {
            $pdo = get_mysql_pdo();
            $stmt = $pdo->prepare('UPDATE user_appliances SET is_on = :is_on WHERE id = :id AND user_id = :uid');
            $stmt->execute([
                ':is_on' => $isOn ? 1 : 0,
                ':id' => $id,
                ':uid' => $userId,
            ]);
            return ['ok' => true];
        } catch (Throwable $e) {
            return ['ok' => false, 'error' => 'Failed to update status: ' . $e->getMessage()];
        }
    }

    $pdo = get_pg_pdo();
    if ($pdo) {
        try {
            $stmt = $pdo->prepare('UPDATE public.user_appliances SET is_on = :is_on WHERE id = :id AND user_id = :uid');
            $stmt->execute([
                ':is_on' => $isOn ? 'true' : 'false',
                ':id' => $id,
                ':uid' => $userId,
            ]);
            return ['ok' => true];
        } catch (Throwable $e) {
            // Fall through to REST
        }
    }

    $res = supabase_http(
        'PATCH',
        '/rest/v1/user_appliances?id=eq.' . rawurlencode($id) . '&user_id=eq.' . rawurlencode($userId),
        ['is_on' => $isOn],
        rest_token(),
        ['Prefer: return=minimal'],
        rest_token() === null
    );
    if ($res['status'] >= 200 && $res['status'] < 300) {
        return ['ok' => true];
    }
    return ['ok' => false, 'error' => extract_supabase_error($res, 'Failed to update status.')];
}

function db_delete_appliance(string $userId, string $id): array
{
    if (DB_DRIVER === 'mysql') {
        try {
            $pdo = get_mysql_pdo();
            $stmt = $pdo->prepare('DELETE FROM user_appliances WHERE id = :id AND user_id = :uid');
            $stmt->execute([':id' => $id, ':uid' => $userId]);
            return ['ok' => true];
        } catch (Throwable $e) {
            return ['ok' => false, 'error' => 'Failed to delete appliance: ' . $e->getMessage()];
        }
    }

    $pdo = get_pg_pdo();
    if ($pdo) {
        try {
            $stmt = $pdo->prepare('DELETE FROM public.user_appliances WHERE id = :id AND user_id = :uid');
            $stmt->execute([':id' => $id, ':uid' => $userId]);
            return ['ok' => true];
        } catch (Throwable $e) {
            // Fall through to REST
        }
    }

    $res = supabase_http(
        'DELETE',
        '/rest/v1/user_appliances?id=eq.' . rawurlencode($id) . '&user_id=eq.' . rawurlencode($userId),
        null,
        rest_token(),
        ['Prefer: return=minimal'],
        rest_token() === null
    );
    if ($res['status'] >= 200 && $res['status'] < 300) {
        return ['ok' => true];
    }
    return ['ok' => false, 'error' => extract_supabase_error($res, 'Failed to delete appliance.')];
}

/* ============================================================================
 * BUDGETS TABLE
 * ========================================================================== */

function db_get_budget(string $userId): ?array
{
    if (DB_DRIVER === 'mysql') {
        try {
            $pdo = get_mysql_pdo();
            $stmt = $pdo->prepare('SELECT * FROM budgets WHERE user_id = :uid LIMIT 1');
            $stmt->execute([':uid' => $userId]);
            $row = $stmt->fetch();
            if ($row) {
                $row['amount_limit'] = (float)$row['amount_limit'];
                $row['amount_used'] = (float)$row['amount_used'];
                return $row;
            }
            return null;
        } catch (Throwable $e) {
            return null;
        }
    }

    $pdo = get_pg_pdo();
    if ($pdo) {
        try {
            $stmt = $pdo->prepare('SELECT * FROM public.budgets WHERE user_id = :uid LIMIT 1');
            $stmt->execute([':uid' => $userId]);
            $row = $stmt->fetch();
            if ($row) {
                $row['amount_limit'] = (float)$row['amount_limit'];
                $row['amount_used'] = (float)$row['amount_used'];
                return $row;
            }
            return null;
        } catch (Throwable $e) {
            // Fall through to REST
        }
    }

    $res = supabase_http(
        'GET',
        '/rest/v1/budgets?user_id=eq.' . rawurlencode($userId) . '&select=*&limit=1',
        null,
        rest_token(),
        [],
        rest_token() === null
    );
    if ($res['status'] >= 200 && $res['status'] < 300 && !empty($res['data'][0])) {
        $row = $res['data'][0];
        $row['amount_limit'] = (float)$row['amount_limit'];
        $row['amount_used'] = (float)$row['amount_used'];
        return $row;
    }
    return null;
}

function db_save_budget(string $userId, float $limit, float $used): array
{
    $existing = db_get_budget($userId);

    if (DB_DRIVER === 'mysql') {
        try {
            $pdo = get_mysql_pdo();
            if ($existing) {
                $stmt = $pdo->prepare('UPDATE budgets SET amount_limit = :limit, amount_used = :used WHERE id = :id AND user_id = :uid');
                $stmt->execute([
                    ':limit' => $limit,
                    ':used' => $used,
                    ':id' => $existing['id'],
                    ':uid' => $userId,
                ]);
            } else {
                $stmt = $pdo->prepare(
                    'INSERT INTO budgets (id, user_id, month, year, amount_limit, amount_used)
                     VALUES (:id, :uid, :month, :year, :limit, :used)'
                );
                $stmt->execute([
                    ':id' => generate_uuid(),
                    ':uid' => $userId,
                    ':month' => date('F'),
                    ':year' => (int)date('Y'),
                    ':limit' => $limit,
                    ':used' => $used,
                ]);
            }
            return ['ok' => true];
        } catch (Throwable $e) {
            return ['ok' => false, 'error' => 'Failed to save budget: ' . $e->getMessage()];
        }
    }

    $pdo = get_pg_pdo();
    if ($pdo) {
        try {
            if ($existing) {
                $stmt = $pdo->prepare('UPDATE public.budgets SET amount_limit = :limit, amount_used = :used WHERE id = :id AND user_id = :uid');
                $stmt->execute([
                    ':limit' => $limit,
                    ':used' => $used,
                    ':id' => $existing['id'],
                    ':uid' => $userId,
                ]);
            } else {
                $stmt = $pdo->prepare(
                    'INSERT INTO public.budgets (user_id, month, year, amount_limit, amount_used)
                     VALUES (:uid, :month, :year, :limit, :used)'
                );
                $stmt->execute([
                    ':uid' => $userId,
                    ':month' => date('F'),
                    ':year' => (int)date('Y'),
                    ':limit' => $limit,
                    ':used' => $used,
                ]);
            }
            return ['ok' => true];
        } catch (Throwable $e) {
            // Fall through to REST
        }
    }

    if ($existing) {
        $res = supabase_http(
            'PATCH',
            '/rest/v1/budgets?id=eq.' . rawurlencode($existing['id']) . '&user_id=eq.' . rawurlencode($userId),
            ['amount_limit' => $limit, 'amount_used' => $used],
            rest_token(),
            ['Prefer: return=minimal'],
            rest_token() === null
        );
    } else {
        $res = supabase_http(
            'POST',
            '/rest/v1/budgets',
            [
                'user_id' => $userId,
                'month' => date('F'),
                'year' => (int)date('Y'),
                'amount_limit' => $limit,
                'amount_used' => $used,
            ],
            rest_token(),
            ['Prefer: return=minimal'],
            rest_token() === null
        );
    }

    if ($res['status'] >= 200 && $res['status'] < 300) {
        return ['ok' => true];
    }
    return ['ok' => false, 'error' => extract_supabase_error($res, 'Failed to save budget.')];
}

/* ============================================================================
 * ENERGY CALCULATION HELPER
 * ========================================================================== */

function calculate_energy_summary(array $appliances, float $tariff): array
{
    $totalMonthlyKwh = 0.0;
    $totalDailyKwh = 0.0;
    $currentKwh = 0.0;
    $runningCount = 0;

    $hoursElapsed = (int)date('G') + ((int)date('i') / 60.0);

    foreach ($appliances as $app) {
        $watts = (int)$app['power_watts'];
        $hours = (float)$app['usage_hours_day'];
        $days = (int)($app['days_per_month'] ?: 30);

        $daily = ($watts * $hours) / 1000.0;
        $monthly = ($watts * $hours * $days) / 1000.0;

        $totalDailyKwh += $daily;
        $totalMonthlyKwh += $monthly;

        if (!empty($app['is_on'])) {
            $runningCount++;
            $currentKwh += ($watts * min($hours, $hoursElapsed)) / 1000.0;
        }
    }

    $energyCharges = $totalMonthlyKwh * $tariff;
    $estimatedBill = $energyCharges + FIXED_MONTHLY_CHARGE;

    return [
        'total_monthly_kwh' => $totalMonthlyKwh,
        'total_daily_kwh' => $totalDailyKwh,
        'current_kwh' => $currentKwh,
        'running_count' => $runningCount,
        'energy_charges' => $energyCharges,
        'estimated_bill' => $estimatedBill,
    ];
}
