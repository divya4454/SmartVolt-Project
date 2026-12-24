<?php
require_once __DIR__ . '/db.php';

if (is_logged_in()) {
    redirect('dashboard.php');
}

$error = '';
$fullName = '';
$email = '';
$phone = '';
$homeType = 'Apartment';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $fullName = trim((string)($_POST['full_name'] ?? ''));
    $email = trim((string)($_POST['email'] ?? ''));
    $phone = trim((string)($_POST['phone_number'] ?? ''));
    $password = (string)($_POST['password'] ?? '');
    $confirm = (string)($_POST['confirm_password'] ?? '');
    $homeType = trim((string)($_POST['home_type'] ?? 'Apartment')) ?: 'Apartment';

    if ($fullName === '' || $email === '' || $password === '') {
        $error = 'Please fill in all required fields.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address.';
    } elseif (strlen($password) < 6) {
        $error = 'Password must be at least 6 characters long.';
    } elseif ($password !== $confirm) {
        $error = 'Passwords do not match.';
    } else {
        $result = auth_signup($email, $password, $fullName, $phone, $homeType);
        if ($result['ok']) {
            if (!empty($result['access_token']) && !empty($result['user'])) {
                $_SESSION['access_token'] = $result['access_token'];
                $_SESSION['refresh_token'] = $result['refresh_token'] ?? '';
                $_SESSION['user'] = $result['user'];
                set_flash('success', 'Welcome to SmartVolt+! Your account has been created.');
                redirect('dashboard.php');
            }
            set_flash('success', 'Account created! Please sign in.');
            redirect('login.php');
        }
        $error = $result['error'] ?? 'Could not create account.';
    }
}

$homeOptions = ['Apartment', 'House', 'Independent House', 'Villa', 'Office', 'Other'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Create Account - SmartVolt+</title>
    <link rel="stylesheet" href="styles.css">
</head>
<body class="auth-body">
    <div class="auth-container">
        <div class="header-logo">
            <div class="logo-box-small">
                <svg viewBox="0 0 24 24" fill="white" class="lightning-icon-small"><path d="M13 2.05v6.95h5l-7 13v-6.95H6l7-13z"/></svg>
            </div>
            <h2>SmartVolt<span class="plus">+</span></h2>
        </div>

        <h1 class="auth-title">Create Account</h1>
        <p class="auth-subtitle">Join us to start managing your energy smartly.</p>

        <?php if ($error !== ''): ?>
            <div class="alert alert-error"><?= h($error) ?></div>
        <?php endif; ?>

        <form method="POST" action="signup.php" novalidate>
            <div class="input-group">
                <label for="fullname">Full Name</label>
                <div class="input-wrapper">
                    <span class="icon">&#128100;</span>
                    <input type="text" id="fullname" name="full_name" value="<?= h($fullName) ?>" placeholder="Enter your full name" required>
                </div>
            </div>

            <div class="input-group">
                <label for="email">Email</label>
                <div class="input-wrapper">
                    <span class="icon">&#9993;</span>
                    <input type="email" id="email" name="email" value="<?= h($email) ?>" placeholder="Enter your email" required>
                </div>
            </div>

            <div class="input-group">
                <label for="phone">Phone Number</label>
                <div class="input-wrapper">
                    <span class="icon">&#128222;</span>
                    <input type="tel" id="phone" name="phone_number" value="<?= h($phone) ?>" placeholder="+91 98765 43210" required>
                </div>
            </div>

            <div class="input-group">
                <label for="password">Password</label>
                <div class="input-wrapper">
                    <span class="icon">&#128274;</span>
                    <input type="password" id="password" name="password" placeholder="Create a password" required>
                    <span class="icon cursor-pointer" onclick="togglePassword('password')">&#128065;</span>
                </div>
            </div>

            <div class="input-group">
                <label for="confirm-password">Confirm Password</label>
                <div class="input-wrapper">
                    <span class="icon">&#128274;</span>
                    <input type="password" id="confirm-password" name="confirm_password" placeholder="Confirm your password" required>
                    <span class="icon cursor-pointer" onclick="togglePassword('confirm-password')">&#128065;</span>
                </div>
            </div>

            <div class="input-group">
                <label for="hometype">Home Type</label>
                <div class="input-wrapper">
                    <span class="icon">&#127968;</span>
                    <select id="hometype" name="home_type">
                        <?php foreach ($homeOptions as $opt): ?>
                            <option value="<?= h($opt) ?>" <?= $homeType === $opt ? 'selected' : '' ?>><?= h($opt) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <button type="submit" class="btn-primary" style="margin-top: 8px;">Create Account</button>
        </form>

        <div class="auth-footer">
            <span class="divider">Already have an account?</span>
            <a href="login.php" class="btn-secondary">Login Here</a>
        </div>
    </div>

    <script>
        function togglePassword(id) {
            var el = document.getElementById(id);
            el.type = el.type === 'password' ? 'text' : 'password';
        }
    </script>
</body>
</html>
