<?php
require_once __DIR__ . '/db.php';

$user = require_auth();
$userId = (string)$user['id'];
$userEmail = (string)($user['email'] ?? '');
$userMeta = is_array($user['user_metadata'] ?? null) ? $user['user_metadata'] : [];

$profile = db_get_profile($userId, $userMeta);
$appliances = db_get_appliances($userId);
$tariff = (float)($profile['tariff'] ?? DEFAULT_TARIFF);
$summary = calculate_energy_summary($appliances, $tariff);
$totalEstCost = (float)$summary['estimated_bill'];

$budget = db_get_budget($userId);
$budgetLimit = $budget ? (float)$budget['amount_limit'] : 2500.0;

$view = (string)($_GET['view'] ?? 'profile');
$validViews = ['profile', 'edit', 'tariff', 'budget', 'budget_edit', 'help'];
if (!in_array($view, $validViews, true)) {
    $view = 'profile';
}

$homeOptions = ['Apartment', 'House', 'Independent House', 'Villa', 'Office', 'Other'];
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postAction = (string)($_POST['action'] ?? '');

    if ($postAction === 'save_profile') {
        $newName = trim((string)($_POST['full_name'] ?? ''));
        $newPhone = trim((string)($_POST['phone_number'] ?? ''));
        $newHome = trim((string)($_POST['home_type'] ?? 'Apartment')) ?: 'Apartment';

        if ($newName === '') {
            $error = 'Full name is required.';
            $view = 'edit';
            $profile['full_name'] = $newName;
            $profile['phone_number'] = $newPhone;
            $profile['home_type'] = $newHome;
        } else {
            $res = db_upsert_profile($userId, [
                'full_name' => $newName,
                'phone_number' => $newPhone,
                'home_type' => $newHome,
            ]);
            if ($res['ok']) {
                set_flash('success', 'Profile updated successfully.');
                redirect('profile.php');
            }
            $error = $res['error'] ?? 'Failed to update profile.';
            $view = 'edit';
        }
    } elseif ($postAction === 'save_tariff') {
        $newTariff = (float)($_POST['tariff'] ?? 0);
        if ($newTariff <= 0) {
            $error = 'Please enter a valid tariff greater than 0.';
            $view = 'tariff';
        } else {
            $res = db_upsert_profile($userId, ['tariff' => $newTariff]);
            if ($res['ok']) {
                set_flash('success', 'Electricity tariff updated.');
                redirect('profile.php');
            }
            $error = $res['error'] ?? 'Failed to update tariff.';
            $view = 'tariff';
        }
    } elseif ($postAction === 'save_budget') {
        $newLimit = (float)($_POST['amount_limit'] ?? 0);
        if ($newLimit <= 0) {
            $error = 'Please enter a valid monthly budget greater than 0.';
            $view = 'budget_edit';
        } else {
            $res = db_save_budget($userId, $newLimit, $totalEstCost);
            if ($res['ok']) {
                set_flash('success', 'Monthly budget updated.');
                redirect('profile.php?view=budget');
            }
            $error = $res['error'] ?? 'Failed to update budget.';
            $view = 'budget_edit';
        }
    }
}

$fullName = trim((string)($profile['full_name'] ?? 'User')) ?: 'User';
$nameParts = preg_split('/\s+/', $fullName);
$initials = '';
foreach ($nameParts as $part) {
    if ($part !== '') {
        $initials .= strtoupper(substr($part, 0, 1));
    }
    if (strlen($initials) >= 2) {
        break;
    }
}
if ($initials === '') {
    $initials = 'U';
}

$budgetPct = $budgetLimit > 0 ? (int)round(($totalEstCost / $budgetLimit) * 100) : 0;
$budgetRemaining = max(0.0, $budgetLimit - $totalEstCost);
$budgetColor = $budgetPct > 90 ? '#EF4444' : ($budgetPct > 70 ? '#F59E0B' : '#22c55e');
$budgetBg = $budgetPct > 90 ? 'rgba(239, 68, 68, 0.1)' : ($budgetPct > 70 ? 'rgba(245, 158, 11, 0.1)' : 'rgba(34, 197, 94, 0.1)');

$flash = get_flash();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Profile - SmartVolt+</title>
    <link rel="stylesheet" href="styles.css">
    <?php if ($view === 'budget'): ?>
        <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <?php endif; ?>
</head>
<body class="dashboard-body">
    <div class="dash-container">
        <?php if ($flash): ?>
            <div class="alert alert-<?= h($flash['type']) ?>"><?= h($flash['message']) ?></div>
        <?php endif; ?>

        <?php if ($error !== ''): ?>
            <div class="alert alert-error"><?= h($error) ?></div>
        <?php endif; ?>

        <?php if ($view === 'profile'): ?>
            <!-- ================= MAIN PROFILE VIEW ================= -->
            <h1 style="color:#001F3F; margin-top:0; margin-bottom:16px;">Profile</h1>

            <div class="card light-card flex-row" style="gap:16px; margin-bottom:28px;">
                <div style="width:60px; height:60px; border-radius:50%; background:#001F3F; color:#fff; display:flex; align-items:center; justify-content:center; font-size:20px; font-weight:bold; flex-shrink:0;">
                    <?= h($initials) ?>
                </div>
                <div>
                    <h2 style="margin:0; color:#001F3F; font-size:18px;"><?= h($fullName) ?></h2>
                    <p style="margin:2px 0; color:#6C7A89; font-size:13px;"><?= h($userEmail) ?></p>
                    <div style="display:inline-block; padding:4px 12px; background:#e0e7ff; color:#4f46e5; border-radius:12px; font-size:12px; font-weight:600; margin-top:6px;">
                        <?= h($profile['home_type'] ?? 'Apartment') ?>
                    </div>
                </div>
            </div>

            <p class="text-muted small-text mb-2 fw-semibold">SETTINGS</p>
            <div class="settings-card">
                <a href="profile.php?view=edit" class="settings-row">
                    <div class="row-left">
                        <div class="row-icon">&#128100;</div>
                        <div class="row-text">Edit Profile</div>
                    </div>
                    <div class="row-arrow">&#8250;</div>
                </a>
                <a href="profile.php?view=tariff" class="settings-row">
                    <div class="row-left">
                        <div class="row-icon">&#9889;</div>
                        <div class="row-text">Electricity Tariff</div>
                    </div>
                    <div class="row-arrow" style="font-size:14px; font-weight:600;">&#8377;<?= number_format($tariff, 2) ?>/kWh</div>
                </a>
                <a href="profile.php?view=budget" class="settings-row">
                    <div class="row-left">
                        <div class="row-icon">&#128176;</div>
                        <div class="row-text">Energy Budget</div>
                    </div>
                    <div class="row-arrow" style="font-size:14px; font-weight:600;">&#8377;<?= h(fmt_inr($budgetLimit)) ?></div>
                </a>
                <a href="profile.php?view=help" class="settings-row">
                    <div class="row-left">
                        <div class="row-icon">&#10067;</div>
                        <div class="row-text">Help &amp; Support</div>
                    </div>
                    <div class="row-arrow">&#8250;</div>
                </a>
            </div>

            <p class="text-muted small-text mb-2 fw-semibold">ACCOUNT</p>
            <div class="settings-card">
                <a href="logout.php" class="settings-row" onclick="return confirm('Log out of SmartVolt+?');">
                    <div class="row-left">
                        <div class="row-icon" style="color:#ef4444; background:#fee2e2;">&#128682;</div>
                        <div class="row-text" style="color:#ef4444;">Logout</div>
                    </div>
                </a>
            </div>

        <?php elseif ($view === 'edit'): ?>
            <!-- ================= EDIT PROFILE VIEW ================= -->
            <div class="top-nav">
                <a href="profile.php" class="back-btn">&#10094;</a>
                <h2 class="m-0" style="color:#001F3F;">Edit Profile</h2>
            </div>

            <form method="POST" action="profile.php?view=edit" novalidate>
                <input type="hidden" name="action" value="save_profile">

                <div class="input-group">
                    <label for="edit-name">Full Name</label>
                    <input type="text" id="edit-name" name="full_name" class="simple-input" value="<?= h($profile['full_name'] ?? '') ?>" placeholder="e.g. Aarav Sharma" required>
                </div>

                <div class="input-group">
                    <label for="edit-email">Email</label>
                    <input type="email" id="edit-email" class="simple-input" value="<?= h($userEmail) ?>" disabled style="background:#f8fafc; color:#64748b;">
                </div>

                <div class="input-group">
                    <label for="edit-phone">Phone Number</label>
                    <input type="tel" id="edit-phone" name="phone_number" class="simple-input" value="<?= h($profile['phone_number'] ?? '') ?>" placeholder="+91 98765 43210">
                </div>

                <div class="input-group mb-4">
                    <label for="edit-home">Home Type</label>
                    <select id="edit-home" name="home_type" class="simple-input">
                        <?php foreach ($homeOptions as $opt): ?>
                            <option value="<?= h($opt) ?>" <?= ($profile['home_type'] ?? 'Apartment') === $opt ? 'selected' : '' ?>>
                                <?= h($opt) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <button type="submit" class="btn-primary">Save Changes</button>
            </form>

        <?php elseif ($view === 'tariff'): ?>
            <!-- ================= EDIT TARIFF VIEW ================= -->
            <div class="top-nav">
                <a href="profile.php" class="back-btn">&#10094;</a>
                <h2 class="m-0" style="color:#001F3F;">Electricity Tariff</h2>
            </div>

            <p class="text-muted mb-4">Update your per-unit electricity rate to get accurate bill estimates.</p>

            <form method="POST" action="profile.php?view=tariff" novalidate>
                <input type="hidden" name="action" value="save_tariff">

                <div class="input-group mb-4">
                    <label for="edit-tariff">Tariff Rate (per kWh)</label>
                    <div style="display:flex; align-items:center;">
                        <span style="padding:12px 14px; background:#f8fafc; border:1px solid #e5e7eb; border-right:none; border-radius:12px 0 0 12px; color:#6C7A89; font-weight:bold;">&#8377;</span>
                        <input type="number" step="0.01" min="0.01" id="edit-tariff" name="tariff" class="simple-input" style="border-radius:0 12px 12px 0;" value="<?= h($tariff) ?>" placeholder="7.50" required>
                    </div>
                </div>

                <button type="submit" class="btn-primary">Update Tariff</button>
            </form>

        <?php elseif ($view === 'budget'): ?>
            <!-- ================= ENERGY BUDGET VIEW ================= -->
            <div class="top-nav">
                <a href="profile.php" class="back-btn">&#10094;</a>
                <h2 class="m-0" style="color:#001F3F;">Energy Budget</h2>
            </div>

            <div class="card light-card text-center mb-4">
                <div style="position:relative; width:200px; height:200px; margin:0 auto;">
                    <canvas id="budgetChart"></canvas>
                    <div style="position:absolute; top:50%; left:50%; transform:translate(-50%, -50%);">
                        <p style="font-size:26px; font-weight:800; color:#001F3F; margin:0;">&#8377;<?= h(fmt_inr($totalEstCost)) ?></p>
                        <p style="font-size:13px; color:#6C7A89; margin:0;">of &#8377;<?= h(fmt_inr($budgetLimit)) ?></p>
                    </div>
                </div>
                <div style="display:inline-block; padding:6px 12px; border-radius:12px; font-size:12px; font-weight:bold; color:<?= h($budgetColor) ?>; background:<?= h($budgetBg) ?>;">
                    <?= $budgetPct ?>% of budget
                </div>
            </div>

            <div class="flex-between card light-card mb-3">
                <div class="text-muted small-text">Monthly limit</div>
                <div class="fw-bold" style="font-size:16px;">&#8377;<?= h(fmt_inr($budgetLimit)) ?></div>
            </div>

            <div class="flex-between card light-card mb-3">
                <div class="text-muted small-text">Estimated bill</div>
                <div class="fw-bold" style="font-size:16px;">&#8377;<?= h(fmt_inr($totalEstCost)) ?></div>
            </div>

            <div class="flex-between card light-card mb-3">
                <div class="text-muted small-text">Remaining budget</div>
                <div class="fw-bold" style="color:#22c55e; font-size:16px;">&#8377;<?= h(fmt_inr($budgetRemaining)) ?></div>
            </div>

            <a href="profile.php?view=budget_edit" class="btn-primary mt-3 block text-center" style="text-decoration:none; box-sizing:border-box;">Edit Budget Limit</a>

            <script>
                new Chart(document.getElementById('budgetChart'), {
                    type: 'doughnut',
                    data: {
                        datasets: [{
                            data: [<?= min(100, max(0, $budgetPct)) ?>, <?= max(0, 100 - min(100, max(0, $budgetPct))) ?>],
                            backgroundColor: [<?= json_encode($budgetColor) ?>, '#f3f4f6'],
                            borderWidth: 0,
                            cutout: '80%',
                            circumference: 270,
                            rotation: 225
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: { legend: { display: false }, tooltip: { enabled: false } }
                    }
                });
            </script>

        <?php elseif ($view === 'budget_edit'): ?>
            <!-- ================= EDIT BUDGET LIMIT VIEW ================= -->
            <div class="top-nav">
                <a href="profile.php?view=budget" class="back-btn">&#10094;</a>
                <h2 class="m-0" style="color:#001F3F;">Edit Budget Limit</h2>
            </div>

            <p class="text-muted mb-4">Set a monthly energy budget to track your spending.</p>

            <form method="POST" action="profile.php?view=budget_edit" novalidate>
                <input type="hidden" name="action" value="save_budget">

                <div class="input-group mb-4">
                    <label for="edit-budget">Monthly Budget Limit</label>
                    <div style="display:flex; align-items:center;">
                        <span style="padding:12px 14px; background:#f8fafc; border:1px solid #e5e7eb; border-right:none; border-radius:12px 0 0 12px; color:#6C7A89; font-weight:bold;">&#8377;</span>
                        <input type="number" step="1" min="1" id="edit-budget" name="amount_limit" class="simple-input" style="border-radius:0 12px 12px 0;" value="<?= (int)round($budgetLimit) ?>" placeholder="2500" required>
                    </div>
                </div>

                <button type="submit" class="btn-primary">Save Budget</button>
            </form>

        <?php elseif ($view === 'help'): ?>
            <!-- ================= HELP & SUPPORT VIEW ================= -->
            <div class="top-nav">
                <a href="profile.php" class="back-btn">&#10094;</a>
                <h2 class="m-0" style="color:#001F3F;">Help &amp; Support</h2>
            </div>

            <p class="text-muted mb-4">Need help? Check our quick tips or contact support.</p>

            <div class="card light-card mb-4">
                <h3 style="margin-top:0; color:#001F3F; font-size:16px;">Quick Tips</h3>
                <ul style="color:#6C7A89; font-size:14px; padding-left:20px; line-height:1.6; margin-bottom:0;">
                    <li><strong>1. Add Appliances:</strong> Go to the Appliances tab to list everything running in your home.</li>
                    <li><strong>2. Track Usage:</strong> Enter accurate Watts and daily usage hours for better estimates.</li>
                    <li><strong>3. Set Tariff:</strong> Make sure your per-unit rate matches your electricity provider's rate.</li>
                    <li><strong>4. Set Budget:</strong> Choose a monthly spending limit to receive near-limit warnings on your dashboard.</li>
                    <li><strong>5. View Analytics:</strong> Check the Analytics tab for a breakdown of which appliance costs the most.</li>
                    <li><strong>6. Real-time Status:</strong> Toggle appliances ON/OFF to update your live estimated daily usage.</li>
                    <li><strong>7. Profile Details:</strong> Keep your home type and contact details up to date.</li>
                </ul>
            </div>

            <a href="mailto:support@smartvolt.com?subject=Need%20Help%20with%20SmartVolt" class="btn-primary block text-center" style="text-decoration:none; box-sizing:border-box;">
                Contact Support via Email
            </a>
        <?php endif; ?>
    </div>

    <!-- Bottom Nav -->
    <div class="bottom-nav">
        <a href="dashboard.php" class="nav-item"><span class="nav-icon">&#127968;</span><span>Home</span></a>
        <a href="appliances.php" class="nav-item"><span class="nav-icon">&#128268;</span><span>Appliances</span></a>
        <a href="analytics.php" class="nav-item"><span class="nav-icon">&#128202;</span><span>Analytics</span></a>
        <a href="profile.php" class="nav-item active"><span class="nav-icon">&#128100;</span><span>Profile</span></a>
    </div>
</body>
</html>
