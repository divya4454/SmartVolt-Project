// Initialize Charts
const ctxLine = document.getElementById('lineChart').getContext('2d');
new Chart(ctxLine, {
    type: 'line',
    data: {
        labels: ['Fri', 'Sat', 'Sun', 'Mon', 'Tue', 'Wed', 'Today'],
        datasets: [{
            data: [8, 9, 8.5, 7, 7.5, 8.5, 7.5],
            borderColor: '#3b82f6',
            backgroundColor: 'rgba(59, 130, 246, 0.1)',
            borderWidth: 2,
            fill: true,
            tension: 0.4,
            pointRadius: 0
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: { legend: { display: false } },
        scales: {
            y: { beginAtZero: true, max: 12, ticks: { stepSize: 3, color: '#9ca3af' }, grid: { color: '#f3f4f6' }, border: { display: false } },
            x: { grid: { display: false }, ticks: { color: '#9ca3af' }, border: { display: false } }
        }
    }
});

const ctxBar = document.getElementById('barChart').getContext('2d');
new Chart(ctxBar, {
    type: 'bar',
    data: {
        labels: ['W1', 'W2', 'W3', 'W4'],
        datasets: [{
            data: [60, 70, 62, 58],
            backgroundColor: '#10b981',
            borderRadius: 4,
            barPercentage: 0.4
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: { legend: { display: false } },
        scales: {
            y: { display: false, beginAtZero: true },
            x: { grid: { display: false }, ticks: { color: '#9ca3af' }, border: { display: false } }
        }
    }
});

const appliances = [
    { name: 'Air Conditioner', cost: '₹680', pct: 40, color: '#10b981' },
    { name: 'Refrigerator', cost: '₹324', pct: 19, color: '#3b82f6' },
    { name: 'Water Heater', cost: '₹270', pct: 16, color: '#f59e0b' },
    { name: 'Lights', cost: '₹169', pct: 10, color: '#111827' },
    { name: 'Others', cost: '₹275', pct: 16, color: '#9ca3af' }
];

const ctxDonut = document.getElementById('donutChart').getContext('2d');
new Chart(ctxDonut, {
    type: 'doughnut',
    data: {
        labels: appliances.map(a => a.name),
        datasets: [{
            data: appliances.map(a => a.pct),
            backgroundColor: appliances.map(a => a.color),
            borderWidth: 3,
            cutout: '75%'
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: { legend: { display: false }, tooltip: { enabled: false } }
    }
});

// Build Legend
const legendHtml = appliances.map(a => 
    <div class="legend-item">
        <div class="flex-row">
            <span class="legend-dot" style="background:"></span>
            <span class="text-muted"></span>
        </div>
        <div class="flex-row">
            <span class="text-muted mr-2"></span>
            <span class="fw-bold">%</span>
        </div>
    </div>
).join('');
document.getElementById('legend').innerHTML = legendHtml;
