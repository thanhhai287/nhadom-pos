const vndFormatter = new Intl.NumberFormat('vi-VN', {
    maximumFractionDigits: 0,
});

export function formatVndChartValue(value) {
    const numeric = Number.isFinite(Number(value)) ? Math.round(Number(value)) : 0;
    return `${vndFormatter.format(numeric)} ₫`;
}

export function buildDashboardChartDatasets(payload) {
    const datasets = [
        {
            type: 'bar',
            label: 'Doanh thu thuần',
            data: Array.isArray(payload?.net_revenue) ? payload.net_revenue : [],
            backgroundColor: 'rgba(37, 99, 235, 0.78)',
            borderColor: '#2563EB',
            borderWidth: 1,
            borderRadius: 3,
        },
        {
            type: 'line',
            label: 'Thực thu sổ quỹ',
            data: Array.isArray(payload?.cash_in) ? payload.cash_in : [],
            borderColor: '#059669',
            backgroundColor: 'rgba(5, 150, 105, 0.15)',
            borderWidth: 2,
            tension: 0.25,
            pointRadius: 3,
        },
        {
            type: 'line',
            label: 'Thực chi sổ quỹ',
            data: Array.isArray(payload?.cash_out) ? payload.cash_out : [],
            borderColor: '#DC2626',
            backgroundColor: 'rgba(220, 38, 38, 0.12)',
            borderWidth: 2,
            tension: 0.25,
            pointRadius: 3,
        },
    ];

    if (Array.isArray(payload?.gross_profit)) {
        datasets.splice(1, 0, {
            type: 'line',
            label: 'Lãi gộp',
            data: payload.gross_profit,
            borderColor: '#D97706',
            backgroundColor: 'rgba(217, 119, 6, 0.15)',
            borderWidth: 2,
            borderDash: [4, 3],
            tension: 0.25,
            pointRadius: 3,
        });
    }

    return datasets;
}

export function buildDashboardChartConfig(payload) {
    return {
        type: 'bar',
        data: {
            labels: Array.isArray(payload?.labels) ? payload.labels : [],
            datasets: buildDashboardChartDatasets(payload),
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            interaction: {
                mode: 'index',
                intersect: false,
            },
            scales: {
                x: {
                    grid: {
                        display: false,
                    },
                },
                y: {
                    beginAtZero: true,
                    ticks: {
                        callback(value) {
                            return formatVndChartValue(value);
                        },
                    },
                },
            },
            plugins: {
                legend: {
                    position: 'top',
                },
                tooltip: {
                    callbacks: {
                        label(context) {
                            const label = context.dataset?.label || '';
                            const value = context.parsed?.y ?? context.raw ?? 0;
                            return `${label}: ${formatVndChartValue(value)}`;
                        },
                    },
                },
            },
        },
    };
}

export function initDashboardChart() {
    if (typeof document === 'undefined') {
        return null;
    }

    const canvas = document.getElementById('dashboardRevenueCashflowChart');
    if (!canvas || typeof window === 'undefined' || typeof window.Chart === 'undefined') {
        return null;
    }

    let initialPayload = { labels: [], net_revenue: [], cash_in: [], cash_out: [] };
    const initialScript = document.getElementById('dashboard-initial-chart-data');
    if (initialScript && initialScript.textContent) {
        try {
            initialPayload = JSON.parse(initialScript.textContent);
        } catch (_err) {
            // Keep fallback empty payload
        }
    }

    const chart = new window.Chart(canvas, buildDashboardChartConfig(initialPayload));
    const endpoint = canvas.getAttribute('data-chart-endpoint') || '/dashboard/chart-data';
    const buttons = Array.from(document.querySelectorAll('.js-dashboard-chart-range'));

    const setActiveButton = (selectedDays) => {
        buttons.forEach((btn) => {
            const btnDays = Number(btn.getAttribute('data-chart-days'));
            const isActive = btnDays === selectedDays;
            btn.classList.toggle('active', isActive);
            btn.classList.toggle('btn-primary', isActive);
            btn.classList.toggle('btn-outline-primary', !isActive);
        });
    };

    // Only the latest requested range may update the chart: a slow 30-day response arriving
    // after a later 7-day click must not overwrite it (out-of-order responses).
    let latestRequestId = 0;
    const applyPayload = (requestId, payload) => {
        if (requestId !== latestRequestId || !payload) {
            return;
        }
        chart.data.labels = Array.isArray(payload.labels) ? payload.labels : [];
        chart.data.datasets = buildDashboardChartDatasets(payload);
        chart.update();
    };

    const loadRange = (days) => {
        const normalizedDays = Number(days) === 30 ? 30 : 7;
        setActiveButton(normalizedDays);
        latestRequestId += 1;
        const requestId = latestRequestId;

        const url = `${endpoint}?days=${normalizedDays}`;
        if (typeof window.fetch === 'function') {
            window.fetch(url, {
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                credentials: 'same-origin',
            })
                .then((res) => (res.ok ? res.json() : Promise.reject(new Error('Chart load failed'))))
                .then((payload) => applyPayload(requestId, payload))
                .catch(() => {});
        } else if (typeof window.$ !== 'undefined' && typeof window.$.getJSON === 'function') {
            window.$.getJSON(url, (payload) => applyPayload(requestId, payload));
        }
    };

    buttons.forEach((btn) => {
        btn.addEventListener('click', () => {
            loadRange(Number(btn.getAttribute('data-chart-days')));
        });
    });

    return chart;
}

if (typeof document !== 'undefined') {
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initDashboardChart);
    } else {
        initDashboardChart();
    }
}
