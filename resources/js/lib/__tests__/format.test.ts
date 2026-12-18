import { describe, expect, it } from 'vite-plus/test';
import { formatAiRate } from '@/lib/format';

describe('AI model rates', () => {
    it('removes insignificant zeroes without rounding meaningful precision', () => {
        expect(formatAiRate('0.07500000')).toBe('0.075');
        expect(formatAiRate('1.00000000')).toBe('1');
        expect(formatAiRate('0.00000001')).toBe('0.00000001');
    });

    it('shows no value for an unavailable rate', () => {
        expect(formatAiRate(null)).toBe('');
    });
});
