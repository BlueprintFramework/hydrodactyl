import { type Action, action } from 'easy-peasy';

export type HolidayTheme = 'halloween' | 'christmas' | 'easter';

export interface SiteSettings {
    name: string;
    locale: string;
    timezone: string;
    logo?: string | null;
    locales?: {
        code: string;
        name: string;
    }[];
    holidayTheme?: HolidayTheme | null;
    customNavItems?: {
        label: string;
        url: string;
        icon: string;
    }[];
}

export interface SettingsStore {
    data?: SiteSettings;
    setSettings: Action<SettingsStore, SiteSettings>;
}

const settings: SettingsStore = {
    data: undefined,
    setSettings: action((state, payload) => {
        state.data = payload;
    }),
};

export default settings;
