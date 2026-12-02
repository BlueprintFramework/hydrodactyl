export interface Region {
    /** ISO 3166-1 alpha-2 country code, upper-case. */
    flag: string | null;
    /** State, city or town the region is located in. */
    name: string | null;
}

/** Every assigned ISO 3166-1 alpha-2 country code. */
export const COUNTRY_CODES: readonly string[] = (
    'AD AE AF AG AI AL AM AO AQ AR AS AT AU AW AX AZ BA BB BD BE BF BG BH BI BJ BL BM BN BO BQ BR BS BT BV BW BY ' +
    'BZ CA CC CD CF CG CH CI CK CL CM CN CO CR CU CV CW CX CY CZ DE DJ DK DM DO DZ EC EE EG EH ER ES ET FI FJ FK ' +
    'FM FO FR GA GB GD GE GF GG GH GI GL GM GN GP GQ GR GS GT GU GW GY HK HM HN HR HT HU ID IE IL IM IN IO IQ IR ' +
    'IS IT JE JM JO JP KE KG KH KI KM KN KP KR KW KY KZ LA LB LC LI LK LR LS LT LU LV LY MA MC MD ME MF MG MH MK ' +
    'ML MM MN MO MP MQ MR MS MT MU MV MW MX MY MZ NA NC NE NF NG NI NL NO NP NR NU NZ OM PA PE PF PG PH PK PL PM ' +
    'PN PR PS PT PW PY QA RE RO RS RU RW SA SB SC SD SE SG SH SI SJ SK SL SM SN SO SR SS ST SV SX SY SZ TC TD TF ' +
    'TG TH TJ TK TL TM TN TO TR TT TV TW TZ UA UG UM US UY UZ VA VC VE VG VI VN VU WF WS YE YT ZA ZM ZW'
).split(' ');

/**
 * Convert an ISO 3166-1 alpha-2 code into its flag emoji by mapping each
 * letter to the matching Unicode regional indicator symbol.
 */
export const flagEmoji = (code: string | null | undefined): string => {
    if (!code || !/^[a-z]{2}$/i.test(code)) return '';

    return String.fromCodePoint(...[...code.toUpperCase()].map((char) => 0x1f1e6 + char.charCodeAt(0) - 65));
};

/** Localised country name for a code, falling back to the code itself. */
export const countryName = (code: string, locale = 'en'): string => {
    try {
        return new Intl.DisplayNames([locale, 'en'], { type: 'region' }).of(code.toUpperCase()) ?? code;
    } catch {
        return code;
    }
};

/** Human-readable label for a region, e.g. "🇩🇪 Frankfurt". Empty when unset. */
export const regionLabel = (region: Region | null | undefined, locale = 'en'): string => {
    if (!region) return '';

    const flag = flagEmoji(region.flag);
    const place = region.name || (region.flag ? countryName(region.flag, locale) : '');

    return [flag, place].filter(Boolean).join(' ');
};
