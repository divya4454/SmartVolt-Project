<?php
require_once __DIR__ . '/db.php';

$error = '';
$success = '';
$email = '';
$resetToken = '';
$token = trim((string)($_GET['token'] ?? $_POST['token'] ?? ''));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($token !== '') {
        $password = (string)($_POST['password'] ?? '');
        $confirm = (string)($_POST['confirm_password'] ?? '');
        if (strlen($password) < 6) {
            $error = 'Password must be at least 6 characters long.';
        } elseif ($password !== $confirm) {
            $error = 'Passwords do not match.';
        } else {
            $res = auth_reset_password_with_token($token, $password);
            if ($res['ok']) {
                set_flash('success', 'Password updated! You can now log in.');
                redirect('login.php');
            }
            $error = $res['error'] ?? 'Could not reset password.';
        }
    } else {
        $email = trim((string)($_POST['email'] ?? ''));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Please enter a valid email address.';
        } else {
            $result = auth_forgot_password($email);
            if ($result['ok']) {
                if (!empty($result['reset_token'])) {
                    $resetToken = $result['reset_token'];
                    $success = 'Reset link generated for your local XAMPP database.';
                } else {
                    $success = 'Reset link sent! Please check your email inbox.';
                }
            } else {
                $error = $result['error'] ?? 'Could not send reset email.';
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Forgot Password - SmartVolt+</title>
    <link rel="stylesheet" href="styles.css">
</head>
<body class="auth-body">
    <div class="auth-container">
        <a href="login.php" class="back-btn">&#10094;</a>

        <?php if ($token !== ''): ?>
            <h1 class="auth-title mt-4">Set New Password</h1>
            <p class="auth-subtitle">Enter your new password below.</p>

            <?php if ($error !== ''): ?>
                <div class="alert alert-error"><?= h($error) ?></div>
            <?php endif; ?>

            <form method="POST" action="forgot_password.php" novalidate>
                <input type="hidden" name="token" value="<?= h($token) ?>">

                <div class="input-group">
                    <label for="password">New Password</label>
                    <input type="password" id="password" name="password" placeholder="At least 6 characters" class="simple-input" required>
                </div>

                <div class="input-group">
                    <label for="confirm_password">Confirm Password</label>
                    <input type="password" id="confirm_password" name="confirm_password" placeholder="Confirm new password" class="simple-input" required>
                </div>

                <button type="submit" class="btn-primary mt-3">Update Password</button>
            </form>
        <?php else: ?>
            <h1 class="auth-title mt-4">Reset Password</h1>
            <p class="auth-subtitle">Enter your email and we will send you a reset link.</p>

            <?php if ($error !== ''): ?>
                <div class="alert alert-error"><?= h($error) ?></div>
            <?php endif; ?>

            <?php if ($success !== ''): ?>
                <div class="alert alert-success">
                    <?= h($success) ?>
                    <?php if ($resetToken !== ''): ?>
                        <div class="mt-2">
                            <a href="forgot_password.php?token=<?= rawurlencode($resetToken) ?>" class="link-green">
                                Click here to reset your password &#10095;
                            </a>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <form method="POST" action="forgot_password.php" novalidate>
                <div class="input-group">
                    <label for="email">Email</label>
                    <input type="email" id="email" name="email" value="<?= h($email) ?>" placeholder="Enter your email" class="simple-input" required>
                </div>

                <button type="submit" class="btn-primary mt-3">Send Reset Link</button>
            </form>
        <?php endif; ?>
    </div>
</body>
</html>
