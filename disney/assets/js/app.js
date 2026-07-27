const API = 'api/dashboard.php';
const state = { parks: [], attractions: [], charts: {}, activeView: 'overview' };

const $ = (id) => document.getElementById(id);
const esc = (value) => String(value ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[c]));
const num = (value, fallback = '—') => value === null || value === undefined || value === '' ? fallback : Number(value).toLocaleString();
const minutes = (value) => value === null || value === undefined || value === '' ? '—' : `${Number(value)} min`;
const pct = (value) => value === null || value === undefined ? '—' : `${Number(value).toFixed(1)}%`;
const dateTime = (value) => value ? new Date(value.replace(' ', 'T') + 'Z').toLocaleString() : '—';
const timeOnly = (value) => value ? new Date(value.replace(' ', 'T') + 'Z').toLocaleTimeString([], {hour:'numeric', minute:'2-digit'}) : '—';

async function api(params) {
    const url = new URL(API, window.location.href);
    Object.entries(params).forEach(([k,v]) => {
        if (v !== '' && v !== null && v !== undefined) url.searchParams.set(k, v);
    });
    const response = await fetch(url, {cache: 'no-store'});
    const payload = await response.json();
    if (!response.ok || !payload.ok) throw new Error(payload.error || 'Request failed');
    return payload;
}

function toast(message) {
    const node = $('toast');
    node.textContent = message;
    node.classList.add('show');
    clearTimeout(node._timer);
    node._timer = setTimeout(() => node.classList.remove('show'), 3200);
}

function statusBadge(status) {
    const value = status || 'UNKNOWN';
    const cls = value === 'OPERATING' ? 'good' : ['DOWN','TEMPORARILY_CLOSED'].includes(value) ? 'bad' : 'warn';
    return `<span class="badge ${cls}">${esc(value.replaceAll('_',' '))}</span>`;
}

function destroyChart(name) {
    if (state.charts[name]) {
        state.charts[name].destroy();
        delete state.charts[name];
    }
}

function chart(name, canvasId, config) {
    destroyChart(name);
    const canvas = $(canvasId);
    if (!canvas || !window.Chart) return;
    state.charts[name] = new Chart(canvas, config);
}

async function loadParks() {
    const payload = await api({action: 'parks'});
    state.parks = payload.parks;
    ['attractionPark', 'trendPark'].forEach(id => {
        const select = $(id);
        const current = select.value;
        select.innerHTML = `<option value="">All parks</option>` + state.parks.map(p =>
            `<option value="${esc(p.park_entity_id)}">${esc(p.park_name)}</option>`
        ).join('');
        select.value = current;
    });
}

async function loadOverview() {
    const payload = await api({action: 'summary'});
    const s = payload.summary || {};
    $('metricAverageWait').textContent = minutes(s.average_wait);
    $('metricOperating').textContent = num(s.operating_count, '0');
    $('metricDown').textContent = num(s.down_count, '0');
    $('metricLongest').textContent = minutes(s.longest_wait);
    $('latestPoll').textContent = s.latest_poll ? `Latest poll ${dateTime(s.latest_poll)}` : 'No current records';
    $('dataStatus').textContent = s.latest_poll ? 'Database connected' : 'No live data';
    $('parkCards').innerHTML = payload.parks.length ? payload.parks.map(p => `
        <div class="park-card">
            <h3>${esc(p.park_name)}</h3>
            <div class="park-stats">
                <div><strong>${minutes(p.average_wait)}</strong><span>Avg wait</span></div>
                <div><strong>${num(p.operating_count, '0')}</strong><span>Operating</span></div>
                <div><strong>${minutes(p.longest_wait)}</strong><span>Longest</span></div>
            </div>
        </div>`).join('') : `<div class="empty">No parks found</div>`;

    $('topWaitsBody').innerHTML = payload.top_waits.length ? payload.top_waits.map(r => `
        <tr><td>${esc(r.entity_name)}</td><td>${statusBadge(r.operating_status)}</td><td><strong>${minutes(r.standby_wait_minutes)}</strong></td></tr>
    `).join('') : `<tr><td colspan="3" class="empty">No wait-time records</td></tr>`;

    const trend = await api({action: 'trend', period: 'daily', limit: 30});
    chart('overview', 'overviewTrendChart', {
        type: 'line',
        data: {
            labels: trend.trend.map(r => r.bucket_label),
            datasets: [{
                label: 'Average wait',
                data: trend.trend.map(r => r.avg_wait_minutes),
                borderColor: '#6ea8fe',
                backgroundColor: 'rgba(110,168,254,.15)',
                fill: true,
                tension: .3
            }]
        },
        options: chartOptions('Minutes')
    });
}

async function loadAttractions() {
    const payload = await api({
        action: 'attractions',
        park: $('attractionPark').value,
        status: $('attractionStatus').value,
        search: $('attractionSearch').value,
        limit: 500
    });
    state.attractions = payload.attractions;
    $('attractionsBody').innerHTML = state.attractions.length ? state.attractions.map(r => `
        <tr>
            <td><strong>${esc(r.entity_name)}</strong><br><small>${esc(r.entity_type || '')}</small></td>
            <td>${esc(r.park_name || 'Unknown')}</td>
            <td>${statusBadge(r.operating_status)}</td>
            <td>${minutes(r.standby_wait_minutes)}</td>
            <td>${minutes(r.single_rider_wait_minutes)}</td>
            <td>${r.return_start_time ? `${timeOnly(r.return_start_time)}–${timeOnly(r.return_end_time)}` : '—'}</td>
            <td>${dateTime(r.source_polled_at)}</td>
        </tr>
    `).join('') : `<tr><td colspan="7" class="empty">No attractions match these filters</td></tr>`;
    populateTrendAttractions();
}

function populateTrendAttractions() {
    const select = $('trendAttraction');
    const park = $('trendPark').value;
    const rows = state.attractions.filter(r => !park || r.park_entity_id === park);
    const current = select.value;
    select.innerHTML = `<option value="">Park-wide average</option>` + rows.map(r =>
        `<option value="${esc(r.entity_id)}">${esc(r.entity_name)}</option>`
    ).join('');
    if ([...select.options].some(o => o.value === current)) select.value = current;
}

function chartOptions(yTitle) {
    return {
        responsive: true,
        maintainAspectRatio: false,
        interaction: {mode: 'index', intersect: false},
        plugins: {legend: {labels: {color: '#eef5ff'}}},
        scales: {
            x: {ticks: {color: '#94a7bf'}, grid: {color: 'rgba(148,167,191,.10)'}},
            y: {
                beginAtZero: true,
                title: {display: true, text: yTitle, color: '#94a7bf'},
                ticks: {color: '#94a7bf'}, grid: {color: 'rgba(148,167,191,.10)'}
            }
        }
    };
}

async function loadTrends() {
    const payload = await api({
        action: 'trend',
        period: $('trendPeriod').value,
        park_id: $('trendPark').value,
        entity_id: $('trendAttraction').value,
        limit: 120
    });
    const rows = payload.trend;
    const labels = rows.map(r => r.bucket_label);

    chart('trend', 'trendChart', {
        type: 'line',
        data: {labels, datasets: [
            {label: 'Average wait', data: rows.map(r => r.avg_wait_minutes), borderColor: '#6ea8fe', tension: .25},
            {label: 'Maximum wait', data: rows.map(r => r.max_wait_minutes), borderColor: '#9b8cff', tension: .25}
        ]},
        options: chartOptions('Minutes')
    });

    chart('range', 'rangeChart', {
        type: 'line',
        data: {labels, datasets: [
            {label: 'Minimum', data: rows.map(r => r.min_wait_minutes), borderColor: '#4ed39a', tension: .25},
            {label: 'Average', data: rows.map(r => r.avg_wait_minutes), borderColor: '#6ea8fe', tension: .25},
            {label: 'Maximum', data: rows.map(r => r.max_wait_minutes), borderColor: '#ff7d8b', tension: .25}
        ]},
        options: chartOptions('Minutes')
    });

    chart('availability', 'availabilityChart', {
        type: 'bar',
        data: {labels, datasets: [
            {label: 'Operating %', data: rows.map(r => r.open_percentage), backgroundColor: 'rgba(78,211,154,.70)'}
        ]},
        options: chartOptions('Percent')
    });
}

async function loadReliability() {
    const days = $('reliabilityDays').value;
    const [reliability, events] = await Promise.all([
        api({action: 'reliability', days}),
        api({action: 'status_events', days})
    ]);
    $('reliabilityBody').innerHTML = reliability.reliability.length ? reliability.reliability.map(r => `
        <tr>
            <td>${esc(r.entity_name)}</td><td>${esc(r.park_name || 'Unknown')}</td>
            <td>${pct(r.operating_percentage)}</td><td>${minutes(r.average_wait)}</td><td>${num(r.downtime_samples, '0')}</td>
        </tr>
    `).join('') : `<tr><td colspan="5" class="empty">No reliability data yet</td></tr>`;

    $('eventsList').innerHTML = events.events.length ? events.events.map(e => `
        <div class="event-item">
            <strong>${esc(e.entity_name)} ${statusBadge(e.status_value)}</strong>
            <span>${esc(e.park_name || 'Unknown park')} · ${num(e.duration_minutes, '0')} minutes · ${e.is_active == 1 ? 'Active' : dateTime(e.event_started_at)}</span>
        </div>
    `).join('') : `<div class="empty">No recent status events</div>`;
}

async function loadSchedules() {
    const payload = await api({action: 'schedules', days: 21});
    $('schedulesBody').innerHTML = payload.schedules.length ? payload.schedules.map(r => `
        <tr>
            <td>${esc(r.schedule_date)}</td><td>${esc(r.park_name)}</td><td>${esc(r.schedule_type || 'Operating')}</td>
            <td>${timeOnly(r.opening_time)}</td><td>${timeOnly(r.closing_time)}</td><td>${esc(r.description || '')}</td>
        </tr>
    `).join('') : `<tr><td colspan="6" class="empty">No upcoming schedule records</td></tr>`;
}

async function refreshActive() {
    try {
        $('refreshButton').disabled = true;
        if (state.activeView === 'overview') await loadOverview();
        if (state.activeView === 'attractions') await loadAttractions();
        if (state.activeView === 'trends') await loadTrends();
        if (state.activeView === 'reliability') await loadReliability();
        if (state.activeView === 'schedules') await loadSchedules();
        toast('Dashboard refreshed');
    } catch (error) {
        toast(error.message);
        $('dataStatus').textContent = 'Database error';
    } finally {
        $('refreshButton').disabled = false;
    }
}

function showView(name) {
    state.activeView = name;
    document.querySelectorAll('.view').forEach(v => v.classList.toggle('active', v.id === `view-${name}`));
    document.querySelectorAll('.nav-link').forEach(v => v.classList.toggle('active', v.dataset.view === name));
    const titles = {
        overview: ['Overview', 'Live conditions across Walt Disney World'],
        attractions: ['Attractions', 'Current wait times, status, and queue information'],
        trends: ['Trends', 'Hourly, daily, weekly, monthly, and yearly analysis'],
        reliability: ['Reliability', 'Downtime, status events, and operating percentage'],
        schedules: ['Schedules', 'Upcoming park operating hours']
    };
    $('pageTitle').textContent = titles[name][0];
    $('pageSubtitle').textContent = titles[name][1];
    $('sidebar').classList.remove('open');
    refreshActive();
}

document.addEventListener('DOMContentLoaded', async () => {
    document.querySelectorAll('.nav-link').forEach(button =>
        button.addEventListener('click', () => showView(button.dataset.view))
    );
    $('menuButton').addEventListener('click', () => $('sidebar').classList.toggle('open'));
    $('refreshButton').addEventListener('click', refreshActive);

    let searchTimer;
    ['attractionPark','attractionStatus'].forEach(id => $(id).addEventListener('change', loadAttractions));
    $('attractionSearch').addEventListener('input', () => {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(loadAttractions, 300);
    });
    $('trendPark').addEventListener('change', () => { populateTrendAttractions(); loadTrends(); });
    $('trendAttraction').addEventListener('change', loadTrends);
    $('trendPeriod').addEventListener('change', loadTrends);
    $('reliabilityDays').addEventListener('change', loadReliability);

    try {
        await loadParks();
        await loadAttractions();
        await loadOverview();
    } catch (error) {
        toast(error.message);
        $('dataStatus').textContent = 'Configuration required';
    }
});
