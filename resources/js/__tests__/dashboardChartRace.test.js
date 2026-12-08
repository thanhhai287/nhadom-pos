import { describe, expect, it, vi } from 'vitest';
import { initDashboardChart } from '../chart-config';

describe('Review fixes — dashboard chart out-of-order responses (M12)', () => {
    it('keeps the data of the latest requested range when an older response arrives last', async () => {
        document.body.innerHTML = `
            <button type="button" class="js-dashboard-chart-range" data-chart-days="7">7</button>
            <button type="button" class="js-dashboard-chart-range" data-chart-days="30">30</button>
            <canvas id="dashboardRevenueCashflowChart" data-chart-endpoint="/dashboard/chart-data"></canvas>`;

        const update = vi.fn();
        window.Chart = vi.fn().mockImplementation((_ctx, cfg) => ({ data: cfg.data, options: cfg.options, update }));

        const pending = {};
        window.fetch = vi.fn((url) => new Promise((resolve) => {
            pending[url] = (labels) => resolve({ ok: true, json: async () => ({ labels, net_revenue: [], cash_in: [], cash_out: [] }) });
        }));

        const chart = initDashboardChart();
        document.querySelector('[data-chart-days="30"]').click();
        document.querySelector('[data-chart-days="7"]').click();

        pending['/dashboard/chart-data?days=7'](['7-days']);
        await vi.waitFor(() => expect(chart.data.labels).toEqual(['7-days']));

        pending['/dashboard/chart-data?days=30'](['30-days']);
        await new Promise((resolve) => setTimeout(resolve, 10));
        expect(chart.data.labels).toEqual(['7-days']);
        expect(update).toHaveBeenCalledTimes(1);
    });
});
