<?php
require_once __DIR__ . '/db.php';

$user = require_auth();
$userId = (string)$user['id'];
$userMeta = is_array($user['user_metadata'] ?? null) ? $user['user_metadata'] : [];

$profile = db_get_profile($userId, $userMeta);
$tariff = (float)($profile['tariff'] ?? DEFAULT_TARIFF);

$categories = [
    'Air Conditioning',
    'Refrigeration',
    'Heating',
    'Lighting',
    'Entertainment',
    'Kitchen',
    'Laundry',
    'Other',
];

// Handle AJAX toggle request cleanly
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'toggle_ajax') {
    header('Content-Type: application/json');
    $appId = trim((string)($_POST['id'] ?? ''));
    $isOn = to_bool($_POST['is_on'] ?? false);
    if ($appId === '') {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'Invalid appliance ID.']);
        exit;
    }
    $res = db_toggle_appliance($userId, $appId, $isOn);
    echo json_encode($res);
    exit;
}

$error = '';
$action = (string)($_GET['action'] ?? 'list');
$editId = trim((string)($_GET['id'] ?? ''));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postAction = (string)($_POST['action'] ?? '');

    if ($postAction === 'toggle') {
        $appId = trim((string)($_POST['id'] ?? ''));
        $isOn = to_bool($_POST['is_on'] ?? false);
        if ($appId !== '') {
            $res = db_toggle_appliance($userId, $appId, $isOn);
            if ($res['ok']) {
                set_flash('success', 'Appliance status updated.');
            } else {
                set_flash('error', $res['error'] ?? 'Could not update status.');
            }
        }
        redirect('appliances.php');
    } elseif ($postAction === 'delete') {
        $appId = trim((string)($_POST['id'] ?? ''));
        if ($appId !== '') {
            $res = db_delete_appliance($userId, $appId);
            if ($res['ok']) {
                set_flash('success', 'Appliance deleted.');
            } else {
                set_flash('error', $res['error'] ?? 'Could not delete appliance.');
            }
        }
        redirect('appliances.php');
    } elseif ($postAction === 'save') {
        $saveId = trim((string)($_POST['id'] ?? ''));
        $name = trim((string)($_POST['name'] ?? ''));
        $category = trim((string)($_POST['category'] ?? 'Other'));
        $watts = (int)($_POST['power_watts'] ?? 0);
        $hours = (float)($_POST['usage_hours_day'] ?? 0);
        $days = (int)($_POST['days_per_month'] ?? 30);
        $isOn = isset($_POST['is_on']);

        if (!in_array($category, $categories, true)) {
            $category = 'Other';
        }
        if ($name === '') {
            $error = 'Please enter an appliance name.';
        } elseif ($watts < 0) {
            $error = 'Power rating must be 0 or greater.';
        } elseif ($hours < 0 || $hours > 24) {
            $error = 'Usage per day must be between 0 and 24 hours.';
        } elseif ($days < 1 || $days > 31) {
            $error = 'Days per month must be between 1 and 31.';
        } else {
            $res = db_save_appliance($userId, [
                'name' => $name,
                'category' => $category,
                'power_watts' => $watts,
                'usage_hours_day' => $hours,
                'days_per_month' => $days,
                'is_on' => $isOn,
            ], $saveId !== '' ? $saveId : null);

            if ($res['ok']) {
                set_flash('success', $saveId !== '' ? 'Appliance updated.' : 'Appliance added.');
                redirect('appliances.php');
            }
            $error = $res['error'] ?? 'Failed to save appliance.';
        }

        $action = $saveId !== '' ? 'edit' : 'add';
        $editId = $saveId;
        $formItem = [
            'id' => $saveId,
            'name' => $name,
            'category' => $category,
            'power_watts' => $watts,
            'usage_hours_day' => $hours,
            'days_per_month' => $days,
            'is_on' => $isOn,
        ];
    }
}

$isForm = ($action === 'add' || $action === 'edit');
if ($isForm && !isset($formItem)) {
    if ($action === 'edit' && $editId !== '') {
        $existing = db_get_appliance($userId, $editId);
        if (!$existing) {
            set_flash('error', 'Appliance not found.');
            redirect('appliances.php');
        }
        $formItem = $existing;
    } else {
        $formItem = [
            'id' => '',
            'name' => '',
            'category' => 'Other',
            'power_watts' => '',
            'usage_hours_day' => '',
            'days_per_month' => 30,
            'is_on' => false,
        ];
    }
}

$appliances = $isForm ? [] : db_get_appliances($userId);
$summary = $isForm ? null : calculate_energy_summary($appliances, $tariff);
$flash = get_flash();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Appliances - SmartVolt+</title>
    <link rel="stylesheet" href="styles.css">
</head>
<body class="dashboard-body">
<div class="dash-container">
    <?php if ($flash): ?>
        <div class="alert alert-<?= h($flash['type']) ?>"><?= h($flash['message']) ?></div>
    <?php endif; ?>

    <?php if ($error !== ''): ?>
        <div class="alert alert-error"><?= h($error) ?></div>
    <?php endif; ?>

    <?php if (!$isForm): ?>
        <!-- ===== LIST VIEW ===== -->
        <div class="flex-between mb-3">
            <div>
                <h2 class="m-0" style="color: #001F3F;">Appliances</h2>
                <p class="text-muted small-text m-0" id="list-subtitle">
                    <?= count($appliances) ?> <?= count($appliances) === 1 ? 'device' : 'devices' ?> &middot; <?= (int)$summary['running_count'] ?> running
                </p>
            </div>
            <a href="monthly_bill.php" class="icon-btn" title="Monthly Bill">&#129518;</a>
        </div>

        <!-- Summary Bar -->
        <div class="summary-bar">
            <div>
                <p class="text-muted small-text m-0">Monthly cost</p>
                <h2 class="m-0" style="color:#001F3F;">&#8377;<?= h(fmt_inr($summary['energy_charges'])) ?></h2>
            </div>
            <div class="v-divider"></div>
            <div style="text-align:right;">
                <p class="small-text m-0" style="color:#22c55e;">Monthly units</p>
                <h2 class="m-0" style="color:#001F3F;"><?= (int)round($summary['total_monthly_kwh']) ?> kWh</h2>
            </div>
        </div>

        <!-- Appliance List -->
        <?php if (empty($appliances)): ?>
            <div class="card light-card text-center">
                <p class="text-muted m-0">No appliances added yet. Add your first device below to track usage and bills.</p>
            </div>
        <?php else: ?>
            <?php foreach ($appliances as $app): ?>
                <?php
                $dailyKwh = ($app['power_watts'] * $app['usage_hours_day']) / 1000.0;
                $dailyCost = $dailyKwh * $tariff;
                $isOn = !empty($app['is_on']);
                ?>
                <div class="app-list-item">
                    <div class="flex-between">
                        <div class="app-info">
                            <div class="app-icon-box <?= $isOn ? 'on' : 'off' ?>" id="icon-box-<?= h($app['id']) ?>">
                                <?= h(category_icon($app['category'])) ?>
                            </div>
                            <div>
                                <div class="app-name"><?= h($app['name']) ?></div>
                                <div class="app-meta">
                                    <?= (int)$app['power_watts'] ?>W &middot; <?= rtrim(rtrim(number_format((float)$app['usage_hours_day'], 1), '0'), '.') ?> hrs/day &middot; &#8377;<?= h(fmt_inr($dailyCost)) ?>/day
                                </div>
                            </div>
                        </div>

                        <div class="toggle-wrap">
                            <label class="toggler">
                                <input type="checkbox"
                                       <?= $isOn ? 'checked' : '' ?>
                                       onchange="toggleAppliance('<?= h($app['id']) ?>', this)">
                                <span class="slider"></span>
                            </label>
                            <span class="toggle-label <?= $isOn ? 'on' : 'off' ?>" id="toggle-label-<?= h($app['id']) ?>">
                                <?= $isOn ? 'ON' : 'OFF' ?>
                            </span>
                        </div>
                    </div>

                    <div style="display:flex; gap:10px; margin-top:12px; padding-top:12px; border-top:1px solid #f3f4f6;">
                        <a href="appliances.php?action=edit&amp;id=<?= rawurlencode((string)$app['id']) ?>"
                           style="flex:1; padding:8px 0; border:1px solid #22c55e; border-radius:12px; background:transparent; color:#22c55e; font-weight:600; font-size:13px; text-align:center; text-decoration:none;">
                            &#9999;&#65039; Edit
                        </a>
                        <form method="POST" action="appliances.php" style="flex:1; margin:0;" onsubmit="return confirm('Delete <?= h(addslashes($app['name'])) ?>? This cannot be undone.');">
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="id" value="<?= h($app['id']) ?>">
                            <button type="submit"
                                    style="width:100%; padding:8px 0; border:1px solid #ef4444; border-radius:12px; background:transparent; color:#ef4444; font-weight:600; font-size:13px; cursor:pointer;">
                                &#128465;&#65039; Delete
                            </button>
                        </form>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>

        <a href="appliances.php?action=add" class="add-btn-dashed">+ Add Appliance</a>

    <?php else: ?>
        <!-- ===== ADD / EDIT FORM VIEW ===== -->
        <div class="top-nav">
            <a href="appliances.php" class="back-btn">&#10094;</a>
            <h2 class="m-0" style="color:#001F3F;"><?= $formItem['id'] !== '' ? 'Edit Appliance' : 'Add Appliance' ?></h2>
        </div>

        <form method="POST" action="appliances.php" novalidate>
            <input type="hidden" name="action" value="save">
            <input type="hidden" name="id" value="<?= h($formItem['id']) ?>">

            <div class="input-group">
                <label for="f-name">Appliance Name</label>
                <input type="text" id="f-name" name="name" class="simple-input" value="<?= h($formItem['name']) ?>" placeholder="e.g. Air Conditioner" required>
            </div>

            <div class="input-group">
                <label for="f-cat">Appliance Category</label>
                <select id="f-cat" name="category" class="simple-input">
                    <?php foreach ($categories as $cat): ?>
                        <option value="<?= h($cat) ?>" <?= ($formItem['category'] ?? 'Other') === $cat ? 'selected' : '' ?>>
                            <?= h(category_icon($cat) . ' ' . $cat) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="input-group">
                <label for="f-watts">Power Rating (Watts)</label>
                <div class="input-wrapper p-0">
                    <input type="number" id="f-watts" name="power_watts" min="0" value="<?= h($formItem['power_watts']) ?>" placeholder="1200" oninput="calcLive()" style="padding:12px 14px;" required>
                    <span style="padding:12px 14px; color:#6C7A89; font-size:13px; background:#f8fafc; border-left:1px solid #e5e7eb; border-radius:0 12px 12px 0;">Watts</span>
                </div>
            </div>

            <div class="grid-2" style="margin-bottom:0;">
                <div class="input-group">
                    <label for="f-hrs">Usage per day</label>
                    <div class="input-wrapper p-0">
                        <input type="number" id="f-hrs" name="usage_hours_day" min="0" max="24" step="0.5" value="<?= h($formItem['usage_hours_day']) ?>" placeholder="4" oninput="calcLive()" style="padding:12px 14px;" required>
                        <span style="padding:12px 10px; color:#6C7A89; font-size:13px; background:#f8fafc; border-left:1px solid #e5e7eb; border-radius:0 12px 12px 0;">hrs</span>
                    </div>
                </div>
                <div class="input-group">
                    <label for="f-days">Days per month</label>
                    <div class="input-wrapper p-0">
                        <input type="number" id="f-days" name="days_per_month" min="1" max="31" value="<?= h($formItem['days_per_month']) ?>" placeholder="30" oninput="calcLive()" style="padding:12px 14px;" required>
                        <span style="padding:12px 10px; color:#6C7A89; font-size:13px; background:#f8fafc; border-left:1px solid #e5e7eb; border-radius:0 12px 12px 0;">days</span>
                    </div>
                </div>
            </div>

            <div class="card light-card flex-between" style="padding:16px 20px;">
                <div>
                    <p class="m-0 fw-bold">Currently ON</p>
                    <p class="text-muted small-text m-0">Optional running status</p>
                </div>
                <label class="toggler">
                    <input type="checkbox" id="f-ison" name="is_on" <?= !empty($formItem['is_on']) ? 'checked' : '' ?>>
                    <span class="slider"></span>
                </label>
            </div>

            <!-- Live Estimate -->
            <div class="live-est">
                <p style="color:#9ca3af; font-size:12px; margin:0 0 12px 0;">Live estimate</p>
                <div class="flex-between">
                    <div>
                        <p style="color:#9ca3af; font-size:12px; margin:0;">Monthly consumption</p>
                        <h2 style="color:#fff; margin:4px 0;" id="est-kwh">0.0 kWh</h2>
                    </div>
                    <div style="text-align:right;">
                        <p style="color:#9ca3af; font-size:12px; margin:0;">Monthly cost</p>
                        <h2 style="color:#22c55e; margin:4px 0;" id="est-cost">&#8377;0</h2>
                    </div>
                </div>
                <p style="color:#6b7280; font-size:12px; margin:8px 0 0 0;">
                    Based on your tariff of &#8377;<?= number_format($tariff, 2) ?>/kWh
                </p>
            </div>

            <button type="submit" class="btn-primary"><?= $formItem['id'] !== '' ? 'Save Changes' : 'Add Appliance' ?></button>
        </form>

        <?php if ($formItem['id'] !== ''): ?>
            <form method="POST" action="appliances.php" style="margin-top:12px;" onsubmit="return confirm('Delete this appliance?');">
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="id" value="<?= h($formItem['id']) ?>">
                <button type="submit" style="width:100%; padding:14px; border:1px solid #ef4444; border-radius:12px; background:transparent; color:#ef4444; font-size:15px; font-weight:700; cursor:pointer;">
                    Delete Appliance
                </button>
            </form>
        <?php endif; ?>
    <?php endif; ?>
</div>

<!-- Bottom Nav -->
<div class="bottom-nav">
    <a href="dashboard.php" class="nav-item"><span class="nav-icon">&#127968;</span><span>Home</span></a>
    <a href="appliances.php" class="nav-item active"><span class="nav-icon">&#128268;</span><span>Appliances</span></a>
    <a href="analytics.php" class="nav-item"><span class="nav-icon">&#128202;</span><span>Analytics</span></a>
    <a href="profile.php" class="nav-item"><span class="nav-icon">&#128100;</span><span>Profile</span></a>
</div>

<script>
    var TARIFF = <?= json_encode($tariff) ?>;

    function calcLive() {
        var wEl = document.getElementById('f-watts');
        var hEl = document.getElementById('f-hrs');
        var dEl = document.getElementById('f-days');
        if (!wEl || !hEl || !dEl) return;

        var w = parseFloat(wEl.value) || 0;
        var h = parseFloat(hEl.value) || 0;
        var d = parseInt(dEl.value, 10) || 30;
        var kwh = (w * h * d) / 1000;
        var cost = kwh * TARIFF;

        document.getElementById('est-kwh').textContent = kwh.toFixed(1) + ' kWh';
        document.getElementById('est-cost').textContent = '\u20B9' + Math.round(cost).toLocaleString('en-IN');
    }

    async function toggleAppliance(id, checkbox) {
        var isOn = checkbox.checked;
        var label = document.getElementById('toggle-label-' + id);
        var box = document.getElementById('icon-box-' + id);

        if (label) {
            label.textContent = isOn ? 'ON' : 'OFF';
            label.className = 'toggle-label ' + (isOn ? 'on' : 'off');
        }
        if (box) {
            box.className = 'app-icon-box ' + (isOn ? 'on' : 'off');
        }

        try {
            var body = new URLSearchParams();
            body.append('action', 'toggle_ajax');
            body.append('id', id);
            body.append('is_on', isOn ? '1' : '0');

            var resp = await fetch('appliances.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: body.toString()
            });
            var data = await resp.json();
            if (!data.ok) {
                throw new Error(data.error || 'Toggle failed');
            }
            window.location.reload();
        } catch (err) {
            checkbox.checked = !isOn;
            if (label) {
                label.textContent = !isOn ? 'ON' : 'OFF';
                label.className = 'toggle-label ' + (!isOn ? 'on' : 'off');
            }
            if (box) {
                box.className = 'app-icon-box ' + (!isOn ? 'on' : 'off');
            }
            alert(err.message || 'Could not update appliance status.');
        }
    }

    calcLive();
</script>
</body>
</html>
