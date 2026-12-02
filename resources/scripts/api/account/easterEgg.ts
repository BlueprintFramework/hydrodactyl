import http from '@/api/http';

export interface EasterEggStatus {
    available: boolean;
    found: boolean;
    year: number;
}

export interface EasterEggClaim {
    message: string;
    year: number;
}

export const getEasterEggStatus = (): Promise<EasterEggStatus> =>
    http.get('/api/client/account/easter-egg').then(({ data }) => data);

export const claimEasterEgg = (): Promise<EasterEggClaim> =>
    http.post('/api/client/account/easter-egg').then(({ data }) => data);
