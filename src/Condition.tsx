import { Button, Card, CopyOnClick, Switch } from '@pterodactyl/sdk';
import { useId, type ReactNode } from 'react';
import type { Action, Body, Card as About, Spot } from './api';
import { useDo, Where, type Question } from './Ask';
import { exactly } from './when';
import { useWords } from './words';

export type AskFor = (action: Exclude<Question['action'], 'add'>, start?: 'place' | 'to' | 'spawn' | 'died') => void;
interface Props {
    about: About;
    body: Body;
    /** Why nothing can be changed now, in a sentence; null when it can. */
    why: string | null;
    ask: AskFor;
    /** False while the server is on and only the saved file could be read: then a switch would show what was, not what is. */
    sure?: boolean;
    /** The server is being asked: a switch waits for the answer, so that nobody turns what is no longer so. */
    asking?: boolean;
}

const heart = 'M10 17.5S2 12.7 2 7.2A4.2 4.2 0 0 1 6.2 3C7.9 3 9.2 3.9 10 5.2 10.8 3.9 12.1 3 13.8 3A4.2 4.2 0 0 1 18 7.2c0 5.5-8 10.3-8 10.3z';
const leg = 'M17.3 3.6c2.4 3 1.6 7.4-1.6 9.8-2.5 1.9-5.4 2.2-7.2.9L5.8 11.6c-1.3-1.8-1-4.7.8-7.1C9 1.3 14.6.3 17.3 3.6z';
const bone = 'M8.6 13.4 6.6 11.4 4.3 13.7a2 2 0 0 0-2.6 2.9 2 2 0 0 0 1.7.1 2 2 0 0 0 .1 1.7 2 2 0 0 0 2.9-2.6z';

/** Ten signs, each for two points, as the game shows them. Only to look at: the number stands beside them. */
function Row({ sign, value, most }: { sign: 'heart' | 'leg'; value: number; most: number }) {
    const id = useId();
    const many = Math.min(20, Math.max(1, Math.ceil(most / 2)));
    const points = Math.ceil(value * (most > 40 ? 40 / most : 1));
    return (
        <span className='plrs-row-of' data-sign={sign} dir='ltr' aria-hidden>
            {Array.from({ length: many }, (_, n) => {
                const full = points - n * 2;
                return (
                    <svg key={n} viewBox='0 0 20 20'>
                        <clipPath id={`${id}-${n}`}><rect width='10' height='20' /></clipPath>
                        <path d={sign === 'heart' ? heart : leg} className='plrs-sign-empty' />
                        {sign === 'leg' && <path d={bone} className={full > 0 ? 'plrs-sign-bone' : 'plrs-sign-empty'} />}
                        {full > 0 && <path d={sign === 'heart' ? heart : leg} className='plrs-sign-full' clipPath={full === 1 ? `url(#${id}-${n})` : undefined} />}
                    </svg>
                );
            })}
        </span>
    );
}

/** Health, food and experience, with what can be done about each beside it. */
export default function Condition({ about, body, why, ask }: Props) {
    const { t, locale } = useWords();
    const { doing, busy } = useDo();
    const name = about.person.name ?? '';
    const has = (action: Action) => about.can.actions.includes(action);
    const off = why !== null || busy;
    const now = (action: Action) => void doing({ action, name });
    const number = (value: number, most: number) => <span className='plrs-number'>{t('of', { value: value.toLocaleString(locale), most: most.toLocaleString(locale) })}</span>;

    return (
        <Card className='plrs-part plrs-part-state'>
            <h2 className='plrs-part-title'>{t('state')}</h2>
            <div className='plrs-gauges'>
                {body.health !== null && (
                    <Gauge label={t('health')} value={number(body.health, body.health_most)} sign={<Row sign='heart' value={body.health} most={body.health_most} />}>
                        {has('heal') && <Button isSecondary disabled={off} onClick={() => now('heal')}>{t('heal')}</Button>}
                        {has('damage') && <Button.Danger isSecondary disabled={off} onClick={() => ask('damage')}>{t('do_damage')}</Button.Danger>}
                    </Gauge>
                )}
                {body.food !== null && (
                    <Gauge label={t('food')} value={number(body.food, 20)} sign={<Row sign='leg' value={body.food} most={20} />}>
                        {has('feed') && <Button isSecondary disabled={off} onClick={() => now('feed')}>{t('feed')}</Button>}
                        {has('starve') && <Button.Danger isSecondary disabled={off} onClick={() => ask('starve')}>{t('do_starve')}</Button.Danger>}
                    </Gauge>
                )}
                {body.level !== null && (
                    <Gauge
                        label={t('xp')}
                        value={<span className='plrs-number'>{t('level_now', { level: body.level.toLocaleString(locale) })}</span>}
                        sign={body.bar !== null && <span className='plrs-xp' aria-hidden><span style={{ transform: `scaleX(${body.bar})` }} /></span>}
                    >
                        {has('xp') && <Button isSecondary disabled={off} onClick={() => ask('xp')}>{t('xp_change')}</Button>}
                    </Gauge>
                )}
            </div>
        </Card>
    );
}

const Gauge = ({ label, value, sign, children }: { label: string; value: ReactNode; sign: ReactNode; children: ReactNode }) => (
    <div className='plrs-gauge'>
        <div className='plrs-gauge-text'>
            <p><span className='plrs-label'>{label}</span> {value}</p>
            {sign}
        </div>
        <div className='plrs-gauge-do'>{children}</div>
    </div>
);

/** What can be switched on and off for one person. */
export function Powers({ about, body, why, ask, sure = true, asking = false }: Props) {
    const { t } = useWords();
    const { doing, busy } = useDo();
    const name = about.person.name ?? '';
    const has = (action: Action) => about.can.actions.includes(action);
    const off = why !== null || busy;
    if (!has('mode') && !has('protect') && !has('fly')) return null;
    const turn = (action: 'protect' | 'fly', on: boolean) => void doing({ action, name, on });
    const power = (action: 'protect' | 'fly', is: boolean, text: string) => sure ? (
        <Switch checked={is} disabled={off || asking} controlPosition='end' label={t(action)} description={text} onChange={(on) => turn(action, on)} />
    ) : (
        <div className='plrs-line-of plrs-line-two' role='group' aria-label={t(action)}>
            <div>
                <p className='plrs-label'>{t(action)}</p>
                <p className='plrs-quiet'>{text} {t('power_unsure')}</p>
            </div>
            <div className='plrs-gauge-do'>
                <Button isSecondary disabled={off} onClick={() => turn(action, true)}>{t('power_on')}</Button>
                <Button isSecondary disabled={off} onClick={() => turn(action, false)}>{t('power_off')}</Button>
            </div>
        </div>
    );
    return (
        <Card className='plrs-part plrs-part-powers'>
            <h2 className='plrs-part-title'>{t('powers')}</h2>
            <div className='plrs-standing'>
                <div className='plrs-line-of'>
                    <div>
                        <p className='plrs-label'>{t('mode')}</p>
                        {body.mode && <p className='plrs-quiet'>{t(`mode_${body.mode}`)}</p>}
                    </div>
                    {has('mode') && <Button isSecondary disabled={off} onClick={() => ask('mode')}>{t('do_mode')}</Button>}
                </div>
                {has('protect') && power('protect', body.safe, t(about.desk.forever ? 'protect_text' : 'protect_text_old'))}
                {has('fly') ? (
                    power('fly', body.flies ?? false, t('fly_text'))
                ) : (
                    has('mode') && !about.can.closed?.includes('fly') && (
                        <div>
                            <p className='plrs-label'>{t('fly')}</p>
                            <p className='plrs-quiet'>{t('fly_none')}</p>
                        </div>
                    )
                )}
            </div>
        </Card>
    );
}

/** Where somebody is or was last, and where they died. */
export function Places({ about, body, why, ask }: Props) {
    const { t, locale } = useWords();
    const has = (action: Action) => about.can.actions.includes(action);
    if (!body.place && !body.died && !body.first) return null;
    const one = (label: string, spot: Spot, start: 'place' | 'died') => (
        <div className='plrs-line-of'>
            <div>
                <p className='plrs-label'>{label}</p>
                <p className='plrs-quiet'>
                    <CopyOnClick text={`${spot.x} ${spot.y} ${spot.z}`}>
                        <button type='button' className='plrs-copy' title={t('copy_place')}><Where spot={spot} /></button>
                    </CopyOnClick>
                </p>
            </div>
            {has('place') && (start === 'place' || about.desk.worlds.length > 0) && <Button isSecondary disabled={why !== null} onClick={() => ask('to', start)}>{t(start === 'died' ? 'to_died' : 'to_place')}</Button>}
        </div>
    );
    return (
        <Card className='plrs-part plrs-part-places'>
            <h2 className='plrs-part-title'>{t('places')}</h2>
            <div className='plrs-standing'>
                {body.place && one(t('place'), body.place, 'place')}
                {body.died && one(t('died'), body.died, 'died')}
                {body.first ? (
                    <div>
                        <p className='plrs-label'>{t('first')}</p>
                        <p className='plrs-quiet'>{exactly(body.first, locale)}</p>
                    </div>
                ) : null}
            </div>
        </Card>
    );
}
