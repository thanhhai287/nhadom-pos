import { describe, expect, it } from 'vitest';
import { formatStockQuantity } from '../stockFormat';

describe('formatStockQuantity (port of StockUnitFormatter::format)', () => {
    it('formats a single base unit like the server', () => {
        expect(formatStockQuantity(48, [], 'Cái')).toBe('48 cái');
        expect(formatStockQuantity(0, [], 'Cái')).toBe('0 cái');
    });

    it('falls back to "cái" when base unit is empty', () => {
        expect(formatStockQuantity(3, [], '')).toBe('3 cái');
        expect(formatStockQuantity(3, [], null)).toBe('3 cái');
    });

    it('splits into mixed units by descending ratio', () => {
        const units = [
            { unit_name: 'Lon', ratio: 1 },
            { unit_name: 'Thùng', ratio: 24 },
            { unit_name: 'Lốc', ratio: 6 },
        ];
        expect(formatStockQuantity(71, units, 'Lon')).toBe('2 thùng 3 lốc 5 lon');
        expect(formatStockQuantity(24, units, 'Lon')).toBe('1 thùng');
    });

    it('keeps the first unit name for duplicate ratios and skips invalid units', () => {
        const units = [
            { unit_name: 'Hộp', ratio: 10 },
            { unit_name: 'Hộp lớn', ratio: 10 },
            { unit_name: '', ratio: 5 },
            { unit_name: 'Lẻ', ratio: 0 },
        ];
        expect(formatStockQuantity(23, units, 'Gói')).toBe('2 hộp 3 gói');
    });

    it('prefixes negatives and uses dot thousands separators', () => {
        expect(formatStockQuantity(-5, [], 'Cái')).toBe('-5 cái');
        expect(formatStockQuantity(1234567, [], 'Cái')).toBe('1.234.567 cái');
    });
});
