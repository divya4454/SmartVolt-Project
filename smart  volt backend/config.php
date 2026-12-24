<?php
/**
 * SmartVolt+ PHP Backend Configuration
 * Connects to Supabase Auth, Supabase REST API, and PostgreSQL Database.
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Database Driver: 'mysql' for local XAMPP (MySQL/MariaDB), or 'supabase' for Supabase Cloud
define('DB_DRIVER', 'supabase');

// Local XAMPP MySQL Credentials
define('MYSQL_HOST', '127.0.0.1');
define('MYSQL_PORT', '3306');
define('MYSQL_DB', 'smartvolt_db');
define('MYSQL_USER', 'root');
define('MYSQL_PASS', '');

// Supabase Project Credentials (used when DB_DRIVER === 'supabase')
define('SUPABASE_URL', 'https://xweqtqlfvwihoesqimwu.supabase.co');
define('SUPABASE_PUBLISHABLE_KEY', 'sb_publishable_tEDd-GsFZFSFK-9zqojzIQ_V1wPQKJP');
define('SUPABASE_SECRET_KEY', getenv('SUPABASE_SECRET_KEY') ?: '');

// Direct PostgreSQL connection settings (used when pdo_pgsql is enabled).
define('DB_HOST', 'db.xweqtqlfvwihoesqimwu.supabase.co');
define('DB_PORT', '5432');
define('DB_NAME', 'postgres');
define('DB_USER', 'postgres');
define('DB_PASS', getenv('SMARTVOLT_DB_PASS') ?: '');

// Billing Constants
define('DEFAULT_TARIFF', 7.50);
define('FIXED_MONTHLY_CHARGE', 120);

/**
 * Escape HTML output safely.
 */
function h($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

/**
 * Format a number using Indian numbering style (e.g., 1,23,456).
 */
function fmt_inr($num): string
{
    $n = (string)round((float)$num);
    $neg = '';
    if (str_starts_with($n, '-')) {
        $neg = '-';
        $n = substr($n, 1);
    }
    if (strlen($n) <= 3) {
        return $neg . $n;
    }
    $last3 = substr($n, -3);
    $rest = substr($n, 0, -3);
    $rest = preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $rest);
    return $neg . $rest . ',' . $last3;
}

/**
 * Redirect and exit immediately.
 */
function redirect(string $path): void
{
    header('Location: ' . $path);
    exit;
}

/**
 * Store or read one-time flash message in session.
 */
function set_flash(string $type, string $message): void
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function get_flash(): ?array
{
    if (!isset($_SESSION['flash'])) {
        return null;
    }
    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);
    return $flash;
}

/**
 * Check if a user is currently authenticated in PHP session.
 */
function is_logged_in(): bool
{
    if (DB_DRIVER === 'mysql') {
        return !empty($_SESSION['user']['id']);
    }
    return !empty($_SESSION['user']['id']) && !empty($_SESSION['access_token']);
}

/**
 * Require authentication for protected pages.
 */
function require_auth(): array
{
    if (!is_logged_in()) {
        set_flash('error', 'Please sign in to continue.');
        redirect('login.php');
    }
    return $_SESSION['user'];
}

/**
 * Get current authenticated user array or null.
 */
function current_user(): ?array
{
    return $_SESSION['user'] ?? null;
}

/**
 * Greeting based on server hour.
 */
function time_greeting(): string
{
    $hour = (int)date('G');
    if ($hour < 12) {
        return 'Good Morning,';
    }
    if ($hour < 17) {
        return 'Good Afternoon,';
    }
    return 'Good Evening,';
}

/**
 * Map appliance category to display emoji icon.
 */
function category_icon(?string $category): string
{
    $icons = [
        'Air Conditioning' => '❄️',
        'Refrigeration' => '🧊',
        'Heating' => '🚿',
        'Lighting' => '💡',
        'Entertainment' => '📺',
        'Kitchen' => '🍽️',
        'Laundry' => '🫙',
        'Other' => '🔌',
    ];
    return $icons[$category ?? 'Other'] ?? '🔌';
}
