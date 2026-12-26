import { Alert, Button, Card, CopyOnClick, PanelLink, Switch } from '@pterodactyl/sdk';
import { ArrowLeft } from 'lucide-react';
import { useEffect, useRef, useState, type ReactNode } from 'react';
import { keyOf, remember, useCard, useFaces, useNow, usePlace, type Action, type Body, type Card as About } from './api';
import { Ask, useDo, type Question } from './Ask';
import Bag from './Bag';
import Condition, { Places, Powers, type AskFor } from './Condition';
import { Face } from './Face';
import Record from './Record';
import Statistics from './Statistics';
import { Marks, Problem, Waiting } from './Page';
import { clock, exactly, length, secondsOf, shortDay, when, written } from './when';
import { useWords } from './words';

export default function Who({ who }: { who: string }) {
    const { t } = useWords();
    const [place, , to] = usePlace();
    const { data, error, isPending, refetch } = useCard(who);
    return (
        <>
            <PanelLink className='plrs-back' destination={to({ ...place, who: undefined })}>
                <ArrowLeft className='plrs-turn' aria-hidden />
                {place.tab === 'history' ? t('history') : t('people')}
            </PanelLink>
            {isPending ? <Waiting /> : !data ? <Problem error={error} again={() => void refetch()} /> : <Everything who={who} about={data} />}
        </>
    );
}

function Everything({ who, about }: { who: string; about: About }) {
    const { t, locale } = useWords();
    const { person, statistics, visits, game, desk, state } = about;
    const heading = useRef<HTMLHeadingElement>(null);
    // The row that was pressed is gone, and with it the place of the keyboard.
    useEffect(() => {
        remember(who);
        if (document.activeElement === document.body) heading.current?.focus({ preventScroll: true });
    }, [who]);
    const face = useFaces(person.id ? [person.id] : [])?.[person.id ?? ''];
    const there = person.online && state === 'running';
    const now = useNow(person.name, there && desk.live);
    const fresh = there ? now.data?.body : undefined;
    // What the server says this moment lies over what it saved last.
    const saved = about.body;
    const body: Body | null = fresh ? { ...nobody, ...saved, ...fresh } : saved;
    const asking = there && desk.live && now.isPending;
    const sure = !there || asking || fresh !== undefined;
    const seen = Math.max(saved?.last ?? 0, person.seen ?? 0);
    const why = state === 'offline' ? t('only_running') : state !== 'running' ? t('stop.between') : !person.name ? t('nameless') : !person.online ? t('only_there') : null;
    const [question, setQuestion] = useState<Question | null>(null);
    const ask: AskFor = (action, start) =>
        setQuestion({ action, name: person.name ?? '', id: person.id ?? person.xuid ?? undefined, game, state, level: about.level, names: about.names, desk, can: about.can, spawn: about.spawn, here: body?.place ?? null, died: body?.died ?? null, start } as Question);

    return (
        <div className='plrs-person'>
            <header className='plrs-head'>
                <Face who={keyOf(person)} picture={face} large />
                <div className='plrs-head-text'>
                    <h1 ref={heading} tabIndex={-1} className='plrs-head-name'>
                        <bdi>{person.name ?? t('nameless')}</bdi>
                    </h1>
                    <p className='plrs-quiet'>
                        {person.online ? (
                            <span className='plrs-on'><span className='plrs-dot' data-on aria-hidden />{t('is_on')}</span>
                        ) : seen ? (
                            <time title={exactly(seen, locale)} dateTime={new Date(seen * 1000).toISOString()}>{t('seen', { when: when(seen, locale) })}</time>
                        ) : visits[0] ? (
                            t('seen', { when: shortDay(visits[0].from, locale) })
                        ) : (
                            t('seen_never')
                        )}
                    </p>
                    {(person.id ?? person.xuid) && (
                        <CopyOnClick text={person.id ?? person.xuid ?? ''}>
                            <code className='plrs-id' dir='ltr'>{person.id ?? person.xuid}</code>
                        </CopyOnClick>
                    )}
                </div>
                <Marks person={person} />
            </header>
            <Actions about={about} why={why} ask={ask} />
            <Closed about={about} />
            {about.unreadable && <Alert type='warning' className='plrs-unreadable'>{t('unreadable')}</Alert>}
            {body && <Freshness about={about} now={now} />}
            {!body && game === 'bedrock' && !about.unreadable && <p className='plrs-quiet'>{t('bedrock_text')}</p>}
            <div className='plrs-columns'>
                <div className='plrs-stack'>
                    {body && <Condition about={about} body={body} why={why} ask={ask} />}
                    {body && (body.worn !== undefined ? <Bag about={about} body={body} why={why} /> : <p className='plrs-quiet'>{t('no_items')}</p>)}
                    {!body && game !== 'bedrock' && !about.unreadable && <Part title={t('carries')} name='nothing'><p className='plrs-quiet'>{t('no_file')}</p></Part>}
                    {/* A Bedrock server tells nothing about somebody, so there are two buttons instead of a switch whose state nobody knows. */}
                    {!body && game === 'bedrock' && <Powers about={about} body={nobody} why={why} ask={ask} sure={false} asking={asking} />}
                </div>
                <div className='plrs-stack'>
                    {body && <Powers about={about} body={body} why={why} ask={ask} sure={sure} asking={asking} />}
                    {body && <Places about={about} body={body} why={why} ask={ask} />}
                    <Standing about={about} ask={ask} />
                    {visits.length > 0 && (
                        <Part title={t('visits')} note={t('log_time')} name='visits'>
                            <ul className='plrs-visits'>
                                {visits.map((visit, n) => (
                                    <li key={visit.from + n}>
                                        <span>{shortDay(visit.from, locale)}</span>
                                        <span className='plrs-number'>{visit.end === 'open' && person.online ? t('since', { from: clock(visit.from, locale) }) : t('from_to', { from: clock(visit.from, locale), to: clock(visit.to, locale) })}</span>
                                        <span className='plrs-quiet plrs-number'>{length(secondsOf(visit.to) - secondsOf(visit.from), locale)}</span>
                                    </li>
                                ))}
                            </ul>
                        </Part>
                    )}
                </div>
            </div>
            {statistics && <Statistics numbers={statistics}>{person.online && <Save about={about} />}</Statistics>}
            {person.name && <Record who={`n:${person.name.toLowerCase()}`} name={person.name} />}
            {question && <Ask question={question} onClose={() => setQuestion(null)} />}
        </div>
    );
}

/** For somebody the server has not saved yet. */
const nobody: Body = { first: null, last: null, health: null, health_most: 20, food: null, level: null, bar: null, mode: null, safe: false, flies: null, place: null, died: null };

const reasons: Record<string, string> = { slow: 'slow', asking: 'slow', busy: 'slow', left: 'left', away: 'left', cut: 'cut', often: 'often' };
/** From when the picture is. Never a guess: what is old says so. */
function Freshness({ about, now }: { about: About; now: ReturnType<typeof useNow> }) {
    const { t, locale } = useWords();
    const [busy, setBusy] = useState(false);
    const { person, desk, state } = about;
    const there = person.online && state === 'running';
    const at = there ? now.data?.at : undefined;
    const problem = there && desk.live && now.data?.why ? now.data.why : null;
    const again = async () => {
        setBusy(true);
        await now.again();
        setBusy(false);
    };
    return (
        <div className='plrs-fresh'>
            <p className='plrs-quiet' role='status'>
                {at ? t('now_at', { time: new Intl.DateTimeFormat(locale, { timeStyle: 'medium' }).format(at * 1000) }) : there && desk.live && now.isPending ? t('now_asking') : `${problem ? `${t(`live_${reasons[problem] ?? 'no'}`)} ` : ''}${t('as_saved')}`}
            </p>
            {there && desk.live && <Button isSecondary isLoading={busy} onClick={() => void again()}>{t('refresh')}</Button>}
        </div>
    );
}

/** Statistics are only in the file, and the server writes it every few minutes. */
function Save({ about }: { about: About }) {
    const { t } = useWords();
    const { doing, busy } = useDo();
    if (about.state !== 'running' || !about.can.actions.includes('save')) return null;
    return <Button isSecondary title={t('save_text')} isLoading={busy} onClick={() => void doing({ action: 'save' })}>{t('save')}</Button>;
}

/** What is used most stands first. What cannot be done now is shown with the reason, not hidden. */
function Actions({ about, why, ask }: { about: About; why: string | null; ask: AskFor }) {
    const { t } = useWords();
    const has = (action: Action) => about.can.actions.includes(action);
    const goes = has('place') || has('to') || (about.spawn && has('spawn'));
    if (!has('message') && !goes && !has('give') && !has('kick') && !has('clear') && !has('kill')) return null;
    const off = why !== null;
    return (
        <div className='plrs-do'>
            <div className='plrs-actions' role='group' aria-label={t('actions')}>
                {has('message') && <Button disabled={off} onClick={() => ask('message')}>{t('do_message')}</Button>}
                {goes && <Button isSecondary disabled={off} onClick={() => ask('to')}>{t('do_to')}</Button>}
                {has('give') && <Button isSecondary disabled={off} onClick={() => ask('give')}>{t('give')}</Button>}
                {about.game === 'bedrock' && <Blind about={about} off={off} ask={ask} />}
                {has('kick') && <Button.Danger isSecondary disabled={off} onClick={() => ask('kick')}>{t('do_kick')}</Button.Danger>}
                {has('clear') && <Button.Danger isSecondary disabled={off} onClick={() => ask('clear')}>{t('clear')}</Button.Danger>}
                {has('kill') && <Button.Danger isSecondary disabled={off} onClick={() => ask('kill')}>{t('do_kill')}</Button.Danger>}
            </div>
            {off && <p className='plrs-quiet'>{why}</p>}
        </div>
    );
}

/** On Bedrock nothing is known about the person, so there is no card to put these in. */
function Blind({ about, off, ask }: { about: About; off: boolean; ask: AskFor }) {
    const { t } = useWords();
    const { doing, busy } = useDo();
    const has = (action: Action) => about.can.actions.includes(action);
    const name = about.person.name ?? '';
    return (
        <>
            {has('heal') && <Button isSecondary disabled={off || busy} onClick={() => void doing({ action: 'heal', name })}>{t('heal')}</Button>}
            {has('feed') && <Button isSecondary disabled={off || busy} onClick={() => void doing({ action: 'feed', name })}>{t('feed')}</Button>}
            {has('xp') && <Button isSecondary disabled={off} onClick={() => ask('xp')}>{t('xp_change')}</Button>}
            {has('damage') && <Button.Danger isSecondary disabled={off} onClick={() => ask('damage')}>{t('do_damage')}</Button.Danger>}
            {has('starve') && <Button.Danger isSecondary disabled={off} onClick={() => ask('starve')}>{t('do_starve')}</Button.Danger>}
        </>
    );
}

const groupOf: { [action in Action]?: string } = {
    unban: 'ban', allow: 'whitelist', disallow: 'whitelist', op: 'operator', deop: 'operator', mode: 'gamemode', to: 'teleport', spawn: 'teleport', place: 'teleport', heal: 'care', feed: 'care',
    damage: 'harm', starve: 'harm', kill: 'harm', xp: 'experience', fly: 'protect', take: 'items', amount: 'items', put: 'items',
};

/** What the plan of this server does not have, so that nobody looks for it in vain. */
function Closed({ about }: { about: About }) {
    const { t } = useWords();
    const closed = about.can.closed ?? [];
    if (closed.length === 0) return null;
    const groups = [...new Set(closed.map((action) => groupOf[action] ?? action))];

    return (
        <div className='plrs-closed'>
            <div className='plrs-actions'>
                {groups.map((group) => (
                    <Button key={group} isSecondary disabled>{t(`group_${group}`)}</Button>
                ))}
            </div>
            <p className='plrs-quiet'>{t('o.closed_text')}</p>
        </div>
    );
}

/** On which lists the person stands. Works while the server runs and while it is off. */
function Standing({ about, ask }: { about: About; ask: AskFor }) {
    const { t, locale } = useWords();
    const { doing, busy } = useDo();
    const { person, can, game, state } = about;
    const name = person.name ?? '';
    const id = person.id ?? person.xuid ?? undefined;
    const ready = (state === 'running' && name !== '') || state === 'offline';
    const moderate = can.moderate && ready && !busy;
    // A Bedrock server only makes somebody an operator who is there, or whose number it knows.
    const operator = can.operator && ready && !busy && (game === 'java' || (state === 'running' ? person.online : person.xuid !== null));
    const { ban } = person;
    const rank = person.op !== null && game === 'java' ? t(`level_${Math.max(1, person.op)}`) : null;
    // Whoever may change nothing only reads what is so.
    const has = (action: Action) => can.actions.includes(action);
    if (!has('allow') && !has('op') && !has('ban') && !ban && !person.allowed && person.op === null) return null;

    return (
        <Part title={t('standing')} name='standing'>
            <div className='plrs-standing'>
                {has('allow') ? (
                    <Switch checked={person.allowed} disabled={!moderate || name === ''} controlPosition='end' label={t('allowed')} description={t('allowed_text')} onChange={(on) => void doing({ action: on ? 'allow' : 'disallow', name, id })} />
                ) : (
                    person.allowed && <Told label={t('is_allowed')}>{t('allowed_text')}</Told>
                )}
                {has('op') ? (
                    <Switch checked={person.op !== null} disabled={!operator} controlPosition='end' label={t('op')} description={rank ?? t('op_text')} onChange={(on) => ask(on ? 'op' : 'deop')} />
                ) : (
                    person.op !== null && <Told label={t('is_op')}>{rank ?? t('op_text')}</Told>
                )}
                {game === 'java' && (ban || has('ban')) && (
                    <div className='plrs-ban'>
                        <div>
                            <p className='plrs-label'>{ban ? t('banned') : t('ban')}</p>
                            {ban ? (
                                <>
                                    {ban.reason && <p className='plrs-ban-reason'><bdi>{ban.reason}</bdi></p>}
                                    <p className='plrs-quiet'>{ban.expires && ban.expires !== 'forever' ? t('ban_until', { date: written(ban.expires, locale) }) : t('ban_since', { date: written(ban.created, locale), name: `\u2068${ban.source}\u2069` })}</p>
                                </>
                            ) : (
                                <p className='plrs-quiet'>{t('ban_text')}</p>
                            )}
                        </div>
                        {!has('ban') ? null : ban ? (
                            <Button isSecondary disabled={!moderate} onClick={() => void doing({ action: 'unban', name, id })}>{t('unban')}</Button>
                        ) : (
                            <Button.Danger isSecondary disabled={!moderate} onClick={() => ask('ban')}>{t('do_ban')}</Button.Danger>
                        )}
                    </div>
                )}
            </div>
        </Part>
    );
}

const Told = ({ label, children }: { label: string; children: ReactNode }) => (
    <div>
        <p className='plrs-label'>{label}</p>
        <p className='plrs-quiet'>{children}</p>
    </div>
);

function Part({ title, note, name, children }: { title: string; note?: string; name: string; children: ReactNode }) {
    return (
        <Card className={`plrs-part plrs-part-${name}`}>
            <h2 className='plrs-part-title'>{title}</h2>
            {note && <p className='plrs-quiet'>{note}</p>}
            {children}
        </Card>
    );
}
