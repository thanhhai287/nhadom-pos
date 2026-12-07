import { describe, expect, it, vi } from 'vitest';
import {
    buildDashboardChartConfig,
    buildDashboardChartDatasets,
    formatVndChartValue,
    initDashboardChart,
} from '../chart-config';

describe('Dashboard chart VND formatting and 7/30-day switching (T27)', () => {
    it('formats chart axis and tooltip numbers as Vietnamese Dong', () => {
        expect(formatVndChartValue(1234000)).toBe('1.234.000 ₫');
        expect(formatVndChartValue(0)).toBe('0 ₫');

        const config = buildDashboardChartConfig({
            labels: ['01/12', '02/12'],
            net_revenue: [1500000, 2300000],
            gross_profit: [600000, 950000],
            cash_in: [1500000, 2000000],
            cash_out: [200000, 350000],
        });

        expect(config.options.scales.y.ticks.callback(1500000)).toBe('1.500.000 ₫');
        const tooltipText = config.options.plugins.tooltip.callbacks.label({
            dataset: { label: 'Doanh thu thuần' },
            parsed: { y: 2300000 },
        });
        expect(tooltipText).toBe('Doanh thu thuần: 2.300.000 ₫');
    });

    it('omits gross profit dataset when payload does not include gross_profit (Cashier role)', () => {
        const cashierDatasets = buildDashboardChartDatasets({
            labels: ['01/12'],
            net_revenue: [500000],
            cash_in: [500000],
            cash_out: [0],
        });
        expect(cashierDatasets.map((d) => d.label)).toEqual([
            'Doanh thu thuần',
            'Thực thu sổ quỹ',
            'Thực chi sổ quỹ',
        ]);

        const managerDatasets = buildDashboardChartDatasets({
            labels: ['01/12'],
            net_revenue: [500000],
            gross_profit: [200000],
            cash_in: [500000],
            cash_out: [0],
        });
        expect(managerDatasets.map((d) => d.label)).toContain('Lãi gộp');
    });

    it('switches between 7-day and 30-day ranges via endpoint fetch', async () => {
        document.body.innerHTML = `
            <button type="button" class="btn btn-primary js-dashboard-chart-range active" data-chart-days="7">7 ngày</button>
            <button type="button" class="btn btn-outline-primary js-dashboard-chart-range" data-chart-days="30">30 ngày</button>
            <canvas id="dashboardRevenueCashflowChart" data-chart-endpoint="/dashboard/chart-data"></canvas>
            <script type="application/json" id="dashboard-initial-chart-data">
                {"days":7,"labels":["09/12"],"net_revenue":[100000],"cash_in":[100000],"cash_out":[0]}
            </script>
        `;

        const updateSpy = vi.fn();
        window.Chart = vi.fn().mockImplementation((_ctx, cfg) => ({
            data: cfg.data,
            options: cfg.options,
            update: updateSpy,
        }));

        const fetchSpy = vi.fn().mockResolvedValue({
            ok: true,
            json: async () => ({
                days: 30,
                labels: Array.from({ length: 30 }, (_, idx) => `${idx + 1}/11`),
                net_revenue: Array(30).fill(250000),
                cash_in: Array(30).fill(250000),
                cash_out: Array(30).fill(50000),
            }),
        });
        window.fetch = fetchSpy;

        const chart = initDashboardChart();
        expect(chart).not.toBeNull();

        const btn30 = document.querySelector('[data-chart-days="30"]');
        btn30.click();

        await vi.waitFor(() => {
            expect(fetchSpy).toHaveBeenCalledWith(
                '/dashboard/chart-data?days=30',
                expect.objectContaining({ credentials: 'same-origin' })
            );
            expect(updateSpy).toHaveBeenCalledTimes(1);
            expect(chart.data.labels).toHaveLength(30);
        });
    });
});
