<?php
require_once __DIR__ . '/config.php';

if (is_logged_in()) {
    redirect('dashboard.php');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SmartVolt+</title>
    <link rel="stylesheet" href="styles.css">
</head>
<body>
    <div class="splash-container">
        <div class="logo-container" style="position:relative;">
            <div class="logo-box">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="white" class="lightning-icon">
                    <path d="M13 2.05v6.95h5l-7 13v-6.95H6l7-13z" />
                </svg>
            </div>
            <div class="logo-glow"></div>
        </div>
        <div class="brand-text">
            SmartVolt<span class="plus">+</span>
        </div>
        <div class="subtitle">
            Smarter Energy. Lower Bills.
        </div>
    </div>
    <script>
        setTimeout(function () {
            window.location.href = 'login.php';
        }, 1500);
    </script>
</body>
</html>
