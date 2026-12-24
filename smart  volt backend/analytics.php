<?php
require_once __DIR__ . '/db.php';

$user = require_auth();
$userId = (string)$user['id'];
$userMeta = is_array($user['user_metadata'] ?? null) ? $user['user_metadata'] : [];

$profile = db_get_profile($userId, $userMeta);
$tariff = (float)($profile['tariff'] ?? DEFAULT_TARIFF);
$appliances = db_get_appliances($userId);
$summary = calculate_energy_summary($appliances, $tariff);

$range = strtolower(trim((string)($_GET['range'] ?? 'week')));
if (!in_array($range, ['day', 'week', 'month'], true)) {
    $range = 'week';
}

$dailyKwh = $summary['total_daily_kwh'];
$weeklyKwh = $dailyKwh * 7.0;
$monthlyKwh = $summary['total_monthly_kwh'];

$donutLabels = [];
$donutData = [];
$breakdownItems = [];

foreach ($appliances as $app) {
    $appDaily = ($app['power_watts'] * $app['usage_hours_day']) / 1000.0;
    $appMonthly = ($app['power_watts'] * $app['usage_hours_day'] * $app['days_per_month']) / 1000.0;

    if ($range === 'day') {
        $val = $appDaily;
    } elseif ($range === 'month') {
        $val = $appMonthly;
    } else {
        $val = $appDaily * 7.0;
    }

    $donutLabels[] = $app['name'];
    $donutData[] = round($val, 2);
    $breakdownItems[] = [
        'name' => $app['name'],
        'category' => $app['category'],
        'kwh' => $val,
        'cost' => $val * $tariff,
    ];
}

usort($breakdownItems, fn($a, $b) => $b['kwh'] <=> $a['kwh']);

if (empty($donutLabels)) {
    $donutLabels = ['No appliances'];
    $donutData = [1];
}

if ($range === 'day') {
    $lineTitle = "Today's trend";
    $totalValFormatted = number_format($dailyKwh, 1);
    $barTitle = 'Daily consumption';
    $barSub = 'Today, by time of day';
    $donutSub = 'Today';
    $donutCenterVal = number_format($dailyKwh, 1);
    $donutCenterLabel = 'kWh today';

    $lineLabels = ['6 AM', '10 AM', '2 PM', '6 PM', '10 PM'];
    $lineWeights = [0.14, 0.22, 0.20, 0.28, 0.16];
    $lineData = array_map(fn($w) => round($dailyKwh * $w, 2), $lineWeights);

    $barLabels = ['Morning', 'Afternoon', 'Evening', 'Night'];
    $barWeights = [0.22, 0.26, 0.34, 0.18];
    $barData = array_map(fn($w) => round($dailyKwh * $w, 2), $barWeights);
} elseif ($range === 'month') {
    $lineTitle = 'This month';
    $totalValFormatted = (string)round($monthlyKwh);
    $barTitle = 'Monthly consumption';
    $barSub = 'This month, by week';
    $donutSub = 'This month';
    $donutCenterVal = (string)round($monthlyKwh);
    $donutCenterLabel = 'kWh this month';

    $lineLabels = ['Week 1', 'Week 2', 'Week 3', 'Week 4'];
    $lineWeights = [0.24, 0.26, 0.25, 0.25];
    $lineData = array_map(fn($w) => round($monthlyKwh * $w, 2), $lineWeights);

    $barLabels = $lineLabels;
    $barData = $lineData;
} else {
    $lineTitle = 'Last 7 days';
    $totalValFormatted = number_format($weeklyKwh, 1);
    $barTitle = 'Weekly consumption';
    $barSub = 'This week, by day';
    $donutSub = 'This week';
    $donutCenterVal = (string)round($weeklyKwh);
    $donutCenterLabel = 'kWh this week';

    $lineLabels = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
    $lineWeights = [0.95, 1.02, 0.98, 1.05, 0.97, 1.04, 0.99];
    $lineData = array_map(fn($w) => round($dailyKwh * $w, 2), $lineWeights);

    $barLabels = $lineLabels;
    $barData = $lineData;
}

$colors = ['#001F3F', '#22c55e', '#3b82f6', '#f59e0b', '#8b5cf6', '#ec4899', '#14b8a6', '#64748b'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Analytics - SmartVolt+</title>
    <link rel="stylesheet" href="styles.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
</head>
<body class="dashboard-body">
    <div class="dash-container">
        <!-- Header -->
        <div class="mb-3">
            <h1 style="color:#001F3F; margin:0; font-size:24px;">Energy Analytics</h1>
            <p class="text-muted small-text mt-1 mb-0">Understand where your units go</p>
        </div>

        <!-- Segments -->
        <div class="segment-ctrl">
            <a href="analytics.php?range=day" class="segment-btn <?= $range === 'day' ? 'active' : '' ?>">Day</a>
            <a href="analytics.php?range=week" class="segment-btn <?= $range === 'week' ? 'active' : '' ?>">Week</a>
            <a href="analytics.php?range=month" class="segment-btn <?= $range === 'month' ? 'active' : '' ?>">Month</a>
        </div>

        <!-- Line Chart Card -->
        <div class="chart-card">
            <p class="chart-sub m-0"><?= h($lineTitle) ?></p>
            <div class="chart-val"><?= h($totalValFormatted) ?> <span>kWh</span></div>
            <div class="chart-container">
                <canvas id="lineChart"></canvas>
            </div>
        </div>

        <!-- Bar Chart Card -->
        <div class="chart-card">
            <p class="chart-title"><?= h($barTitle) ?></p>
            <p class="chart-sub"><?= h($barSub) ?></p>
            <div class="chart-container">
                <canvas id="barChart"></canvas>
            </div>
        </div>

        <!-- Doughnut Chart Card -->
        <div class="chart-card">
            <p class="chart-title">Appliance-wise consumption</p>
            <p class="chart-sub"><?= h($donutSub) ?></p>
            <div class="donut-container">
                <canvas id="donutChart"></canvas>
                <div class="donut-center">
                    <h2 style="margin:0; color:#001F3F; font-size:28px;"><?= h($donutCenterVal) ?></h2>
                    <p style="margin:0; color:#6C7A89; font-size:12px;"><?= h($donutCenterLabel) ?></p>
                </div>
            </div>
        </div>

        <!-- Appliance Breakdown List -->
        <div class="card light-card">
            <p class="fw-bold m-0 mb-2">Top Energy Consumers</p>
            <?php if (empty($breakdownItems)): ?>
                <p class="text-muted small-text m-0">
                    No appliances found. <a href="appliances.php?action=add" class="link-green">Add an appliance</a> to see analytics.
                </p>
            <?php else: ?>
                <?php $totalRangeKwh = array_sum(array_column($breakdownItems, 'kwh')); ?>
                <?php foreach ($breakdownItems as $idx => $item): ?>
                    <?php
                    $pct = $totalRangeKwh > 0 ? round(($item['kwh'] / $totalRangeKwh) * 100) : 0;
                    $dotColor = $colors[$idx % count($colors)];
                    ?>
                    <div class="flex-between" style="padding:10px 0; border-bottom:1px solid #f3f4f6;">
                        <div class="flex-row" style="gap:10px;">
                            <span style="width:10px; height:10px; border-radius:50%; background:<?= h($dotColor) ?>; display:inline-block;"></span>
                            <div>
                                <div class="fw-semibold" style="font-size:14px;"><?= h($item['name']) ?></div>
                                <div class="text-muted small-text"><?= number_format($item['kwh'], 1) ?> kWh &middot; <?= $pct ?>%</div>
                            </div>
                        </div>
                        <div class="fw-bold" style="font-size:14px;">&#8377;<?= h(fmt_inr($item['cost'])) ?></div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>

    <!-- Bottom Nav -->
    <div class="bottom-nav">
        <a href="dashboard.php" class="nav-item"><span class="nav-icon">&#127968;</span><span>Home</span></a>
        <a href="appliances.php" class="nav-item"><span class="nav-icon">&#128268;</span><span>Appliances</span></a>
        <a href="analytics.php" class="nav-item active"><span class="nav-icon">&#128202;</span><span>Analytics</span></a>
        <a href="profile.php" class="nav-item"><span class="nav-icon">&#128100;</span><span>Profile</span></a>
    </div>

    <script>
        Chart.defaults.font.family = "'Segoe UI', Roboto, Helvetica, Arial, sans-serif";
        Chart.defaults.color = '#6C7A89';

        var brandGreen = '#22c55e';
        var darkBlue = '#001F3F';
        var palette = <?= json_encode($colors) ?>;

        new Chart(document.getElementById('lineChart'), {
            type: 'line',
            data: {
                labels: <?= json_encode($lineLabels) ?>,
                datasets: [{
                    data: <?= json_encode($lineData) ?>,
                    borderColor: brandGreen,
                    backgroundColor: 'rgba(34,197,94,0.1)',
                    borderWidth: 3,
                    tension: 0.4,
                    fill: true,
                    pointBackgroundColor: '#fff',
                    pointBorderColor: brandGreen,
                    pointBorderWidth: 2,
                    pointRadius: 4
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { display: false } },
                scales: {
                    y: { beginAtZero: true, grid: { borderDash: [4, 4], color: '#f3f4f6' }, border: { display: false } },
                    x: { grid: { display: false }, border: { display: false } }
                }
            }
        });

        new Chart(document.getElementById('barChart'), {
            type: 'bar',
            data: {
                labels: <?= json_encode($barLabels) ?>,
                datasets: [{
                    data: <?= json_encode($barData) ?>,
                    backgroundColor: darkBlue,
                    borderRadius: 6,
                    barThickness: <?= $range === 'week' ? 14 : 24 ?>
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { display: false } },
                scales: {
                    y: { beginAtZero: true, grid: { borderDash: [4, 4], color: '#f3f4f6' }, border: { display: false } },
                    x: { grid: { display: false }, border: { display: false } }
                }
            }
        });

        new Chart(document.getElementById('donutChart'), {
            type: 'doughnut',
            data: {
                labels: <?= json_encode($donutLabels) ?>,
                datasets: [{
                    data: <?= json_encode($donutData) ?>,
                    backgroundColor: palette,
                    borderWidth: 0,
                    hoverOffset: 4
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                cutout: '75%',
                plugins: {
                    legend: {
                        position: 'bottom',
                        labels: { usePointStyle: true, padding: 16 }
                    }
                }
            }
        });
    </script>
</body>
</html>
