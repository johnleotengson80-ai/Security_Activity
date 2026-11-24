const dashboard = document.querySelector('.dashboard');
const filters = document.querySelector('#filters');
const statusLine = document.querySelector('#refresh-status');
let applied = new URLSearchParams();
let pending;
let chart;

function rows(id, records, columns, emptyMessage) {
    const body = document.getElementById(id);
    const fragment = document.createDocumentFragment();
    for (const record of records) {
        const row = document.createElement('tr');
        for (const column of columns) {
            const cell = row.insertCell();
            // A typed username or browser string is always plain text.
            cell.textContent = record[column] ?? '—';
        }
        fragment.append(row);
    }
    if (!records.length) {
        const row = document.createElement('tr');
        const cell = row.insertCell();
        cell.colSpan = columns.length;
        cell.textContent = emptyMessage;
        fragment.append(row);
    }
    body.replaceChildren(fragment);
}

function render(data) {
    for (const [key, count] of Object.entries(data.summary)) {
        document.getElementById('metric-' + key).textContent = count;
    }
    rows('ips', data.ips.map(ip => ({...ip, status: Number(ip.blocked) ? 'Blocked' : 'Unblocked'})),
        ['ip_address', 'failures', 'status'], 'No failed log-ins in the last 24 hours.');
    rows('flags', data.flags, ['flag_date', 'pattern_type', 'target', 'details'], 'No flags recorded.');
    rows('events', data.events, ['created_at', 'event_type', 'username_typed', 'user_id', 'ip_address', 'user_agent', 'details'],
        'No events match these filters.');
    rows('hours', data.hours, ['start', 'failures'], '');
    const series = {labels: data.hours.map(hour => hour.start),
        datasets: [{label: 'Failed log-ins', data: data.hours.map(hour => hour.failures), backgroundColor: '#206580'}]};
    if (!chart) {
        chart = new Chart(document.querySelector('#failure-chart'), {type: 'bar', data: series,
            options: {animation: false, maintainAspectRatio: false, plugins: {legend: {display: false}},
                scales: {y: {beginAtZero: true, ticks: {precision: 0}}, x: {ticks: {maxTicksLimit: 6}}}}});
    } else {
        chart.data = series;
        chart.update();
    }
}

async function refresh(params = applied) {
    if (pending) pending.abort();
    pending = new AbortController();
    const query = new URLSearchParams(params);
    query.set('page', 'dashboard_data');
    try {
        const response = await fetch('?' + query, {signal: pending.signal, cache: 'no-store'});
        if (response.status === 401 || response.status === 403) {
            location.replace('?page=dashboard');
            return;
        }
        if (response.status === 422) {
            document.querySelector('#filter-error').textContent = (await response.json()).error;
            return;
        }
        if (!response.ok) throw new Error();
        const data = await response.json();
        render(data);
        applied = params;
        statusLine.textContent = 'Updated ' + data.updated + ' PHT · Refreshes every minute';
    } catch (error) {
        if (error.name !== 'AbortError') statusLine.textContent = 'Refresh failed. The displayed figures may be out of date.';
    }
}
filters.addEventListener('submit', event => {
    event.preventDefault();
    document.querySelector('#filter-error').textContent = '';
    refresh(new URLSearchParams(new FormData(filters)));
});
filters.addEventListener('reset', () => {
    document.querySelector('#filter-error').textContent = '';
    refresh(new URLSearchParams());
});
refresh();
setInterval(() => { if (!document.hidden) refresh(); }, Number(dashboard.dataset.refresh) * 1000);
