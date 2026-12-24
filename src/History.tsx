import { Alert, Button, Input, PanelLink } from '@pterodactyl/sdk';
import { ChevronLeft, ChevronRight } from 'lucide-react';
import { useDay, usePlace, useReturn, type Visit } from './api';
import { Nothing, Problem, Waiting } from './Page';
import { clock, dayName, length, secondsOf } from './when';
import { useWords } from './words';

/** Only there once the lines are. */
function Return() {
    useReturn();
    return null;
}

/** One day: a line for everybody who was there, with the time from midnight to midnight. */
export default function History() {
    const { t, locale } = useWords();
    const [place, go, to] = usePlace();
    const { data, error, isPending, isPlaceholderData, refetch } = useDay(place.day);
    if (isPending) return <Waiting />;
    if (!data) return <Problem error={error} again={() => void refetch()} />;
    if (!data.day) return <Nothing title={t('no_logs')} text={t('no_logs_text')} />;

    const { day, days } = data;
    const open = (next?: string) => next && go({ tab: 'history', day: next }, true);
    const later = days.filter((one) => one > day).at(-1);
    const earlier = days.find((one) => one < day);
    const people = new Map<string, Visit[]>();
    data.visits.forEach((visit) => people.set(visit.name, [...(people.get(visit.name) ?? []), visit]));
    const at = (text: string) => ((secondsOf(text) - secondsOf(`${day}T00:00:00`)) / 86_400) * 100;

    return (
        <div className='plrs-history' aria-busy={isPlaceholderData}>
            <Return />
            <div className='plrs-days'>
                <Button isSecondary className='plrs-step' disabled={!earlier} aria-label={t('day_before')} onClick={() => open(earlier)}>
                    <ChevronLeft className='plrs-turn' aria-hidden />
                </Button>
                <Input className='plrs-date' type='date' aria-label={t('day')} value={day} min={days.at(-1)} max={days[0]} onChange={(event) => open(event.currentTarget.value)} />
                <Button isSecondary className='plrs-step' disabled={!later} aria-label={t('day_after')} onClick={() => open(later)}>
                    <ChevronRight className='plrs-turn' aria-hidden />
                </Button>
                <div className='plrs-day-text'>
                    <h2 className='plrs-day'>{dayName(day, locale)}</h2>
                    <p className='plrs-quiet'>{people.size ? t('day_text', { people: people.size, most: data.most }) : t('log_time')}</p>
                </div>
            </div>
            {!data.whole && <Alert type='info' className='plrs-cut'>{t('log_cut')}</Alert>}
            {people.size === 0 ? (
                <Nothing title={t('day_empty')} text={t('day_empty_text')} />
            ) : (
                <>
                    <ul className='plrs-lines'>
                        {[...people].map(([name, visits]) => (
                            <li key={name} className='plrs-line'>
                                <div className='plrs-line-top'>
                                    <PanelLink className='plrs-line-name' data-who={name} destination={to({ tab: 'history', day: place.day, who: name })}>
                                        <bdi>{name}</bdi>
                                    </PanelLink>
                                    <span className='plrs-quiet plrs-number'>{length(visits.reduce((sum, one) => sum + secondsOf(one.to) - secondsOf(one.from), 0), locale)}</span>
                                </div>
                                <div className='plrs-bar' aria-hidden>
                                    {visits.map((one, n) => (
                                        <span key={n} style={{ insetInlineStart: `${at(one.from)}%`, width: `${Math.max(0.4, at(one.to) - at(one.from))}%` }} />
                                    ))}
                                </div>
                                <p className='plrs-times plrs-quiet plrs-number'>
                                    {visits.slice(0, 12).map((one) => (one.end === 'open' && !one.after ? t('since', { from: clock(one.from, locale) }) : t('from_to', { from: clock(one.from, locale), to: clock(one.to, locale) }))).join(', ')}
                                    {visits.length > 12 && ` ${t('and_more', { count: visits.length - 12 })}`}
                                </p>
                            </li>
                        ))}
                    </ul>
                    <div className='plrs-hours plrs-quiet plrs-number' aria-hidden>
                        {[0, 6, 12, 18, 24].map((hour) => (
                            <span key={hour}>{hour}</span>
                        ))}
                    </div>
                    <p className='plrs-quiet'>{t('log_time')}</p>
                </>
            )}
        </div>
    );
}
