var _supabase = window.supabase.createClient(
    'https://xweqtqlfvwihoesqimwu.supabase.co',
    'sb_publishable_tEDd-GsFZFSFK-9zqojzIQ_V1wPQKJP'
);

function getGreeting() {
    var h = new Date().getHours();
    if (h < 12) return 'Good Morning,';
    if (h < 17) return 'Good Afternoon,';
    return 'Good Evening,';
}

function getMonthName() {
    return ['January','February','March','April','May','June','July','August','September','October','November','December'][new Date().getMonth()];
}

function el(id) { return document.getElementById(id); }

function fmt(num) { return Math.round(num).toLocaleString('en-IN'); }

async function initDashboard() {
    // Set greeting
    var greetEl = document.querySelector('.greeting');
    if (greetEl) greetEl.textContent = getGreeting();

    // Update month label
    var billLabel = document.querySelector('.text-gray');
    if (billLabel) billLabel.textContent = 'Estimated bill · ' + getMonthName();

    // Check session
    var result = await _supabase.auth.getSession();
    var session = result.data && result.data.session;
    if (!session) { window.location.href = 'login.html'; return; }

    var user = session.user;
    var fullName = (user.user_metadata && user.user_metadata.full_name) ? user.user_metadata.full_name : user.email;
    var firstName = fullName.split(' ')[0];
    if (el('user-display-name')) el('user-display-name').textContent = firstName;
    if (el('user-avatar')) el('user-avatar').textContent = firstName.charAt(0).toUpperCase();

    // Fetch appliances
    var appRes = await _supabase.from('user_appliances').select('*').eq('user_id', user.id);
    var appliances = (appRes.data) || [];

    // Fetch profile (tariff)
    var profRes = await _supabase.from('profiles').select('tariff').eq('id', user.id).single();
    var tariff = (profRes.data && profRes.data.tariff) ? parseFloat(profRes.data.tariff) : 7.50;

    // Fetch budget
    var budRes = await _supabase.from('budgets').select('*').eq('user_id', user.id).limit(1);
    var budget = (budRes.data && budRes.data.length > 0) ? budRes.data[0] : null;
    var budgetLimit = budget ? parseFloat(budget.amount_limit) : 0;

    // Calculate from appliances
    var totalMonthlyKwh = appliances.reduce(function(sum, a) {
        return sum + (a.power_watts * a.usage_hours_day * (a.days_per_month || 30)) / 1000;
    }, 0);

    var totalDailyKwh = appliances.reduce(function(sum, a) {
        return sum + (a.power_watts * a.usage_hours_day) / 1000;
    }, 0);

    // Current usage = appliances that are ON × hours elapsed today
    var hoursElapsed = new Date().getHours() + new Date().getMinutes() / 60;
    var currentKwh = appliances.reduce(function(sum, a) {
        if (a.is_on) return sum + (a.power_watts * Math.min(a.usage_hours_day, hoursElapsed)) / 1000;
        return sum;
    }, 0);

    var estimatedBill = (totalMonthlyKwh * tariff) + 120; // Added 120 fixed charge
    var usedCost = currentKwh * tariff * 30; // rough monthly equivalent

    // Update Bill card
    if (el('dash-bill')) el('dash-bill').textContent = '\u20B9' + fmt(estimatedBill);
    if (el('dash-bill-sub')) el('dash-bill-sub').textContent = fmt(totalMonthlyKwh) + ' kWh this month · ' + appliances.length + ' appliances';
    if (el('dash-bill-change')) el('dash-bill-change').textContent = '\u20B9' + fmt(estimatedBill);

    // Update Usage cards
    if (el('dash-cur-kwh')) el('dash-cur-kwh').textContent = currentKwh.toFixed(1);
    if (el('dash-proj-kwh')) el('dash-proj-kwh').textContent = totalDailyKwh.toFixed(1);
    if (el('dash-proj-sub')) {
        var running = appliances.filter(function(a) { return a.is_on; }).length;
        el('dash-proj-sub').textContent = running + ' appliances running now';
        el('dash-proj-sub').className = running > 0 ? 'text-green small-text' : 'text-muted small-text';
    }

    // Update Budget card
    if (budgetLimit > 0) {
        var pct = Math.min(100, Math.round((estimatedBill / budgetLimit) * 100));
        var remaining = Math.max(0, budgetLimit - estimatedBill);
        if (el('dash-budget')) el('dash-budget').textContent = '\u20B9' + fmt(budgetLimit);
        if (el('dash-pct')) el('dash-pct').textContent = pct + '% used';
        if (el('dash-progress')) el('dash-progress').style.width = pct + '%';
        if (el('dash-remaining')) el('dash-remaining').textContent = '\u20B9' + fmt(remaining) + ' remaining this month';
        if (el('dash-budget-badge')) {
            el('dash-budget-badge').style.display = pct >= 80 ? 'inline-block' : 'none';
        }
    } else {
        if (el('dash-budget')) el('dash-budget').textContent = 'Not set';
        if (el('dash-remaining')) el('dash-remaining').textContent = 'Set a budget in Profile \u2192 Monthly Budget';
    }
}

async function logout() {
    await _supabase.auth.signOut();
    window.location.href = 'login.html';
}

initDashboard();
