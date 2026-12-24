<?php
require_once __DIR__ . '/db.php';

$user = require_auth();
$userId = (string)$user['id'];
$userMeta = is_array($user['user_metadata'] ?? null) ? $user['user_metadata'] : [];

$profile = db_get_profile($userId, $userMeta);
$appliances = db_get_appliances($userId);
$budget = db_get_budget($userId);

$tariff = (float)($profile['tariff'] ?? DEFAULT_TARIFF);
$summary = calculate_energy_summary($appliances, $tariff);

$fullName = trim((string)($profile['full_name'] ?? ''));
if ($fullName === '') {
    $fullName = (string)($user['email'] ?? 'User');
}
$firstName = explode(' ', $fullName)[0];
$avatarChar = strtoupper(substr($firstName, 0, 1)) ?: 'U';

$monthName = date('F');
$estimatedBill = $summary['estimated_bill'];
$totalMonthlyKwh = $summary['total_monthly_kwh'];
$currentKwh = $summary['current_kwh'];
$totalDailyKwh = $summary['total_daily_kwh'];
$runningCount = $summary['running_count'];
$applianceCount = count($appliances);

$budgetLimit = $budget ? (float)$budget['amount_limit'] : 0.0;
$budgetPct = $budgetLimit > 0 ? min(100, (int)round(($estimatedBill / $budgetLimit) * 100)) : 0;
$budgetRemaining = $budgetLimit > 0 ? max(0.0, $budgetLimit - $estimatedBill) : 0.0;
$budgetExceeded = $budgetLimit > 0 && $estimatedBill > $budgetLimit;

$flash = get_flash();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard - SmartVolt+</title>
    <link rel="stylesheet" href="styles.css">
</head>
<body class="dashboard-body">
    <div class="dash-container">
        <!-- Header -->
        <div class="dash-header">
            <div>
                <p class="greeting text-muted"><?= h(time_greeting()) ?></p>
                <h1 class="user-name"><?= h($firstName) ?></h1>
            </div>
            <div class="header-icons">
                <a href="profile.php" class="icon-btn dark" title="Profile"><?= h($avatarChar) ?></a>
            </div>
        </div>

        <?php if ($flash): ?>
            <div class="alert alert-<?= h($flash['type']) ?>"><?= h($flash['message']) ?></div>
        <?php endif; ?>

        <!-- Main Bill Card -->
        <div class="card dark-card">
            <div class="flex-between">
                <span class="text-gray">Estimated bill &middot; <?= h($monthName) ?></span>
                <span class="badge-red">&#8377;<?= h(fmt_inr($estimatedBill)) ?></span>
            </div>
            <h1 class="bill-amt">&#8377;<?= h(fmt_inr($estimatedBill)) ?></h1>
            <p class="text-gray small-text">
                <?= h(fmt_inr($totalMonthlyKwh)) ?> kWh this month &middot; <?= $applianceCount ?> <?= $applianceCount === 1 ? 'appliance' : 'appliances' ?>
            </p>
            <a href="monthly_bill.php" class="link-green mt-2 block">View bill details &#10095;</a>
        </div>

        <!-- Two Column Cards -->
        <div class="grid-2">
            <div class="card light-card">
                <div class="icon-circle blue">&#9889;</div>
                <p class="text-muted mt-2">Current usage</p>
                <h2><?= number_format($currentKwh, 1) ?> <span class="unit">kWh</span></h2>
                <p class="text-muted small-text">Today, so far</p>
            </div>
            <div class="card light-card">
                <div class="icon-circle green">&#8600;</div>
                <p class="text-muted mt-2">Projected today</p>
                <h2><?= number_format($totalDailyKwh, 1) ?> <span class="unit">kWh</span></h2>
                <p class="<?= $runningCount > 0 ? 'text-green' : 'text-muted' ?> small-text">
                    <?= $runningCount ?> <?= $runningCount === 1 ? 'appliance' : 'appliances' ?> running now
                </p>
            </div>
        </div>

        <!-- Budget Card -->
        <div class="card light-card">
            <div class="flex-between">
                <p class="fw-bold m-0">Monthly budget</p>
                <?php if ($budgetLimit > 0 && $budgetExceeded): ?>
                    <span class="badge-red">Over Limit</span>
                <?php elseif ($budgetLimit > 0 && $budgetPct >= 80): ?>
                    <span class="badge-orange">Near Limit</span>
                <?php endif; ?>
            </div>

            <?php if ($budgetLimit > 0): ?>
                <div class="flex-between align-end mt-2">
                    <h2 class="m-0">&#8377;<?= h(fmt_inr($budgetLimit)) ?></h2>
                    <span class="text-muted small-text"><?= $budgetPct ?>% used</span>
                </div>
                <div class="progress-bar-bg mt-2">
                    <div class="progress-bar-fill" style="width: <?= $budgetPct ?>%;<?= $budgetExceeded ? ' background: #ef4444;' : '' ?>"></div>
                </div>
                <p class="text-muted small-text mt-2 m-0">
                    <?php if ($budgetExceeded): ?>
                        &#8377;<?= h(fmt_inr($estimatedBill - $budgetLimit)) ?> over budget this month
                    <?php else: ?>
                        &#8377;<?= h(fmt_inr($budgetRemaining)) ?> remaining this month
                    <?php endif; ?>
                </p>
            <?php else: ?>
                <div class="flex-between align-end mt-2">
                    <h2 class="m-0">Not set</h2>
                    <a href="profile.php?view=budget_edit" class="link-green">Set Budget &#10095;</a>
                </div>
                <div class="progress-bar-bg mt-2">
                    <div class="progress-bar-fill" style="width: 0%;"></div>
                </div>
                <p class="text-muted small-text mt-2 m-0">Set a budget in Profile &rarr; Energy Budget</p>
            <?php endif; ?>
        </div>

        <!-- Quick Appliances Overview -->
        <div class="card light-card">
            <div class="flex-between mb-2">
                <p class="fw-bold m-0">Your Appliances</p>
                <a href="appliances.php" class="link-green">Manage &#10095;</a>
            </div>
            <?php if (empty($appliances)): ?>
                <p class="text-muted small-text m-0">No appliances added yet. <a href="appliances.php?action=add" class="link-green">Add your first appliance</a>.</p>
            <?php else: ?>
                <?php foreach (array_slice($appliances, 0, 4) as $app): ?>
                    <?php
                    $dailyCost = (($app['power_watts'] * $app['usage_hours_day']) / 1000.0) * $tariff;
                    ?>
                    <div class="flex-between" style="padding: 10px 0; border-bottom: 1px solid #f3f4f6;">
                        <div class="flex-row" style="gap: 10px;">
                            <div class="app-icon-box <?= $app['is_on'] ? 'on' : 'off' ?>" style="width: 38px; height: 38px; font-size: 18px; border-radius: 12px;">
                                <?= h(category_icon($app['category'])) ?>
                            </div>
                            <div>
                                <div class="app-name" style="font-size: 14px;"><?= h($app['name']) ?></div>
                                <div class="app-meta"><?= (int)$app['power_watts'] ?>W &middot; &#8377;<?= h(fmt_inr($dailyCost)) ?>/day</div>
                            </div>
                        </div>
                        <span class="toggle-label <?= $app['is_on'] ? 'on' : 'off' ?>">
                            <?= $app['is_on'] ? 'ON' : 'OFF' ?>
                        </span>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>

    <!-- Bottom Nav -->
    <div class="bottom-nav">
        <a href="dashboard.php" class="nav-item active"><span class="nav-icon">&#127968;</span><span>Home</span></a>
        <a href="appliances.php" class="nav-item"><span class="nav-icon">&#128268;</span><span>Appliances</span></a>
        <a href="analytics.php" class="nav-item"><span class="nav-icon">&#128202;</span><span>Analytics</span></a>
        <a href="profile.php" class="nav-item"><span class="nav-icon">&#128100;</span><span>Profile</span></a>
    </div>
</body>
</html>
