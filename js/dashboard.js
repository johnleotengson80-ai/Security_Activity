'use strict';

// ==========================================
// SECURITY DASHBOARD
// ==========================================

const dashboard = document.querySelector('.security-dashboard');
const filters = document.querySelector('#filters');
const statusLine = document.querySelector('#refresh-status');
const refreshButton = document.querySelector('#refresh-dashboard');
const monitoringIndicator = document.querySelector('#monitoring-indicator');
const filterError = document.querySelector('#filter-error');
const eventCount = document.querySelector('#event-count');

let applied = new URLSearchParams();
let pending = null;
let chart = null;

// ==========================================
// SECURITY EVENT PRESENTATION
// ==========================================

function eventTone(event) {

    const tones = {

        LOGIN_SUCCESS: 'success',
        LOGIN_FAILED: 'danger',
        OTP_SENT: 'primary',
        OTP_FAILED: 'danger',
        ALERT_EMAIL_SENT: 'warning',
        ADMIN_ACCESS_DENIED: 'danger',
        CSRF_REJECTED: 'danger',
        ADMIN_VIEWED_DASHBOARD: 'neutral'

    };

    return Object.hasOwn(tones, event)
        ? tones[event]
        : 'neutral';
}

function createEventLabel(event) {

    const label = document.createElement('span');

    label.className =
        'security-event-label event-' + eventTone(event);

    label.textContent = event || '-';

    return label;
}

function createIPLabel(status) {

    const label = document.createElement('span');

    label.className =
        'security-event-label ' +
        (status === 'Blocked'
            ? 'event-danger'
            : 'event-neutral');

    label.textContent = status;

    return label;
}

// ==========================================
// SAFE TABLE RENDERING
// ==========================================

function rows(id, records, columns, emptyMessage) {

    const body = document.getElementById(id);

    if (!body) return;

    const fragment = document.createDocumentFragment();

    for (const record of records) {

        const row = document.createElement('tr');

        for (const column of columns) {

            const cell = row.insertCell();

            const value = record[column] ?? '-';

            if (column === 'event_type') {

                cell.append(
                    createEventLabel(String(value))
                );

            } else if (
                id === 'ips' &&
                column === 'status'
            ) {

                cell.append(
                    createIPLabel(String(value))
                );

            } else {

                // Usernames, IP addresses and browser
                // information are rendered as plain text.

                cell.textContent = value;
            }

            if (
                column === 'ip_address' ||
                column === 'failures' ||
                column === 'user_id'
            ) {

                cell.classList.add('numeric-cell');
            }
        }

        fragment.append(row);
    }

    if (!records.length) {

        const row = document.createElement('tr');
        const cell = row.insertCell();

        cell.colSpan = columns.length;
        cell.className = 'security-table-empty';
        cell.textContent = emptyMessage;

        fragment.append(row);
    }

    body.replaceChildren(fragment);
}

// ==========================================
// FAILED LOGIN CHART
// ==========================================

function renderChart(hours) {

    // The exact-count table remains available
    // even if Chart.js fails to load.

    if (typeof Chart === 'undefined') {

        const canvas =
            document.querySelector('#failure-chart');

        if (canvas) {
            canvas.hidden = true;
        }

        return;
    }

    const series = {

        labels: hours.map(hour => hour.start),

        datasets: [

            {
                label: 'Failed logins',

                data: hours.map(
                    hour => Number(hour.failures)
                ),

                backgroundColor: '#DC6262',

                hoverBackgroundColor: '#B91C1C',

                borderRadius: 5,

                borderSkipped: false,

                maxBarThickness: 22
            }

        ]
    };

    if (!chart) {

        chart = new Chart(
            document.querySelector('#failure-chart'),
            {

                type: 'bar',

                data: series,

                options: {

                    responsive: true,

                    animation: false,

                    maintainAspectRatio: false,

                    interaction: {

                        mode: 'index',
                        intersect: false

                    },

                    plugins: {

                        legend: {
                            display: false
                        },

                        tooltip: {

                            backgroundColor: '#172B24',

                            padding: 12,

                            cornerRadius: 8,

                            displayColors: false

                        }
                    },

                    scales: {

                        y: {

                            beginAtZero: true,

                            ticks: {

                                precision: 0,

                                color: '#62736B',

                                font: {
                                    size: 11
                                }

                            },

                            grid: {

                                color: '#E5EBE7'

                            },

                            border: {
                                display: false
                            }

                        },

                        x: {

                            ticks: {

                                maxTicksLimit: 6,

                                maxRotation: 0,

                                color: '#62736B',

                                font: {
                                    size: 10
                                }

                            },

                            grid: {
                                display: false
                            },

                            border: {
                                display: false
                            }
                        }
                    }
                }
            }
        );

    } else {

        chart.data = series;
        chart.update('none');

    }
}

// ==========================================
// RENDER DASHBOARD DATA
// ==========================================

function render(data) {

    // Security metrics.

    for (const [key, count] of Object.entries(data.summary)) {

        const metric =
            document.getElementById('metric-' + key);

        if (metric) {

            metric.textContent = count;

        }
    }

    // Top IP addresses.

    rows(

        'ips',

        data.ips.map(ip => ({

            ...ip,

            status: Number(ip.blocked)
                ? 'Blocked'
                : 'Unblocked'

        })),

        ['ip_address', 'failures', 'status'],

        'No failed logins in the last 24 hours.'
    );

    // Monitoring findings.

    rows(

        'flags',

        data.flags,

        [
            'flag_date',
            'pattern_type',
            'target',
            'details'
        ],

        'No monitoring flags recorded.'
    );

    // Activity log.

    rows(

        'events',

        data.events,

        [
            'created_at',
            'event_type',
            'username_typed',
            'user_id',
            'ip_address',
            'user_agent',
            'details'
        ],

        'No security events match the selected filters.'
    );

    eventCount.textContent =
        data.events.length +
        (data.events.length === 1
            ? ' event displayed'
            : ' events displayed');

    // Accessible hourly counts.

    rows(

        'hours',

        data.hours,

        ['start', 'failures'],

        'No hourly data available.'
    );

    renderChart(data.hours);
}

// ==========================================
// REFRESH INDICATOR
// ==========================================

function setMonitoringState(state, message) {

    monitoringIndicator.dataset.state = state;

    statusLine.textContent = message;
}

// ==========================================
// REFRESH DASHBOARD
// ==========================================

async function refresh(params = applied) {

    if (pending) {
        pending.abort();
    }

    const controller = new AbortController();

    pending = controller;

    const query = new URLSearchParams(params);

    query.set('page', 'dashboard_data');

    refreshButton.disabled = true;

    refreshButton.classList.add('is-refreshing');

    setMonitoringState(
        'loading',
        'Refreshing security activity...'
    );

    try {

        const response = await fetch(

            '?' + query.toString(),

            {

                signal: controller.signal,

                cache: 'no-store',

                credentials: 'same-origin'

            }
        );

        if (response.status === 401 ||
            response.status === 403) {

            location.replace('?page=dashboard');

            return;
        }

        if (response.status === 422) {

            const error = await response.json();

            filterError.textContent =
                error.error || 'Invalid filter values.';

            setMonitoringState(

                'warning',

                'Filters were not applied. Showing previous results.'

            );

            return;
        }

        if (!response.ok) {

            throw new Error('Dashboard request failed.');

        }

        const data = await response.json();

        // Ignore a superseded request.

        if (pending !== controller) {
            return;
        }

        render(data);

        applied = new URLSearchParams(params);

        const refreshSeconds =
            Number(dashboard.dataset.refresh);

        setMonitoringState(

            'ready',

            'Updated ' + data.updated +
            ' PHT | Refreshes every ' +
            refreshSeconds + ' seconds'

        );

    } catch (error) {

        if (
            error.name !== 'AbortError' &&
            pending === controller
        ) {

            setMonitoringState(

                'error',

                'Refresh failed. Displayed figures may be out of date.'

            );
        }

    } finally {

        if (pending === controller) {

            pending = null;

            refreshButton.disabled = false;

            refreshButton.classList.remove(
                'is-refreshing'
            );

        }
    }
}

// ==========================================
// FILTER CONTROLS
// ==========================================

filters.addEventListener('submit', event => {

    event.preventDefault();

    filterError.textContent = '';

    const formData = new FormData(filters);

    const from = formData.get('from');
    const to = formData.get('to');

    if (from && to && from > to) {

        filterError.textContent =
            'The end date must not be earlier than the start date.';

        return;
    }

    refresh(
        new URLSearchParams(formData)
    );
});

filters.addEventListener('reset', () => {

    filterError.textContent = '';

    refresh(new URLSearchParams());
});

// ==========================================
// MANUAL REFRESH
// ==========================================

refreshButton.addEventListener('click', () => {

    if (!pending) {

        refresh(applied);

    }
});

// ==========================================
// AUTOMATIC REFRESH
// ==========================================

const refreshSeconds =
    Number(dashboard.dataset.refresh);

refresh();

if (
    Number.isFinite(refreshSeconds) &&
    refreshSeconds > 0
) {

    setInterval(() => {

        // Do not interrupt active filter requests.

        if (!document.hidden && !pending) {

            refresh(applied);

        }

    }, refreshSeconds * 1000);
}

// Refresh after returning to the dashboard tab.

document.addEventListener('visibilitychange', () => {

    if (!document.hidden && !pending) {

        refresh(applied);

    }
});