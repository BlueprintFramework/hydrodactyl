import { ui } from '@lang/en-US/ui.json';
import type { Translations } from '@/i18n/types';

/**
 * The canonical English dictionary, always bundled. Only the `ui` subtree of
 * `resources/lang/en-US/ui.json` is imported (named JSON imports are tree-shaken),
 * so the backend groups that share the file never reach the client bundle.
 */
export const defaultDictionary: Translations = { ui };
