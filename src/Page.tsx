import { Alert, Button, Card, Empty, EmptyDescription, EmptyHeader, EmptyTitle, Input, PageHeading, PanelLink, Select, ServerContentBlock, Spinner, Switch, useDebouncedCallback } from '@pterodactyl/sdk';
import { ChevronRight, Plus } from 'lucide-react';
import { useQuery } from '@tanstack/react-query';
import { useEffect, useRef, useState } from 'react';
import { keyOf, useUuid, useFaces, useList, usePlace, useReturn, why, type Known, type Person, type Show } from './api';
import { Ask, useDo, type Question } from './Ask';
import { Face } from './Face';
import { askHere, hereKey, type Here } from './here';
import History from './History';
import Others from './Others';
import { useOpen, useSaid } from './plans';
import Who from './Who';
import { exactly, when } from './when';
import { useWords } from './words';

export default function Page() {
    const { t, dir, loaded } = useWords();
    const [place, , to] = usePlace();
    const uuid = useUuid();
    const open = useOpen('players', uuid);
    // What the menu already asked: for a game other than Minecraft the page knows that before anything else is here.
    const said = useSaid<Here>('players', uuid);
    const asked = useQuery({ queryKey: hereKey(uuid, true), queryFn: () => askHere(uuid), enabled: open && !said, staleTime: 600_000, retry: false });
    const other = (said ?? asked.data)?.other;
    const list = useList(place, !open || other !== undefined);
    const known = list.data?.game && list.data.game !== 'other' ? list.data : undefined;
    const [question, setQuestion] = useState<Question | null>(null);
    const adds = known && (['allow', 'op', ...(known.game === 'java' ? (['ban'] as const) : [])] as const).some((action) => known.can.actions.includes(action));

    if (loaded && open && (place.other || other !== undefined || list.data?.game === 'other')) return <Others name={other} />;

    return (
        <ServerContentBlock title={t('title')}>
            <div className='plrs-page' dir={dir}>
                {!loaded ? (
                    <Waiting />
                ) : !open ? (
                    <Nothing title={t('closed_title')} text={t('closed_text')} />
                ) : place.who ? (
                    <Who key={place.who} who={place.who} />
                ) : (
                    <>
                        <PageHeading title={t('title')} description={known ? t('about') : t('description')} actions={adds && !place.tab ? <Button className='plrs-add' onClick={() => setQuestion({ action: 'add', known })}><span className='plrs-add-text'><Plus aria-hidden />{t('add')}</span></Button> : undefined} />
                        <nav className='plrs-tabs' aria-label={t('title')}>
                            {([undefined, 'history'] as const).map((tab) => (
                                <PanelLink key={tab ?? 'people'} className='plrs-tab' data-on={place.tab === tab} aria-current={place.tab === tab ? 'page' : undefined} destination={to({ tab })}>
                                    {t(tab ?? 'people')}
                                </PanelLink>
                            ))}
                        </nav>
                        {place.tab === 'history' ? (
                            <History />
                        ) : list.isPending ? (
                            <Waiting />
                        ) : !list.data ? (
                            <Problem error={list.error} again={() => void list.refetch()} />
                        ) : !known ? (
                            <Nothing title={t('no_game')} text={t('no_game_text')} />
                        ) : (
                            <People known={known} busy={list.isPlaceholderData} />
                        )}
                    </>
                )}
                {question && <Ask question={question} onClose={() => setQuestion(null)} />}
            </div>
        </ServerContentBlock>
    );
}

function People({ known, busy }: { known: Known; busy: boolean }) {
    const { t } = useWords();
    const [place, go] = usePlace();
    const faces = useFaces(known.people.map((one) => one.id).filter((id) => id !== null));
    const box = useRef<HTMLInputElement>(null);
    useReturn();
    const search = useDebouncedCallback((q: string) => go({ ...place, q: q.trim() || undefined, page: undefined }, true), 300);
    const show = place.show ?? 'all';
    const kinds = (['all', 'online', 'offline', 'allowed', 'ops', 'banned'] as Show[]).filter((kind) => kind !== 'banned' || known.game === 'java');
    useEffect(() => {
        if (box.current && document.activeElement !== box.current) box.current.value = place.q ?? '';
    }, [place.q]);

    return (
        <>
            <Now known={known} />
            {Object.entries(known.problems).map(([file, reason]) => (
                <Alert key={file} type='warning' className='plrs-broken'>{t(`file_${reason}`, { file })}</Alert>
            ))}
            {known.cut && <Alert type='info' className='plrs-cut'>{t('cut')}</Alert>}
            <div className='plrs-tools'>
                <Input ref={box} className='plrs-search' type='search' defaultValue={place.q} maxLength={64} placeholder={t('search')} aria-label={t('search')} onChange={(event) => search(event.currentTarget.value)} />
                <div className='plrs-sort' role='group' aria-label={t('sort')}>
                    <Select value={place.sort ?? 'seen'} onChange={(value) => go({ ...place, sort: value === 'name' ? 'name' : undefined, page: undefined }, true)} options={[{ value: 'seen', label: t('sort_seen') }, { value: 'name', label: t('sort_name') }]} />
                </div>
            </div>
            <div className='plrs-kinds' role='group' aria-label={t('show')}>
                {kinds.map((kind) => (
                    <button key={kind} type='button' className='plrs-kind' aria-pressed={show === kind} onClick={() => go({ ...place, show: kind === 'all' ? undefined : kind, page: undefined }, true)}>
                        {t(`show_${kind}`)} <span className='plrs-number'>{known.counts[kind]}</span>
                    </button>
                ))}
            </div>
            {known.people.length === 0 ? (
                known.counts.all === 0 ? <Nothing title={t('nobody')} text={t('nobody_text')} /> : <Nothing title={t('none')} text={place.q ? t('none_text') : t(`none_${show}`)} />
            ) : (
                <ul className='plrs-list' aria-busy={busy}>
                    {known.people.map((one) => (
                        <Row key={keyOf(one)} person={one} face={one.id ? faces?.[one.id] : null} />
                    ))}
                </ul>
            )}
            {known.pages > 1 && (
                <div className='plrs-pages'>
                    <Button isSecondary disabled={known.page <= 1} onClick={() => go({ ...place, page: known.page - 1 })}>{t('before')}</Button>
                    <span className='plrs-number'>{t('page', { page: known.page, pages: known.pages })}</span>
                    <Button isSecondary disabled={known.page >= known.pages} onClick={() => go({ ...place, page: known.page + 1 })}>{t('next')}</Button>
                </div>
            )}
        </>
    );
}

/** How many are there, where that is known from, and whether everybody may join. */
function Now({ known }: { known: Known }) {
    const { t } = useWords();
    const { doing, busy } = useDo();
    const [place, , to] = usePlace();
    const { online, state, allowlist } = known;
    const off = state !== 'running';
    // Bedrock has no command for the switch, so it waits until the server is off.
    const may = known.can.actions.includes('whitelist') && (known.game === 'java' ? off === false || state === 'offline' : state === 'offline');
    const says = allowlist === null ? t('allowlist_unknown') : allowlist ? t('allowlist_on') : t('allowlist_off');

    return (
        <Card className='plrs-now'>
            <div className='plrs-now-count'>
                <p className='plrs-now-line'>
                    <span className='plrs-dot' data-on={!off} aria-hidden />
                    {off ? (state === 'offline' ? t('off') : t('between')) : online.max ? t('now_of', { count: online.count, max: online.max }) : t('now', { count: online.count })}
                </p>
                {online.names.length > 0 && (
                    <ul className='plrs-present'>
                        {online.names.slice(0, 12).map((name) => (
                            <li key={name}>
                                <PanelLink className='plrs-present-name' destination={to({ ...place, who: name })}>
                                    <bdi>{name}</bdi>
                                </PanelLink>
                            </li>
                        ))}
                        {online.names.length > 12 && <li className='plrs-quiet plrs-number'>{t('and_more', { count: online.names.length - 12 })}</li>}
                    </ul>
                )}
                {(!off || known.can.moderate || known.can.operator) && <p className='plrs-quiet'>{off ? t('off_text') : `${t(`source_${online.source}`)}${online.whole ? '' : ` ${t('source_part')}`}`}</p>}
            </div>
            <div className='plrs-now-list'>
                {known.can.actions.includes('whitelist') ? (
                    <Switch checked={allowlist === true} disabled={!may || busy} controlPosition='end' label={t('allowlist')} description={says} onChange={(on) => void doing({ action: 'whitelist', on })} />
                ) : (
                    <p className='plrs-quiet'>{says}</p>
                )}
            </div>
        </Card>
    );
}

function Row({ person, face }: { person: Person; face?: string | null }) {
    const { t, locale } = useWords();
    const [place, , to] = usePlace();
    return (
        <li className='plrs-row'>
            <PanelLink className='plrs-row-link' data-who={keyOf(person)} destination={to({ ...place, who: keyOf(person) })}>
                <Face who={keyOf(person)} picture={face} />
                <span className='plrs-row-text'>
                    <bdi className='plrs-name'>{person.name ?? t('nameless')}</bdi>
                    {!person.name && <bdi className='plrs-nameless'>{person.id ?? person.xuid}</bdi>}
                    <span className='plrs-quiet'>
                        {person.online ? (
                            <span className='plrs-on'><span className='plrs-dot' data-on aria-hidden />{t('is_on')}</span>
                        ) : person.seen ? (
                            <time dateTime={new Date(person.seen * 1000).toISOString()} title={exactly(person.seen, locale)}>{t('seen', { when: when(person.seen, locale) })}</time>
                        ) : (
                            t('seen_never')
                        )}
                    </span>
                </span>
                <Marks person={person} />
                <ChevronRight className='plrs-turn plrs-go' aria-hidden />
            </PanelLink>
        </li>
    );
}

export function Marks({ person }: { person: Person }) {
    const { t } = useWords();
    return (
        <span className='plrs-marks'>
            {person.ban && <span className='plrs-mark' data-tone='bad'>{t('is_banned')}</span>}
            {person.op !== null && <span className='plrs-mark' data-tone='strong'>{t('is_op')}</span>}
            {person.allowed && <span className='plrs-mark'>{t('is_allowed')}</span>}
        </span>
    );
}

export function Waiting() {
    return (
        <div className='plrs-waiting'>
            <Spinner />
        </div>
    );
}

export function Problem({ error, again }: { error: unknown; again: () => void }) {
    const { t } = useWords();
    return (
        <Card className='plrs-problem'>
            <p role='alert'>{why(error, t)}</p>
            <Button onClick={again}>{t('again')}</Button>
        </Card>
    );
}

export function Nothing({ title, text }: { title: string; text: string }) {
    return (
        <Empty className='plrs-nothing'>
            <EmptyHeader>
                <EmptyTitle>{title}</EmptyTitle>
                {text && <EmptyDescription>{text}</EmptyDescription>}
            </EmptyHeader>
        </Empty>
    );
}
