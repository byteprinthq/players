import { Alert, Button, Card, Dialog, Input, PageHeading, PanelLink, Select, ServerContentBlock, TextArea, toast, useCurrentServerRequired } from '@pterodactyl/sdk';
import { ArrowLeft, ChevronRight } from 'lucide-react';
import { useId, useState } from 'react';
import { usePlace, useUuid, why } from './api';
import { act, useOther, type Act, type Ask, type Entry, type ListName, type Other } from './other';
import { Nothing, Problem, Waiting } from './Page';
import Record from './Record';
import { exactly, when } from './when';
import { mark } from './mark';
import { useWords } from './words';

/** What was chosen: an action, and about whom as far as that is known already. */
interface Target {
    action: Act | 'choose';
    name?: string;
    id?: string;
    slot?: string;
    account?: string;
}

const danger: Act[] = ['ban', 'kick', 'deop', 'disallow'];

export default function Others({ name }: { name?: string }) {
    const { t, dir } = useWords();
    const [place] = usePlace();
    const { data, error, isPending, refetch, failed } = useOther();
    const [target, setTarget] = useState<Target | null>(null);

    return (
        <ServerContentBlock title={t('title')}>
            <div className='plrs-page' dir={dir}>
                {isPending ? (
                    // The page is here at once, under the game's name when the menu already knows it.
                    <>
                        <PageHeading title={t('title')} description={name ? t('o.about_other', { game: name }) : t('description')} />
                        <Waiting />
                    </>
                ) : !data ? (
                    <Problem error={error} again={() => void refetch()} />
                ) : (
                    <>
                        {failed && <Problem error={error} again={() => void refetch()} />}
                        {place.who ? <One who={place.who} other={data} ask={setTarget} /> : <All other={data} ask={setTarget} />}
                        {target && <Confirm other={data} target={target} onClose={() => setTarget(null)} />}
                    </>
                )}
            </div>
        </ServerContentBlock>
    );
}

function All({ other, ask }: { other: Other; ask: (target: Target) => void }) {
    const { t, locale } = useWords();
    const [place, go, to] = usePlace();
    const { read, features, lists, state } = other;
    const tabs = (['online', 'known', 'bans', 'allow', 'admins'] as const).filter((tab) => tab === 'online' || tab === 'known' || lists[tab] || (tab === 'bans' && (features.ban || other.banned.length > 0)));
    const tab = tabs.find((one) => one === place.list) ?? 'online';
    const manual = (['kick', 'ban', 'unban', 'allow', 'disallow', 'op', 'deop'] as Act[]).some((action) => features[action]?.state === 'on');
    const say = features.message;
    const { identifier } = useCurrentServerRequired().attributes;
    const open = (who: string) => to({ other: 1, who, list: place.list });

    return (
        <>
            <PageHeading
                title={t('title')}
                description={t('o.about_other', { game: other.profile.name })}
                actions={manual ? <Button isSecondary className='plrs-manual' onClick={() => ask({ action: 'choose' })}>{t('o.manual')}</Button> : undefined}
            />
            {other.page && <a className='plrs-back' href={`/server/${identifier}/${other.page}`}>{t('o.own_page', { game: other.profile.name })}</a>}
            <Card className='plrs-now'>
                <div className='plrs-now-count'>
                    <p className='plrs-now-line'>
                        <span className='plrs-dot' data-on={state === 'running'} aria-hidden />
                        {state !== 'running' ? (state === 'offline' ? t('off') : t('between')) : other.count === null ? t('o.tab_online') : t('now', { count: other.count })}
                    </p>
                    {state === 'running' && <p className='plrs-quiet'>{t(`o.how_${read.how}`)}</p>}
                </div>
                {say && (
                    <div className='plrs-now-say'>
                        <Button disabled={say.state !== 'on'} onClick={() => ask({ action: 'message' })}>{t('o.a_message')}</Button>
                        {say.state !== 'on' && <p className='plrs-quiet'>{t(`o.why_${say.state}`)}</p>}
                    </div>
                )}
            </Card>
            {read.problem && (
                <Alert type='warning' className='plrs-setup'>{t(`o.setup_${read.problem.code}`, { about: read.problem.about })}</Alert>
            )}
            {Object.values(features).some((feature) => feature.state === 'closed') && (
                <p className='plrs-quiet plrs-closed'>
                    {t('o.closed_text')} {Object.entries(features).filter(([, feature]) => feature.state === 'closed').map(([action]) => t(`o.a_${action}`)).join(', ')}
                </p>
            )}
            <div className='plrs-kinds' role='group' aria-label={t('show')}>
                {tabs.map((one) => (
                    <button key={one} type='button' className='plrs-kind' aria-pressed={tab === one} onClick={() => go({ other: 1, list: one === 'online' ? undefined : one }, true)}>
                        {t(`o.tab_${one}`)}
                        {one === 'online' && other.people.length > 0 && <span className='plrs-number'>{other.people.length}</span>}
                        {(one === 'bans' || one === 'allow' || one === 'admins') && lists[one]?.entries ? <span className='plrs-number'>{lists[one].entries.length}</span> : null}
                    </button>
                ))}
            </div>
            {tab === 'online' && read.how === 'asking' && <Waiting />}
            {tab === 'online' &&
                (read.how === 'raw' ? (
                    <Raw lines={read.raw} />
                ) : other.people.length > 0 ? (
                    <ul className='plrs-list'>
                        {other.people.map((one) => (
                            <li key={`${one.who}-${one.slot}`} className='plrs-row'>
                                <PanelLink className='plrs-row-link' data-who={one.who} destination={open(one.who)}>
                                    <span className='plrs-row-text'>
                                        <bdi className='plrs-name'>{one.name}</bdi>
                                        {one.id && <bdi className='plrs-nameless' dir='ltr'>{one.id}</bdi>}
                                        {one.character && <bdi className='plrs-quiet'>{one.character}</bdi>}
                                    </span>
                                    {one.ping !== null && <span className='plrs-quiet plrs-number'>{t('o.ping', { ms: one.ping })}</span>}
                                    <ChevronRight className='plrs-turn plrs-go' aria-hidden />
                                </PanelLink>
                            </li>
                        ))}
                    </ul>
                ) : read.how === 'ok' ? (
                    <Nothing title={t('o.online_none')} text='' />
                ) : null)}
            {tab === 'known' &&
                (other.known.length > 0 ? (
                    <ul className='plrs-list'>
                        {other.known.map((one) => (
                            <li key={one.who} className='plrs-row'>
                                <PanelLink className='plrs-row-link' data-who={one.who} destination={open(one.who)}>
                                    <span className='plrs-row-text'>
                                        <bdi className='plrs-name'>{one.name}</bdi>
                                        <span className='plrs-quiet'>{t('seen', { when: when(one.last, locale) })}</span>
                                    </span>
                                    <ChevronRight className='plrs-turn plrs-go' aria-hidden />
                                </PanelLink>
                            </li>
                        ))}
                    </ul>
                ) : (
                    <Nothing title={t('o.known_none')} text='' />
                ))}
            {(tab === 'bans' || tab === 'allow' || tab === 'admins') && <Lists other={other} name={tab} ask={ask} />}
            {(Object.keys(other.missing).length > 0 || other.notes.length > 0) && (
                <Card className='plrs-limits'>
                    {Object.keys(other.missing).length > 0 && (
                        <>
                            <h2 className='plrs-record-title'>{t('o.missing_title')}</h2>
                            <dl className='plrs-missing'>
                                {Object.entries(other.missing).map(([what, reason]) => (
                                    <div key={what}>
                                        <dt>{t(`o.m_${what}`)}</dt>
                                        <dd className='plrs-quiet'>{t(`o.miss_${reason}`)}</dd>
                                    </div>
                                ))}
                            </dl>
                        </>
                    )}
                    {other.notes.map((note) => (
                        <p key={note} className='plrs-quiet'>{t(`o.note_${note}`)}</p>
                    ))}
                </Card>
            )}
        </>
    );
}

function Raw({ lines }: { lines: string[] }) {
    return (
        <pre className='plrs-raw' dir='ltr' tabIndex={0}>
            {lines.join('\n')}
        </pre>
    );
}

function Lists({ other, name, ask }: { other: Other; name: ListName; ask: (target: Target) => void }) {
    const { t, locale } = useWords();
    const list = other.lists[name];
    const back: Act = name === 'bans' ? 'unban' : name === 'allow' ? 'disallow' : 'deop';
    const feature = other.features[back];
    const row = (entry: Entry, key: string, more?: string) => (
        <li key={key} className='plrs-row plrs-entry'>
            <span className='plrs-row-text'>
                <bdi className='plrs-name'>{entry.name ?? entry.id}</bdi>
                {entry.name && entry.id && entry.name !== entry.id && <bdi className='plrs-nameless' dir='ltr'>{entry.id}</bdi>}
                {entry.reason && <bdi className='plrs-quiet'>{entry.reason}</bdi>}
                {more && <span className='plrs-quiet'>{more}</span>}
            </span>
            {feature && (
                <Button isSecondary disabled={feature.state !== 'on'} title={feature.state === 'on' ? undefined : t(`o.why_${feature.state}`)} onClick={() => ask({ action: back, name: entry.name ?? entry.id ?? '', id: entry.id ?? undefined })}>
                    {t(`o.a_${back}`)}
                </Button>
            )}
        </li>
    );
    const here = other.banned.filter((one) => !list?.entries?.some((entry) => (entry.id && entry.id === one.id) || entry.name === one.name));
    const add: Act = name === 'bans' ? 'ban' : name === 'allow' ? 'allow' : 'op';

    return (
        <div className='plrs-list-tab'>
            {other.features[add]?.state === 'on' && other.features[add].by !== 'slot' && (
                <Button className='plrs-list-add' isSecondary onClick={() => ask({ action: add })}>{t(`o.a_${add}`)}</Button>
            )}
            {feature && feature.state !== 'on' && <p className='plrs-quiet'>{t(`o.why_${feature.state}`)}</p>}
            {list?.problem === 'asking' && <Waiting />}
            {list?.problem && list.problem !== 'asking' && !(list.problem === 'no_file' && list.entries) && (
                <Alert type='warning'>{list.problem === 'silent' ? t('o.list_silent') : t(`o.setup_${list.problem}`, { about: list.from ?? '' })}</Alert>
            )}
            {list?.entries && list.entries.length > 0 && <ul className='plrs-list'>{list.entries.map((entry, n) => row(entry, `${n}`, entry.until && Number(entry.until) > 1_000_000_000 ? t('o.until', { date: exactly(Number(entry.until), locale) }) : undefined))}</ul>}
            {list && list.raw.length > 0 && <Raw lines={list.raw} />}
            {list?.from && <p className='plrs-quiet'>{t('o.list_from', { file: list.from })}</p>}
            {name === 'bans' && here.length > 0 && (
                <>
                    <h2 className='plrs-record-title'>{t('o.panel_bans')}</h2>
                    <ul className='plrs-list'>{here.map((one) => row({ id: one.id, name: one.name, reason: one.text || null, until: null }, `p${one.number}`, one.until ? t('o.until', { date: exactly(one.until, locale) }) : undefined))}</ul>
                </>
            )}
            {!list?.entries?.length && !list?.raw.length && !list?.problem && (name !== 'bans' || here.length === 0) && <Nothing title={t('o.empty_list')} text='' />}
        </div>
    );
}

function One({ who, other, ask }: { who: string; other: Other; ask: (target: Target) => void }) {
    const { t, locale } = useWords();
    const [place, , to] = usePlace();
    const now = other.people.find((one) => one.who === who);
    const seen = other.known.find((one) => one.who === who);
    const banned = other.banned.find((one) => one.who === who) ?? other.lists.bans?.entries?.find((one) => one.id === who);
    const name = now?.name ?? seen?.name ?? banned?.name ?? who.replace(/^n:/, '');
    const id = now?.id ?? seen?.id ?? (who.startsWith('n:') ? undefined : who);
    const actions = (['kick', 'ban', 'unban', 'allow', 'disallow', 'op', 'deop'] as Act[]).flatMap((action) => {
        const feature = other.features[action];
        // Lifting a ban is offered only to somebody who is banned.
        if (!feature || (action === 'unban' && !banned) || (action === 'ban' && banned)) return [];
        const problem = feature.state !== 'on' ? feature.state : feature.by === 'slot' && !now ? 'slot' : null;
        return [{ action, problem }];
    });

    return (
        <div className='plrs-person'>
            <PanelLink className='plrs-back' destination={to({ other: 1, list: place.list })}>
                <ArrowLeft className='plrs-turn' aria-hidden />
                {t('people')}
            </PanelLink>
            <header className='plrs-head'>
                <div className='plrs-head-text'>
                    <h1 className='plrs-head-name'><bdi>{name}</bdi></h1>
                    <p className='plrs-quiet'>
                        {now ? <span className='plrs-on'><span className='plrs-dot' data-on aria-hidden />{t('is_on')}</span> : seen ? <time title={exactly(seen.last, locale)}>{t('seen', { when: when(seen.last, locale) })}</time> : t('seen_never')}
                    </p>
                    {id && <code className='plrs-id' dir='ltr'>{id}</code>}
                </div>
                {banned && <span className='plrs-mark' data-tone='bad'>{t('is_banned')}</span>}
            </header>
            <div className='plrs-actions' role='group' aria-label={t('actions')}>
                {actions.map(({ action, problem }) => {
                    const Press = action === 'kick' || action === 'ban' ? Button.Danger : Button;
                    return (
                        <Press key={action} isSecondary disabled={problem !== null} onClick={() => ask({ action, name, id, slot: now?.slot ?? undefined, account: now?.account })}>
                            {t(`o.a_${action}`)}
                        </Press>
                    );
                })}
            </div>
            {[...new Set(actions.map((one) => one.problem).filter((one) => one !== null))].map((problem) => (
                <p key={problem} className='plrs-quiet plrs-why'>
                    {actions.filter((one) => one.problem === problem).map((one) => t(`o.a_${one.action}`)).join(', ')}: {t(`o.why_${problem}`)}
                </p>
            ))}
            <Record who={who} name={name} id={id} />
        </div>
    );
}

/** Asks before anything is done: whom, why, how long. */
function Confirm({ other, target, onClose }: { other: Other; target: Target; onClose: () => void }) {
    const { t, dir, locale } = useWords();
    const uuid = useUuid();
    const form = useId();
    const choosing = target.action === 'choose';
    const choices = (['kick', 'ban', 'unban', 'allow', 'disallow', 'op', 'deop'] as Act[]).filter((action) => other.features[action]?.state === 'on' && other.features[action].by !== 'slot');
    const [chosen, setChosen] = useState<Act>(choices[0] ?? 'kick');
    const action: Act = target.action === 'choose' ? chosen : target.action;
    const feature = other.features[action];
    const [name, setName] = useState(target.name ?? '');
    const [id, setId] = useState(target.id ?? '');
    const [text, setText] = useState('');
    const [hours, setHours] = useState(other.times[0] ?? 0);
    const [problem, setProblem] = useState('');
    const [busy, setBusy] = useState(false);
    const known = target.name !== undefined || target.id !== undefined;
    const needsId = action !== 'message' && feature?.by === 'id' && !target.id;
    const needsName = action !== 'message' && !known && (feature?.by === 'name' || action === 'ban');
    const ready = action === 'message' ? text.trim() !== '' : (needsId ? id.trim() !== '' : true) && (needsName && feature?.by === 'name' ? name.trim() !== '' : true) && (known || name.trim() !== '' || id.trim() !== '');
    const lifted = action === 'ban' && hours > 0 && ['ark-se', 'ark-sa', 'palworld', 'zomboid', 'factorio', 'valheim'].includes(other.profile.id);

    const send = async () => {
        setBusy(true);
        setProblem('');
        const what: Ask = { action, name: name.trim() || undefined, id: id.trim() || undefined, slot: target.slot, account: target.account, text: text.trim() || undefined };
        if (action === 'ban') what.hours = hours;
        try {
            const done = await act(uuid, what);
            const said = done.said ? `\u2068${done.said}\u2069` : undefined;
            if (done.ok === false) return setProblem(said ? `${t('refused')}: ${said}` : t('refused'));
            if (done.ok === null) toast.info(t('sent'), { description: said ?? t('o.sent_game'), duration: 8000 });
            else toast.success(done.how === 'file' ? t('o.saved_file') : t('done'));
            onClose();
        } catch (error) {
            setProblem(why(error, t));
        } finally {
            setBusy(false);
        }
    };

    const title = choosing ? t('o.manual') : action === 'message' ? t('o.q_message') : known ? t(`o.q_${action}`, { name: `\u2068${name || id}\u2069` }) : t(`o.a_${action}`);
    return (
        <Dialog open onClose={onClose} preventExternalClose={busy} title={title} description={action === 'kick' || action === 'ban' || action === 'op' ? t(`o.t_${action}`) : undefined}>
            <form id={form} ref={mark} className='plrs-ask' dir={dir} onSubmit={(event) => { event.preventDefault(); if (ready && !busy) void send(); }}>
                {choosing && (
                    <div className='plrs-field'>
                        <label htmlFor={`${form}-what`}>{t('o.manual_pick')}</label>
                        <Select id={`${form}-what`} value={chosen} onChange={(value) => { setChosen(String(value) as Act); setProblem(''); }} options={choices.map((one) => ({ value: one, label: t(`o.a_${one}`) }))} />
                    </div>
                )}
                {needsName && (
                    <div className='plrs-field'>
                        <label htmlFor={`${form}-name`}>{t('o.f_name')}</label>
                        <Input id={`${form}-name`} value={name} maxLength={80} autoComplete='off' spellCheck={false} dir='auto' onChange={(event) => setName(event.currentTarget.value)} />
                    </div>
                )}
                {needsId && (
                    <div className='plrs-field'>
                        <label htmlFor={`${form}-id`}>{other.profile.idLabel ?? 'ID'}</label>
                        <Input id={`${form}-id`} value={id} maxLength={80} autoComplete='off' spellCheck={false} dir='ltr' onChange={(event) => setId(event.currentTarget.value)} />
                    </div>
                )}
                {(action === 'message' || action === 'kick' || action === 'ban') && (
                    <div className='plrs-field'>
                        <label htmlFor={`${form}-text`}>{t(action === 'message' ? 'o.f_text' : 'o.f_reason')}</label>
                        <TextArea id={`${form}-text`} rows={2} maxLength={200} value={text} onChange={(event) => setText(event.currentTarget.value.replace(/\n/g, ' '))} />
                        {action !== 'message' && <small>{t('o.f_reason_note')}</small>}
                    </div>
                )}
                {action === 'ban' && other.times.length > 1 && (
                    <div className='plrs-field'>
                        <label htmlFor={`${form}-hours`}>{t('o.f_hours')}</label>
                        <Select id={`${form}-hours`} value={hours} onChange={(value) => setHours(Number(value))} options={other.times.map((one) => ({ value: one, label: t(`o.d_${one}`) }))} />
                        {hours > 0 && <small>{t('o.until', { date: exactly(Date.now() / 1000 + hours * 3600, locale) })}{lifted ? ` ${t('o.panel_lifts')}` : ''}</small>}
                    </div>
                )}
                {problem && <p className='plrs-wrong' role='alert'>{problem}</p>}
            </form>
            <Dialog.Footer>
                <Button.Text onClick={onClose} disabled={busy}>{t('cancel')}</Button.Text>
                <Button type='submit' form={form} color={danger.includes(action) ? 'red' : undefined} disabled={!ready} isLoading={busy}>
                    {t(`o.a_${action}`)}
                </Button>
            </Dialog.Footer>
        </Dialog>
    );
}
