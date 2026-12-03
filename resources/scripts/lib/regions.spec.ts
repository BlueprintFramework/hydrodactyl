import { COUNTRY_CODES, flagEmoji, regionLabel } from '@/lib/regions';

describe('regions', () => {
    it('converts a country code into a flag emoji', () => {
        expect(flagEmoji('de')).toBe('🇩🇪');
        expect(flagEmoji('US')).toBe('🇺🇸');
    });

    it('returns an empty string for invalid codes', () => {
        expect(flagEmoji(null)).toBe('');
        expect(flagEmoji('USA')).toBe('');
        expect(flagEmoji('1A')).toBe('');
    });

    it('labels a region with its flag and name', () => {
        expect(regionLabel({ flag: 'DE', name: 'Frankfurt' })).toBe('🇩🇪 Frankfurt');
        expect(regionLabel({ flag: null, name: 'Frankfurt' })).toBe('Frankfurt');
        expect(regionLabel({ flag: 'DE', name: null })).toBe('🇩🇪 Germany');
        expect(regionLabel(null)).toBe('');
    });

    it('only lists unique two-letter codes', () => {
        expect(new Set(COUNTRY_CODES).size).toBe(COUNTRY_CODES.length);
        expect(COUNTRY_CODES.every((code) => /^[A-Z]{2}$/.test(code))).toBe(true);
    });
});
