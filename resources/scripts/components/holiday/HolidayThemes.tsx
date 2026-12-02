import { useStoreState } from 'easy-peasy';
import { useEffect, useMemo, useState } from 'react';
import { useLocation } from 'react-router-dom';
import { toast } from 'sonner';
import { claimEasterEgg, getEasterEggStatus } from '@/api/account/easterEgg';
import { useTranslation } from '@/i18n/I18nProvider';
import type { HolidayTheme } from '@/state/settings';
import './holiday.css';

/**
 * A small deterministic pseudo random generator so the decorations keep the
 * same layout between renders instead of jumping around.
 */
const seeded = (seed: number) => {
    let value = seed;

    return () => {
        value = (value * 16807) % 2147483647;

        return (value - 1) / 2147483646;
    };
};

const hash = (input: string): number => {
    let h = 7;

    for (let i = 0; i < input.length; i++) {
        h = (h * 31 + input.charCodeAt(i)) % 2147483647;
    }

    return h;
};

const Snow = () => {
    const flakes = useMemo(() => {
        const random = seeded(2025);

        return Array.from({ length: 44 }, (_, i) => ({
            id: i,
            glyph: i % 4 === 0 ? '\u2745' : '\u2022',
            x: `${(random() * 100).toFixed(1)}%`,
            size: `${(8 + random() * 14).toFixed(0)}px`,
            alpha: (0.45 + random() * 0.5).toFixed(2),
            fall: `${(9 + random() * 12).toFixed(1)}s`,
            sway: `${(2.5 + random() * 3).toFixed(1)}s`,
            delay: `-${(random() * 20).toFixed(1)}s`,
        }));
    }, []);

    return (
        <>
            {flakes.map((flake) => (
                <span
                    key={flake.id}
                    className='hd-snowflake'
                    style={
                        {
                            '--x': flake.x,
                            '--size': flake.size,
                            '--alpha': flake.alpha,
                            '--fall': flake.fall,
                            '--sway': flake.sway,
                            '--delay': flake.delay,
                        } as React.CSSProperties
                    }
                >
                    {flake.glyph}
                </span>
            ))}
        </>
    );
};

const Spooky = () => {
    const { bats, ghosts, pumpkins } = useMemo(() => {
        const random = seeded(1031);

        return {
            bats: Array.from({ length: 5 }, (_, i) => ({
                id: i,
                y: `${(6 + random() * 40).toFixed(0)}%`,
                size: `${(18 + random() * 14).toFixed(0)}px`,
                fly: `${(14 + random() * 12).toFixed(1)}s`,
                delay: `-${(random() * 24).toFixed(1)}s`,
            })),
            ghosts: Array.from({ length: 4 }, (_, i) => ({
                id: i,
                x: `${(8 + random() * 84).toFixed(0)}%`,
                size: `${(26 + random() * 16).toFixed(0)}px`,
                float: `${(22 + random() * 14).toFixed(1)}s`,
                delay: `-${(random() * 30).toFixed(1)}s`,
            })),
            pumpkins: [
                { id: 0, side: 'left' as const, size: '34px', delay: '0s' },
                { id: 1, side: 'right' as const, size: '40px', delay: '-1.2s' },
            ],
        };
    }, []);

    return (
        <>
            {bats.map((bat) => (
                <span
                    key={`bat-${bat.id}`}
                    className='hd-bat'
                    style={
                        {
                            '--y': bat.y,
                            '--size': bat.size,
                            '--fly': bat.fly,
                            '--delay': bat.delay,
                        } as React.CSSProperties
                    }
                >
                    {'\u{1F987}'}
                </span>
            ))}
            {ghosts.map((ghost) => (
                <span
                    key={`ghost-${ghost.id}`}
                    className='hd-ghost'
                    style={
                        {
                            '--x': ghost.x,
                            '--size': ghost.size,
                            '--float': ghost.float,
                            '--delay': ghost.delay,
                        } as React.CSSProperties
                    }
                >
                    {'\u{1F47B}'}
                </span>
            ))}
            {pumpkins.map((pumpkin) => (
                <span
                    key={`pumpkin-${pumpkin.id}`}
                    className='hd-pumpkin'
                    style={
                        {
                            [pumpkin.side]: '8px',
                            '--size': pumpkin.size,
                            '--delay': pumpkin.delay,
                        } as React.CSSProperties
                    }
                >
                    {'\u{1F383}'}
                </span>
            ))}
        </>
    );
};

const EGG_COLORS = [
    'linear-gradient(160deg, #ffb3d9 0 40%, #fff3a8 40% 60%, #ffb3d9 60%)',
    'linear-gradient(160deg, #a8e6cf 0 35%, #ffffff 35% 50%, #a8e6cf 50%)',
    'linear-gradient(160deg, #b5c9ff 0 45%, #ffd6a5 45% 60%, #b5c9ff 60%)',
    'linear-gradient(160deg, #fdffb6 0 30%, #ffadad 30% 45%, #fdffb6 45%)',
];

// Where an egg can hide: edges and corners that sit out of the way.
const EGG_SPOTS: React.CSSProperties[] = [
    { left: '4px', top: '22%' },
    { right: '5px', top: '38%' },
    { left: '30%', bottom: '4px' },
    { right: '18%', bottom: '5px' },
    { left: '58%', top: '3px' },
    { right: '6px', bottom: '28%' },
    { left: '3px', bottom: '14%' },
    { left: '76%', top: '4px' },
];

const EasterEgg = () => {
    const { t } = useTranslation();
    const { pathname } = useLocation();
    const signedIn = useStoreState((state) => !!state.user.data);
    const [available, setAvailable] = useState(false);

    useEffect(() => {
        if (!signedIn) {
            return;
        }

        let cancelled = false;

        getEasterEggStatus()
            .then((status) => {
                if (!cancelled) {
                    setAvailable(status.available);
                }
            })
            .catch(() => undefined);

        return () => {
            cancelled = true;
        };
    }, [signedIn]);

    // Only some pages hide an egg, and always in the same place for that page.
    const spot = useMemo(() => {
        const h = hash(`${pathname}:${new Date().getFullYear()}`);

        if (h % 3 === 0) {
            return null;
        }

        return {
            position: EGG_SPOTS[h % EGG_SPOTS.length],
            color: EGG_COLORS[h % EGG_COLORS.length],
        };
    }, [pathname]);

    if (!available || !spot) {
        return null;
    }

    const open = () => {
        claimEasterEgg()
            .then(({ message }) => {
                setAvailable(false);
                toast(t('holiday.egg_found_title'), { description: message, duration: 15000 });
            })
            .catch((error) => {
                if (error?.response?.status === 409) {
                    setAvailable(false);
                    toast.info(t('holiday.egg_already_found'));
                }
            });
    };

    return (
        <button
            type='button'
            className='hd-egg'
            aria-label={t('holiday.egg_label')}
            onClick={open}
            style={{ ...spot.position, '--egg-bg': spot.color } as React.CSSProperties}
        />
    );
};

const decorations: Record<HolidayTheme, React.ReactNode> = {
    halloween: <Spooky />,
    christmas: <Snow />,
    easter: null,
};

const HolidayThemes = ({ eggs = true }: { eggs?: boolean }) => {
    const theme = useStoreState((state) => state.settings.data?.holidayTheme);

    if (!theme) {
        return null;
    }

    return (
        <>
            <div className={`hd-holiday hd-holiday--${theme}`} aria-hidden='true' data-holiday-theme={theme}>
                <div className='hd-holiday__tint' />
                {decorations[theme]}
            </div>
            {theme === 'easter' && eggs ? <EasterEgg /> : null}
        </>
    );
};

export default HolidayThemes;
