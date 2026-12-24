<?php
require_once __DIR__ . '/db.php';

if (is_logged_in()) {
    redirect('dashboard.php');
}

$error = '';
$email = '';
$flash = get_flash();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim((string)($_POST['email'] ?? ''));
    $password = (string)($_POST['password'] ?? '');

    if ($email === '' || $password === '') {
        $error = 'Please enter your email and password.';
    } else {
        $result = auth_login($email, $password);
        if ($result['ok']) {
            redirect('dashboard.php');
        }
        $error = $result['error'] ?? 'Login failed. Please check your credentials.';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - SmartVolt+</title>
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

        <h1 class="auth-title">Welcome back</h1>
        <p class="auth-subtitle">Sign in to track your energy usage and bills.</p>

        <?php if ($flash): ?>
            <div class="alert alert-<?= h($flash['type']) ?>"><?= h($flash['message']) ?></div>
        <?php endif; ?>

        <?php if ($error !== ''): ?>
            <div class="alert alert-error"><?= h($error) ?></div>
        <?php endif; ?>

        <form method="POST" action="login.php" novalidate>
            <div class="input-group">
                <label for="email">Email</label>
                <div class="input-wrapper">
                    <span class="icon">&#9993;</span>
                    <input type="email" id="email" name="email" value="<?= h($email) ?>" placeholder="Enter your email" required>
                </div>
            </div>

            <div class="input-group">
                <label for="password">Password</label>
                <div class="input-wrapper">
                    <span class="icon">&#128274;</span>
                    <input type="password" id="password" name="password" placeholder="Enter your password" required>
                    <span class="icon cursor-pointer" onclick="togglePassword('password')">&#128065;</span>
                </div>
            </div>

            <div class="forgot-pwd">
                <a href="forgot_password.php">Forgot Password?</a>
            </div>

            <button type="submit" class="btn-primary">Login</button>
        </form>

        <div class="auth-footer">
            <span class="divider">New to SmartVolt+?</span>
            <a href="signup.php" class="btn-secondary">Create Account</a>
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
