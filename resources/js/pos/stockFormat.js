/**
 * Client-side port of Modules\Product\Support\StockUnitFormatter::format().
 * Formats a base-unit stock quantity into a mixed Vietnamese unit string,
 * e.g. 71 with units [Thùng: 24, Lốc: 6, Lon: 1] -> "2 thùng 3 lốc 5 lon".
 * Must stay in sync with the PHP formatter so the POS card matches server output.
 */
function formatThousands(value) {
    return String(value).replace(/\B(?=(\d{3})+(?!\d))/g, '.');
}

export function formatStockQuantity(baseQuantity, units = [], fallbackBaseUnit = 'Cái') {
    const quantity = Math.trunc(Number(baseQuantity) || 0);
    let fallback = String(fallbackBaseUnit ?? '').trim();
    if (fallback === '') {
        fallback = 'Cái';
    }

    const byRatio = new Map();
    for (const unit of Array.isArray(units) ? units : []) {
        if (!unit || typeof unit !== 'object') {
            continue;
        }
        const ratio = Number.parseInt(unit.ratio, 10) || 0;
        const name = String(unit.unit_name ?? '').trim();
        if (ratio < 1 || name === '') {
            continue;
        }
        if (!byRatio.has(ratio)) {
            byRatio.set(ratio, name.toLocaleLowerCase('vi'));
        }
    }
    if (!byRatio.has(1)) {
        byRatio.set(1, fallback.toLocaleLowerCase('vi'));
    }

    const baseName = byRatio.get(1);
    if (quantity === 0) {
        return `0 ${baseName}`;
    }

    const ratios = [...byRatio.keys()].sort((a, b) => b - a);
    let remaining = Math.abs(quantity);
    const parts = [];
    for (const ratio of ratios) {
        if (remaining <= 0) {
            break;
        }
        const count = Math.floor(remaining / ratio);
        if (count > 0) {
            parts.push(`${formatThousands(count)} ${byRatio.get(ratio)}`);
            remaining %= ratio;
        }
    }
    if (parts.length === 0) {
        parts.push(`0 ${baseName}`);
    }

    const joined = parts.join(' ');
    return quantity < 0 ? `-${joined}` : joined;
}
