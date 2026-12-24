<?php
require_once __DIR__ . '/db.php';

$user = require_auth();
$userId = (string)$user['id'];
$userMeta = is_array($user['user_metadata'] ?? null) ? $user['user_metadata'] : [];

$profile = db_get_profile($userId, $userMeta);
$tariff = (float)($profile['tariff'] ?? DEFAULT_TARIFF);
$appliances = db_get_appliances($userId);
$summary = calculate_energy_summary($appliances, $tariff);

$monthName = date('F');
$totalKwh = $summary['total_monthly_kwh'];
$energyCharges = $summary['energy_charges'];
$estimatedTotal = $summary['estimated_bill'];
$applianceCount = count($appliances);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Monthly Bill - SmartVolt+</title>
    <link rel="stylesheet" href="styles.css">
</head>
<body class="dashboard-body">
    <div class="dash-container" style="padding-bottom: 40px;">
        <!-- Header -->
        <div class="top-nav">
            <a href="dashboard.php" class="back-btn">&#10094;</a>
            <div>
                <h2 class="m-0" style="font-size:22px; color:#001F3F;">Monthly Bill</h2>
                <p class="text-muted small-text m-0">Estimate for <?= h($monthName) ?></p>
            </div>
        </div>

        <!-- Dark Summary Card -->
        <div class="card dark-card mb-4">
            <p class="text-gray small-text m-0 mb-2">Estimated electricity bill for <?= h($monthName) ?></p>
            <h1 style="color:#fff; font-size:42px; font-weight:800; margin:0 0 16px 0;">
                &#8377;<?= h(fmt_inr($estimatedTotal)) ?>
            </h1>
            <div style="background:rgba(239,68,68,.2); border-radius:8px; padding:6px 12px; display:inline-block;">
                <span style="color:#ef4444; font-weight:bold; font-size:13px;">
                    &#8599; Based on your <?= $applianceCount ?> <?= $applianceCount === 1 ? 'appliance' : 'appliances' ?>
                </span>
            </div>
        </div>

        <!-- Breakdown Card -->
        <div class="card light-card p-0" style="overflow:hidden;">
            <div class="bill-row">
                <span class="text-muted">Current consumption</span>
                <span class="fw-semibold"><?= number_format($totalKwh, 1) ?> kWh</span>
            </div>
            <div class="bill-row">
                <span class="text-muted">Estimated monthly units</span>
                <span class="fw-semibold"><?= (int)round($totalKwh) ?> units</span>
            </div>
            <div class="bill-row">
                <span class="text-muted">Electricity tariff</span>
                <span class="fw-semibold text-green">&#8377;<?= number_format($tariff, 2) ?>/kWh</span>
            </div>
            <div class="bill-row">
                <span class="text-muted">Energy charges</span>
                <span class="fw-semibold">&#8377;<?= h(fmt_inr($energyCharges)) ?></span>
            </div>
            <div class="bill-row">
                <span class="text-muted">Fixed charges</span>
                <span class="fw-semibold">&#8377;<?= h(fmt_inr(FIXED_MONTHLY_CHARGE)) ?></span>
            </div>
            <div class="bill-row" style="border-bottom:none; background:#f8fafc;">
                <span style="font-weight:800; color:#001F3F; font-size:15px;">Estimated total</span>
                <span style="font-weight:800; color:#001F3F; font-size:15px;">&#8377;<?= h(fmt_inr($estimatedTotal)) ?></span>
            </div>
        </div>

        <!-- Appliance Breakdown -->
        <h4 class="mt-4 mb-3" style="color:#001F3F;">Appliance-wise breakdown</h4>
        <?php if (empty($appliances)): ?>
            <div class="card light-card text-center">
                <p class="text-muted m-0">
                    No appliances added yet. <a href="appliances.php?action=add" class="link-green">Add one!</a>
                </p>
            </div>
        <?php else: ?>
            <?php foreach ($appliances as $app): ?>
                <?php
                $appKwh = ($app['power_watts'] * $app['usage_hours_day'] * $app['days_per_month']) / 1000.0;
                $appCost = $appKwh * $tariff;
                ?>
                <div class="card light-card" style="padding:14px 20px; margin-bottom:10px;">
                    <div class="flex-between">
                        <div class="flex-row" style="gap:12px;">
                            <div class="app-icon-box <?= $app['is_on'] ? 'on' : 'off' ?>" style="width:40px; height:40px; font-size:18px; border-radius:12px;">
                                <?= h(category_icon($app['category'])) ?>
                            </div>
                            <div>
                                <p class="m-0 fw-semibold" style="color:#001F3F;"><?= h($app['name']) ?></p>
                                <p class="m-0 text-muted small-text">
                                    <?= (int)$app['power_watts'] ?>W &middot; <?= rtrim(rtrim(number_format((float)$app['usage_hours_day'], 1), '0'), '.') ?> hrs/day &middot; <?= (int)$app['days_per_month'] ?> days
                                </p>
                            </div>
                        </div>
                        <div style="text-align:right;">
                            <p class="m-0 fw-bold" style="color:#001F3F;">&#8377;<?= h(fmt_inr($appCost)) ?></p>
                            <p class="m-0 text-muted small-text"><?= number_format($appKwh, 1) ?> kWh</p>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>

    <!-- Bottom Nav -->
    <div class="bottom-nav">
        <a href="dashboard.php" class="nav-item"><span class="nav-icon">&#127968;</span><span>Home</span></a>
        <a href="appliances.php" class="nav-item"><span class="nav-icon">&#128268;</span><span>Appliances</span></a>
        <a href="analytics.php" class="nav-item"><span class="nav-icon">&#128202;</span><span>Analytics</span></a>
        <a href="profile.php" class="nav-item"><span class="nav-icon">&#128100;</span><span>Profile</span></a>
    </div>
</body>
</html>
