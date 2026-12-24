var SUPABASE_URL = 'https://xweqtqlfvwihoesqimwu.supabase.co';
var SUPABASE_KEY = 'sb_publishable_tEDd-GsFZFSFK-9zqojzIQ_V1wPQKJP';
var supabase = window.supabase.createClient(SUPABASE_URL, SUPABASE_KEY);

var currentUser = null;
var profileData = null;
var budgetData = null;
var chart = null;
var totalEstCost = 0;

async function init() {
    var res = await supabase.auth.getSession();
    var session = res.data && res.data.session;
    if (!session) { window.location.href = 'login.html'; return; }
    currentUser = session.user;
    
    await fetchProfile();
    await fetchCost();
    await fetchBudget();
    updateUI();
}

async function fetchProfile() {
    var res = await supabase.from('profiles').select('*').eq('id', currentUser.id).single();
    if (!res.error && res.data) {
        profileData = res.data;
    } else {
        profileData = {
            full_name: currentUser.user_metadata?.full_name || 'User',
            phone_number: currentUser.user_metadata?.phone_number || '',
            home_type: currentUser.user_metadata?.home_type || 'Apartment',
            tariff: 7.50
        };
    }
}

async function fetchCost() {
    var res = await supabase.from('user_appliances').select('*').eq('user_id', currentUser.id);
    var apps = res.data || [];
    var monthlyKwh = apps.reduce((s, a) => s + (a.power_watts * a.usage_hours_day * (a.days_per_month || 30)) / 1000, 0);
    totalEstCost = Math.round(monthlyKwh * profileData.tariff) + 120; // 120 fixed charge
}

async function fetchBudget() {
    var res = await supabase.from('budgets').select('*').eq('user_id', currentUser.id).single();
    if (!res.error && res.data) {
        budgetData = res.data;
    } else {
        budgetData = { amount_limit: 2500, amount_used: totalEstCost };
    }
    budgetData.amount_used = totalEstCost;
}

function updateUI() {
    document.getElementById('disp-name').innerText = profileData.full_name;
    document.getElementById('disp-email').innerText = currentUser.email;
    document.getElementById('disp-home').innerText = profileData.home_type;
    document.getElementById('disp-tariff').innerText = '₹' + profileData.tariff.toFixed(2) + '/kWh';
    document.getElementById('disp-budget').innerText = '₹' + budgetData.amount_limit.toLocaleString('en-IN');
    
    var initials = profileData.full_name.split(' ').map(n => n[0]).join('').substring(0,2).toUpperCase();
    document.getElementById('user-initials').innerText = initials || 'U';
}

function showProfile() {
    document.getElementById('view-profile').style.display = 'block';
    document.getElementById('view-edit').style.display = 'none';
    document.getElementById('view-budget').style.display = 'none';
    document.getElementById('view-tariff').style.display = 'none';
    document.getElementById('view-budget-edit').style.display = 'none';
    if(document.getElementById('view-help')) document.getElementById('view-help').style.display = 'none';
    document.getElementById('view-help').style.display = 'none';
}

function showTariff() {
    document.getElementById('view-profile').style.display = 'none';
    document.getElementById('view-edit').style.display = 'none';
    document.getElementById('view-budget').style.display = 'none';
    document.getElementById('view-tariff').style.display = 'block';
    
    document.getElementById('edit-tariff').value = profileData.tariff;
}

async function saveTariff() {
    var t = document.getElementById('edit-tariff').value;
    if (t && !isNaN(t)) {
        await supabase.from('profiles').upsert({ id: currentUser.id, tariff: parseFloat(t) });
        await fetchProfile();
        await fetchCost();
        updateUI();
        showProfile();
    }
}
function showEditProfile() {
    document.getElementById('view-profile').style.display = 'none';
    document.getElementById('view-edit').style.display = 'block';
    
    document.getElementById('edit-name').value = profileData.full_name;
    document.getElementById('edit-email').value = currentUser.email;
    document.getElementById('edit-phone').value = profileData.phone_number;
    document.getElementById('edit-home').value = profileData.home_type;
}

async function saveProfile() {
    var newName = document.getElementById('edit-name').value;
    var newPhone = document.getElementById('edit-phone').value;
    var newHome = document.getElementById('edit-home').value;
    
    await supabase.from('profiles').upsert({
        id: currentUser.id,
        full_name: newName,
        phone_number: newPhone,
        home_type: newHome
    });
    
    await fetchProfile();
    updateUI();
    showProfile();
}


function showBudgetEdit() {
    document.getElementById('view-profile').style.display = 'none';
    document.getElementById('view-edit').style.display = 'none';
    document.getElementById('view-budget').style.display = 'none';
    document.getElementById('view-tariff').style.display = 'none';
    document.getElementById('view-budget-edit').style.display = 'block';
    
    document.getElementById('edit-budget').value = budgetData.amount_limit || 2500;
}


async function saveBudget() {
    var b = document.getElementById('edit-budget').value;
    if (b && !isNaN(b)) {
        var limit = parseInt(b);
        // Check if exists
        var res = await supabase.from('budgets').select('id').eq('user_id', currentUser.id).limit(1);
        if (res.data && res.data.length > 0) {
            await supabase.from('budgets').update({ amount_limit: limit }).eq('id', res.data[0].id);
        } else {
            await supabase.from('budgets').insert({ user_id: currentUser.id, month: 'Current', year: 2026, amount_limit: limit, amount_used: totalEstCost });
        }
        await fetchBudget();
        updateUI();
        showBudget();
    }
}
function showBudget() {
    document.getElementById('view-profile').style.display = 'none';
    document.getElementById('view-edit').style.display = 'none';
    document.getElementById('view-budget').style.display = 'block';
    document.getElementById('view-tariff').style.display = 'none';
    document.getElementById('view-budget-edit').style.display = 'none';
    if(document.getElementById('view-help')) document.getElementById('view-help').style.display = 'none';
    document.getElementById('view-help').style.display = 'none';

    document.getElementById('view-budget-edit').style.display = 'none';
    if(document.getElementById('view-help')) document.getElementById('view-help').style.display = 'none';
    document.getElementById('view-help').style.display = 'none';
    
    var limit = budgetData.amount_limit || 2500;
    var used = totalEstCost;
    var pct = Math.round((used / limit) * 100) || 0;
    var remaining = Math.max(0, limit - used);
    
    document.getElementById('budg-used').innerText = '₹' + used.toLocaleString('en-IN');
    document.getElementById('budg-of').innerText = 'of ₹' + limit.toLocaleString('en-IN');
    document.getElementById('budg-limit').innerText = '₹' + limit.toLocaleString('en-IN');
    document.getElementById('budg-est').innerText = '₹' + used.toLocaleString('en-IN');
    document.getElementById('budg-rem').innerText = '₹' + remaining.toLocaleString('en-IN');
    
    var badge = document.getElementById('budg-badge');
    badge.innerText = pct + '% of budget';
    if(pct > 90) { badge.style.color = '#EF4444'; badge.style.backgroundColor = 'rgba(239, 68, 68, 0.1)'; }
    else if(pct > 70) { badge.style.color = '#F59E0B'; badge.style.backgroundColor = 'rgba(245, 158, 11, 0.1)'; }
    else { badge.style.color = '#22C55E'; badge.style.backgroundColor = 'rgba(34, 197, 94, 0.1)'; }
    
    renderBudgetChart(pct);
}

function renderBudgetChart(pct) {
    if (chart) chart.destroy();
    var ctx = document.getElementById('budgetChart').getContext('2d');
    var color = pct > 90 ? '#EF4444' : (pct > 70 ? '#F59E0B' : '#22c55e');
    chart = new Chart(ctx, {
        type: 'doughnut',
        data: {
            datasets: [{
                data: [pct, Math.max(0, 100 - pct)],
                backgroundColor: [color, '#f3f4f6'],
                borderWidth: 0,
                cutout: '80%',
                circumference: 270,
                rotation: 225
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: { tooltip: { enabled: false } }
        }
    });
}

async function logout() {
    await supabase.auth.signOut();
    window.location.href = 'login.html';
}

init();

function showHelp() {
    document.getElementById('view-profile').style.display = 'none';
    document.getElementById('view-edit').style.display = 'none';
    document.getElementById('view-budget').style.display = 'none';
    document.getElementById('view-tariff').style.display = 'none';
    document.getElementById('view-budget-edit').style.display = 'none';
    if(document.getElementById('view-help')) document.getElementById('view-help').style.display = 'none';
    document.getElementById('view-help').style.display = 'block';
}
