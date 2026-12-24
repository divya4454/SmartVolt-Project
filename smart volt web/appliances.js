const SUPABASE_URL = 'https://xweqtqlfvwihoesqimwu.supabase.co';
const SUPABASE_KEY = 'sb_publishable_tEDd-GsFZFSFK-9zqojzIQ_V1wPQKJP';
const supabase = window.supabase.createClient(SUPABASE_URL, SUPABASE_KEY);

const TARIFF = 7.50;
let user = null;
let appliancesList = [];

async function init() {
    const { data } = await supabase.auth.getUser();
    if (!data.user) { window.location.href = 'login.html'; return; }
    user = data.user;
    fetchAppliances();
}

async function fetchAppliances() {
    const { data, error } = await supabase.from('user_appliances').select('*').order('created_at', { ascending: false });
    if (error) { console.error(error); return; }
    appliancesList = data;
    renderList();
}

function renderList() {
    const listDiv = document.getElementById('appliance-list');
    let html = '';
    let totalKwh = 0;
    let totalCost = 0;
    let runningCount = 0;

    appliancesList.forEach(app => {
        const kwh = ((app.power_watts * app.usage_hours_day * app.days_per_month) / 1000).toFixed(1);
        const cost = Math.round(kwh * TARIFF);
        const costPerDay = Math.round((app.power_watts * app.usage_hours_day / 1000) * TARIFF);
        
        totalKwh += parseFloat(kwh);
        totalCost += cost;
        if (app.is_on) runningCount++;

        html += 
        <div class="card light-card flex-between" onclick="editAppliance('')" style="cursor:pointer; margin-bottom: 12px; padding: 16px;">
            <div class="flex-row">
                <div class="icon-circle ">🔌</div>
                <div class="ml-3">
                    <h4 class="m-0"> ❯</h4>
                    <p class="text-muted small-text m-0 mt-1"> W ·  hrs/day · ₹/day</p>
                </div>
            </div>
            <div onclick="event.stopPropagation()">
                <label class="toggle-switch">
                    <input type="checkbox"  onchange="toggleStatus('', this.checked)">
                    <span class="slider"></span>
                </label>
                <div class="text-center mt-1" style="font-size: 10px; font-weight:bold; color: ;"></div>
            </div>
        </div>;
    });

    listDiv.innerHTML = html;
    document.getElementById('total-cost').innerText = ₹;
    document.getElementById('total-units').innerText = ${Math.round(totalKwh)} kWh;
    document.getElementById('device-count').innerText = ${appliancesList.length} devices ·  running;
}

async function toggleStatus(id, status) {
    await supabase.from('user_appliances').update({ is_on: status }).eq('id', id);
    fetchAppliances();
}

function showList() {
    document.getElementById('view-list').style.display = 'block';
    document.getElementById('view-form').style.display = 'none';
}

function showForm() {
    document.getElementById('view-list').style.display = 'none';
    document.getElementById('view-form').style.display = 'block';
    document.getElementById('form-title').innerText = 'Add Appliance';
    document.getElementById('appliance-id').value = '';
    document.getElementById('app-name').value = '';
    document.getElementById('app-watts').value = '';
    document.getElementById('app-hours').value = '';
    document.getElementById('app-days').value = '30';
    document.getElementById('app-status').checked = false;
    calculateEstimate();
}

function editAppliance(id) {
    const app = appliancesList.find(a => a.id === id);
    if(!app) return;
    
    document.getElementById('view-list').style.display = 'none';
    document.getElementById('view-form').style.display = 'block';
    document.getElementById('form-title').innerText = 'Edit Appliance';
    
    document.getElementById('appliance-id').value = app.id;
    document.getElementById('app-name').value = app.name;
    document.getElementById('app-category').value = app.category || 'Other';
    document.getElementById('app-watts').value = app.power_watts;
    document.getElementById('app-hours').value = app.usage_hours_day;
    document.getElementById('app-days').value = app.days_per_month;
    document.getElementById('app-status').checked = app.is_on;
    
    calculateEstimate();
}

function calculateEstimate() {
    const watts = parseFloat(document.getElementById('app-watts').value) || 0;
    const hours = parseFloat(document.getElementById('app-hours').value) || 0;
    const days = parseFloat(document.getElementById('app-days').value) || 0;
    
    const kwh = (watts * hours * days) / 1000;
    const cost = kwh * TARIFF;
    
    document.getElementById('est-kwh').innerText = ${Math.round(kwh)} kWh;
    document.getElementById('est-cost').innerText = ₹;
}

async function saveAppliance() {
    const id = document.getElementById('appliance-id').value;
    const payload = {
        user_id: user.id,
        name: document.getElementById('app-name').value,
        category: document.getElementById('app-category').value,
        power_watts: parseInt(document.getElementById('app-watts').value) || 0,
        usage_hours_day: parseFloat(document.getElementById('app-hours').value) || 0,
        days_per_month: parseInt(document.getElementById('app-days').value) || 0,
        is_on: document.getElementById('app-status').checked
    };

    if (id) {
        await supabase.from('user_appliances').update(payload).eq('id', id);
    } else {
        await supabase.from('user_appliances').insert([payload]);
    }
    
    showList();
    fetchAppliances();
}

init();
