import { Alert, Button, Card, CopyOnClick, PanelLink, Switch } from '@pterodactyl/sdk';
import { ArrowLeft, ChevronDown } from 'lucide-react';
import { useEffect, useRef, useState, type ReactNode } from 'react';
import { keyOf, remember, useCard, useFaces, usePlace, type Card as About, type Item, type Spot, type Action } from './api';
import { Ask, useDo, type Question } from './Ask';
import { Face } from './Face';
import Record from './Record';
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
    const { person, body, statistics, visits, game } = about;
    const heading = useRef<HTMLHeadingElement>(null);
    // The row that was pressed is gone, and with it the place of the keyboard.
    useEffect(() => {
        remember(who);
        if (document.activeElement === document.body) heading.current?.focus({ preventScroll: true });
    }, [who]);
    const face = useFaces(person.id ? [person.id] : [])?.[person.id ?? ''];
    const first = body?.first;
    const seen = Math.max(body?.last ?? 0, person.seen ?? 0);
    const carries = body && body.worn !== undefined;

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
            <Actions about={about} />
            <Closed about={about} />
            {about.unreadable && <Alert type='warning' className='plrs-unreadable'>{t('unreadable')}</Alert>}
            <div className='plrs-columns'>
                <div className='plrs-stack'>
                    <Standing about={about} />
                    {statistics && (
                        <Part title={t('statistics')} name='statistics'>
                            <dl className='plrs-facts'>
                                {statistics.played !== null && <Fact label={t('played')}>{length(statistics.played, locale)}</Fact>}
                                <Fact label={t('deaths')}>{statistics.deaths.toLocaleString(locale)}</Fact>
                                <Fact label={t('monsters')}>{statistics.monsters.toLocaleString(locale)}</Fact>
                                <Fact label={t('kills')}>{statistics.people.toLocaleString(locale)}</Fact>
                                <Fact label={t('walked')}>{new Intl.NumberFormat(locale, { style: 'unit', unit: 'kilometer', maximumFractionDigits: 1 }).format(statistics.metres / 1000)}</Fact>
                                <Fact label={t('mined')}>{statistics.mined.toLocaleString(locale)}</Fact>
                                {statistics.most_mined.length > 0 && (
                                    <Fact label={t('most_mined')}>
                                        <span dir='ltr'>{statistics.most_mined.slice(0, 3).map((one) => one.name).join(', ')}</span>
                                    </Fact>
                                )}
                            </dl>
                        </Part>
                    )}
                </div>
                <div className='plrs-stack'>
                    {body && (
                        <Part title={t('state')} note={person.online ? t('as_saved') : undefined} name='state'>
                            <dl className='plrs-facts'>
                                {body.health !== null && <Meter label={t('health')} value={body.health} most={body.health_most} tone='health' />}
                                {body.food !== null && <Meter label={t('food')} value={body.food} most={20} tone='food' />}
                                {body.level !== null && <Fact label={t('xp')}>{body.level.toLocaleString(locale)}</Fact>}
                                {body.mode && <Fact label={t('mode')}>{t(`mode_${body.mode}`)}</Fact>}
                                {body.place && <Fact label={t('place')}><Place spot={body.place} /></Fact>}
                                {body.died && <Fact label={t('died')}><Place spot={body.died} /></Fact>}
                                {first ? <Fact label={t('first')}>{exactly(first, locale)}</Fact> : null}
                            </dl>
                        </Part>
                    )}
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
            {game === 'bedrock' ? (
                <p className='plrs-quiet'>{t('bedrock_text')}</p>
            ) : !body && !about.unreadable ? (
                <p className='plrs-quiet'>{t('no_file')}</p>
            ) : carries ? (
                <Part title={t('carries')} note={person.online ? t('as_saved') : undefined} name='carries'>
                    <Things title={t('worn')} items={body.worn} />
                    <Things title={t('hotbar')} items={body.hotbar} />
                    <Things title={t('pack')} items={body.pack} />
                    <Things title={t('ender')} items={body.ender} />
                </Part>
            ) : body ? (
                <p className='plrs-quiet'>{t('no_items')}</p>
            ) : null}
            {person.name && <Record who={`n:${person.name.toLowerCase()}`} name={person.name} />}
        </div>
    );
}

/** What only works while the person is there. */
function Actions({ about }: { about: About }) {
    const { t } = useWords();
    const { doing, busy } = useDo();
    const [question, setQuestion] = useState<Question | null>(null);
    const { person, can, game, state, level, names, spawn } = about;
    const name = person.name;
    if (!name || !person.online || state !== 'running' || !can.actions.some((action) => !['allow', 'disallow', 'whitelist', 'ban', 'unban', 'op', 'deop'].includes(action))) return null;
    const has = (action: Action) => can.actions.includes(action);
    const ask = (action: Exclude<Question['action'], 'add'>) => setQuestion({ action, name, game, state, level, names } as Question);
    return (
        <div className='plrs-actions' role='group' aria-label={t('actions')}>
            {has('message') && <Button onClick={() => ask('message')}>{t('do_message')}</Button>}
            {has('to') && <Button isSecondary onClick={() => ask('to')}>{t('to')}</Button>}
            {spawn && has('spawn') && <Button isSecondary disabled={busy} onClick={() => void doing({ action: 'spawn', name })}>{t('spawn')}</Button>}
            {has('mode') && <Button isSecondary onClick={() => ask('mode')}>{t('mode')}</Button>}
            {has('heal') && <Button isSecondary disabled={busy} onClick={() => void doing({ action: 'heal', name })}>{t('heal')}</Button>}
            {has('feed') && <Button isSecondary disabled={busy} onClick={() => void doing({ action: 'feed', name })}>{t('feed')}</Button>}
            {has('give') && <Button isSecondary onClick={() => ask('give')}>{t('give')}</Button>}
            {has('clear') && <Button isSecondary onClick={() => ask('clear')}>{t('clear')}</Button>}
            {has('kick') && <Button.Danger isSecondary onClick={() => ask('kick')}>{t('do_kick')}</Button.Danger>}
            {question && <Ask question={question} onClose={() => setQuestion(null)} />}
        </div>
    );
}

/** What the plan of this server does not have, so that nobody looks for it in vain. */
function Closed({ about }: { about: About }) {
    const { t } = useWords();
    const closed = about.can.closed ?? [];
    if (closed.length === 0) return null;
    const groups = [...new Set(closed.map((action) => (action === 'unban' ? 'ban' : action === 'allow' || action === 'disallow' ? 'whitelist' : action === 'op' || action === 'deop' ? 'operator' : action === 'mode' ? 'gamemode' : action === 'to' || action === 'spawn' ? 'teleport' : action === 'heal' || action === 'feed' ? 'care' : action)))];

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
function Standing({ about }: { about: About }) {
    const { t, locale } = useWords();
    const { doing, busy } = useDo();
    const [question, setQuestion] = useState<Question | null>(null);
    const { person, can, game, state, level, names } = about;
    const name = person.name ?? '';
    const id = person.id ?? person.xuid ?? undefined;
    const ready = (state === 'running' && name !== '') || state === 'offline';
    const moderate = can.moderate && ready && !busy;
    // A Bedrock server only makes somebody an operator who is there, or whose number it knows.
    const operator = can.operator && ready && !busy && (game === 'java' || (state === 'running' ? person.online : person.xuid !== null));
    const ask = (action: 'op' | 'deop' | 'ban') => setQuestion({ action, name, id, game, state, level, names });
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
            {question && <Ask question={question} onClose={() => setQuestion(null)} />}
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

const Fact = ({ label, children }: { label: string; children: ReactNode }) => (
    <div className='plrs-fact'>
        <dt>{label}</dt>
        <dd>{children}</dd>
    </div>
);

function Meter({ label, value, most, tone }: { label: string; value: number; most: number; tone: string }) {
    const { t, locale } = useWords();
    return (
        <Fact label={label}>
            <span className='plrs-meter' data-tone={tone} aria-hidden>
                <span style={{ transform: `scaleX(${Math.min(1, Math.max(0, value / (most || 1)))})` }} />
            </span>
            <span className='plrs-number'>{t('of', { value: value.toLocaleString(locale), most: most.toLocaleString(locale) })}</span>
        </Fact>
    );
}

function Place({ spot }: { spot: Spot }) {
    const { t } = useWords();
    const known: Record<string, string> = { 'minecraft:overworld': 'overworld', 'minecraft:the_nether': 'nether', 'minecraft:the_end': 'end' };
    return (
        <>
            <bdi>{known[spot.world] ? t(known[spot.world]) : spot.world}</bdi>{' '}
            <span className='plrs-number' dir='ltr'>
                {spot.x}, {spot.y}, {spot.z}
            </span>
        </>
    );
}

function Things({ title, items = [] }: { title: string; items?: Item[] }) {
    const { t } = useWords();
    return (
        <section className='plrs-things'>
            <h3>{title}</h3>
            {items.length === 0 ? (
                <p className='plrs-quiet'>{t('nothing')}</p>
            ) : (
                <ul>
                    {items.map((item, n) => (
                        <Tile key={n} item={item} />
                    ))}
                </ul>
            )}
        </section>
    );
}

function Tile({ item }: { item: Item }) {
    const { t, locale } = useWords();
    const named = (one: Item) => one.name ?? t('item_unknown', { id: one.id });
    const inside = item.inside ?? [];
    return (
        <li className='plrs-tile' title={item.id}>
            <span className='plrs-tile-top'>
                <bdi className='plrs-tile-name'>{item.called ?? named(item)}</bdi>
                {item.count > 1 && <span className='plrs-tile-count'>{item.count.toLocaleString(locale)}</span>}
            </span>
            {item.called && <small dir='ltr'>{named(item)}</small>}
            {item.on && <small>{t(`on_${item.on}`)}</small>}
            {item.enchantments && <small dir='ltr'>{item.enchantments.map((one) => `${one.name ?? t('enchantment_unknown', { id: one.id })} ${one.level}`).join(', ')}</small>}
            {item.damage ? <small>{t('used', { count: item.damage.toLocaleString(locale) })}</small> : null}
            {inside.length > 0 && (
                <details>
                    <summary>
                        {t('inside', { count: inside.length })}
                        <ChevronDown aria-hidden />
                    </summary>
                    <ul dir='ltr'>
                        {inside.map((one, n) => (
                            <li key={n}>
                                {one.called ?? named(one)} <span className='plrs-number'>{one.count}</span>
                            </li>
                        ))}
                    </ul>
                </details>
            )}
        </li>
    );
}
