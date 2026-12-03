import type { TranslationParams } from '@/i18n/types';

/**
 * One pass over the template matching, in order: an ICU quoted literal
 * (`'{'` ... `'}'`), an escaped apostrophe (`''`) or a `{name}` placeholder.
 */
const TOKEN = /'([{}#|](?:[^']|'')*)'|''|\{\s*([\w.]+)\s*\}/g;

/**
 * Replace `{name}` placeholders with the matching parameter. Dictionaries are
 * exported in ICU message format, so apostrophe escapes are unescaped too.
 * Unknown placeholders are left untouched so a translation never renders an
 * empty hole.
 */
export function interpolate(template: string, params?: TranslationParams): string {
    if (!template.includes("'") && !params) {
        return template;
    }

    return template.replace(TOKEN, (match, quoted: string | undefined, key: string | undefined) => {
        if (quoted !== undefined) {
            return quoted.replace(/''/g, "'");
        }

        if (key === undefined) {
            return "'";
        }

        const value = params?.[key];

        return value === undefined || value === null ? match : String(value);
    });
}
