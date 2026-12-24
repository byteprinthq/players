import { cn } from '@pterodactyl/sdk';

/** The face of an account at Mojang, or a drawn one for everybody else. Decoration: the name always stands next to it. */
export function Face({ who, picture, large }: { who: string; picture?: string | null; large?: boolean }) {
    const mood = [...who].reduce((sum, sign) => (sum * 31 + sign.charCodeAt(0)) >>> 0, 7);
    return (
        <span className={cn('plrs-face', large && 'plrs-face-large')} data-drawn={picture ? undefined : mood % 4} aria-hidden>
            {picture ? (
                <img src={picture} alt='' width={8} height={8} />
            ) : (
                <svg viewBox='0 0 24 24' fill='none' stroke='currentColor' strokeWidth='2' strokeLinecap='round'>
                    <path d={mood % 3 === 0 ? 'M8 9.5v2M16 9.5v2' : mood % 3 === 1 ? 'M7 10.5q1-1.6 2.4 0M14.6 10.5q1.4-1.6 2.4 0' : 'M7.4 10.4h1.8M14.8 10.4h1.8'} />
                    <path d={mood % 2 ? 'M8.5 15q3.5 3 7 0' : 'M9.5 15.8h5'} />
                </svg>
            )}
        </span>
    );
}
