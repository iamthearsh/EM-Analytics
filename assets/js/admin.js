/**
 * EM Analytics - Admin Dashboard
 */

document.addEventListener('DOMContentLoaded', function () {
    const data = window.emAnalyticsData;
    if (!data) return;

    // Update stats
    document.getElementById('stat-today').textContent = data.stats.today.toLocaleString();
    document.getElementById('stat-week').textContent = data.stats.week.toLocaleString();
    document.getElementById('stat-month').textContent = data.stats.month.toLocaleString();

    // Pageviews Chart
    const dailyLabels = data.daily.map(d => {
        const date = new Date(d.date);
        return date.toLocaleDateString('en-US', { weekday: 'short' });
    });
    const dailyData = data.daily.map(d => d.views);

    new Chart(document.getElementById('chart-pageviews'), {
        type: 'line',
        data: {
            labels: dailyLabels,
            datasets: [{
                label: 'Pageviews',
                data: dailyData,
                borderColor: '#667eea',
                backgroundColor: 'rgba(102, 126, 234, 0.1)',
                fill: true,
                tension: 0.4
            }]
        },
        options: {
            responsive: true,
            plugins: { legend: { display: false } },
            scales: {
                y: { beginAtZero: true }
            }
        }
    });

    // Devices Chart
    const deviceLabels = data.devices.map(d => d.device || 'Unknown');
    const deviceData = data.devices.map(d => d.count);

    new Chart(document.getElementById('chart-devices'), {
        type: 'doughnut',
        data: {
            labels: deviceLabels,
            datasets: [{
                data: deviceData,
                backgroundColor: ['#667eea', '#f59e0b', '#10b981', '#ef4444']
            }]
        },
        options: {
            responsive: true,
            plugins: { legend: { position: 'bottom' } }
        }
    });

    // Top Pages Table
    const pagesBody = document.querySelector('#table-pages tbody');
    data.pages.forEach(page => {
        const row = document.createElement('tr');
        row.innerHTML = `<td>${page.page_title || page.page_url}</td><td>${page.views}</td>`;
        pagesBody.appendChild(row);
    });

    // Top Referrers Table
    const refBody = document.querySelector('#table-referrers tbody');
    data.referrers.forEach(ref => {
        const row = document.createElement('tr');
        const source = ref.referrer ? new URL(ref.referrer).hostname : 'Direct';
        row.innerHTML = `<td>${source}</td><td>${ref.views}</td>`;
        refBody.appendChild(row);
    });
});
