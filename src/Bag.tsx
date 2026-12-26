import { Button, Card, Dialog, NumberInput, Tooltip } from '@pterodactyl/sdk';
import { useId, useRef, useState, type KeyboardEvent } from 'react';
import type { Action, Body, Card as About, Item } from './api';
import { Field, idOf, ItemField, useDo } from './Ask';
import { signOf, Thing } from './things';
import { mark } from './mark';
import { useWords } from './words';

/** How much wear a thing takes until it breaks, where the game's numbers are the same in every version. */
const lasts: Record<string, number> = { bow: 384, crossbow: 465, trident: 250, shield: 336, elytra: 432, fishing_rod: 64, flint_and_steel: 64, shears: 238, mace: 500, brush: 64, turtle_helmet: 275, carrot_on_a_stick: 25, warped_fungus_on_a_stick: 100 };
const tools: Record<string, number> = { wooden: 59, stone: 131, copper: 190, iron: 250, golden: 32, diamond: 1561, netherite: 2031 };
const armour: Record<string, number> = { leather: 5, copper: 11, chainmail: 15, iron: 15, golden: 7, diamond: 33, netherite: 37 };
const parts: Record<string, number> = { helmet: 11, chestplate: 16, leggings: 15, boots: 13 };
function most(id: string): number | undefined {
    const name = id.replace(/^minecraft:/, '');
    const [, of, kind] = /^([a-z]+)_([a-z]+)$/.exec(name) ?? [];
    return lasts[name] ?? (parts[kind] && armour[of] ? parts[kind] * armour[of] : /^(sword|pickaxe|axe|shovel|hoe|spear)$/.test(kind ?? '') ? tools[of] : undefined);
}

const range = (count: number, from = 0) => Array.from({ length: count }, (_, n) => n + from);
const worn = ['armor.head', 'armor.chest', 'armor.legs', 'armor.feet', 'weapon.offhand'];
const ghosts: Record<string, string> = { 'armor.head': 'iron_helmet', 'armor.chest': 'iron_chestplate', 'armor.legs': 'iron_leggings', 'armor.feet': 'iron_boots', 'weapon.offhand': 'shield' };
const parted = { 'armor.head': 'on_head', 'armor.chest': 'on_chest', 'armor.legs': 'on_legs', 'armor.feet': 'on_feet', 'weapon.offhand': 'on_offhand' } as Record<string, string>;

type Open = { at: string; item?: Item };

/** What somebody carries, laid out as in the game. */
export default function Bag({ about, body, why }: { about: About; body: Body; why: string | null }) {
    const { t } = useWords();
    const [open, setOpen] = useState<Open | null>(null);
    const [list, setList] = useState(false);
    const all = [...(body.worn ?? []), ...(body.hotbar ?? []), ...(body.pack ?? []), ...(body.ender ?? [])];
    const by = new Map(all.map((item) => [item.at, item]));
    // Mods add places the game's own grid does not have.
    const shown = new Set([...worn, ...range(36).map((n) => `container.${n}`), ...range(27).map((n) => `enderchest.${n}`)]);
    const more = all.filter((item) => !item.at || !shown.has(item.at));
    const has = (action: Action) => about.can.actions.includes(action);
    const field = (places: string[], label: string, name: string) => <Grid places={places} by={by} label={label} name={name} puts={why === null && has('put')} onOpen={setOpen} />;

    return (
        <Card className='plrs-part plrs-part-carries'>
            <div className='plrs-part-top'>
                <h2 className='plrs-part-title'>{t('carries')}</h2>
                <Button.Text onClick={() => setList(!list)}>{t(list ? 'as_grid' : 'as_list')}</Button.Text>
            </div>
            {list ? (
                <>
                    <List title={t('worn')} items={body.worn} onOpen={setOpen} />
                    <List title={t('hotbar')} items={body.hotbar} onOpen={setOpen} />
                    <List title={t('pack')} items={body.pack} onOpen={setOpen} />
                    <List title={t('ender')} items={body.ender} onOpen={setOpen} />
                </>
            ) : (
                <div className='plrs-bags' data-more={more.length > 0 || undefined}>
                    <div className='plrs-bag-worn'>
                        <h3>{t('worn')}</h3>
                        {field(worn, t('worn'), 'worn')}
                    </div>
                    <div className='plrs-bag'>
                        <h3>{t('pack')}</h3>
                        {field(range(27, 9).map((n) => `container.${n}`), t('pack'), 'pack')}
                        <h3>{t('hotbar')}</h3>
                        {field(range(9).map((n) => `container.${n}`), t('hotbar'), 'hotbar')}
                    </div>
                    <div className='plrs-bag'>
                        <h3>{t('ender')}</h3>
                        {field(range(27).map((n) => `enderchest.${n}`), t('ender'), 'ender')}
                    </div>
                    {more.length > 0 && <List title={t('elsewhere')} items={more} onOpen={setOpen} />}
                </div>
            )}
            {open && <Look open={open} about={about} why={why} onClose={() => setOpen(null)} />}
        </Card>
    );
}

/** One stop for the Tab key, and arrows inside, as in the game's own grid. */
function Grid({ places, by, label, name, puts, onOpen }: { places: string[]; by: Map<string | undefined, Item>; label: string; name: string; puts: boolean; onOpen: (open: Open) => void }) {
    const { t, dir } = useWords();
    const box = useRef<HTMLDivElement>(null);
    const [at, setAt] = useState(0);
    const move = (event: KeyboardEvent) => {
        const line = name === 'worn' ? 1 : 9;
        const wide = getComputedStyle(box.current!).gridTemplateColumns.split(' ').length;
        const side = dir === 'rtl' && name === 'worn' ? -1 : 1;
        const step = { ArrowRight: side, ArrowLeft: -side, ArrowDown: Math.min(wide, line === 1 ? wide : 9), ArrowUp: -Math.min(wide, line === 1 ? wide : 9), Home: -at, End: places.length - 1 - at }[event.key];
        if (step === undefined) return;
        event.preventDefault();
        const next = Math.min(places.length - 1, Math.max(0, at + step));
        setAt(next);
        (box.current?.children[next] as HTMLElement | undefined)?.focus();
    };
    return (
        // The game's grid reads from the left in every language.
        <div ref={box} className='plrs-grid' data-name={name} dir={name === 'worn' ? undefined : 'ltr'} role='group' aria-label={label} onKeyDown={move}>
            {places.map((place, n) => {
                const item = by.get(place);
                const spoken = parted[place] ? t(parted[place]) : t('slot', { number: n + 1 });
                const common = { className: 'plrs-slot', 'data-at': place, tabIndex: n === at ? 0 : -1, onFocus: () => setAt(n) };
                if (!item) {
                    return (
                        <button key={place} type='button' {...common} data-empty aria-disabled={!puts} aria-label={`${spoken}: ${t(puts ? 'slot_put' : 'slot_empty')}`} onClick={() => puts && onOpen({ at: place })}>
                            {ghosts[place] && <Thing id={ghosts[place]} />}
                        </button>
                    );
                }
                return (
                    <Tooltip key={place} content={<Facts item={item} />} placement='top' delay={120}>
                        <button type='button' {...common} aria-label={`${spoken}: ${item.called ?? item.name ?? item.id}, ${item.count}`} onClick={() => onOpen({ at: place, item })}>
                            <Thing id={item.id} />
                            {signOf(item.id).sign === 'unknown' && <span className='plrs-slot-name'>{item.name ?? item.id}</span>}
                            {item.enchantments && <span className='plrs-slot-magic' aria-hidden />}
                            {item.count > 1 && <span className='plrs-slot-count' aria-hidden>{item.count}</span>}
                            <Wear item={item} />
                        </button>
                    </Tooltip>
                );
            })}
        </div>
    );
}

function Wear({ item }: { item: Item }) {
    const whole = most(item.id);
    if (!item.damage || !whole) return null;
    const left = Math.min(1, Math.max(0.03, 1 - item.damage / whole));
    return (
        <span className='plrs-slot-wear' data-tone={left > 0.5 ? 'good' : left > 0.2 ? 'some' : 'bad'} aria-hidden>
            <span style={{ transform: `scaleX(${left})` }} />
        </span>
    );
}

/** Everything known about a thing. In the tooltip and, for fingers, in the box that opens. */
function Facts({ item, bare }: { item: Item; bare?: boolean }) {
    const { t, locale, dir } = useWords();
    const named = (one: Item) => one.name ?? t('item_unknown', { id: one.id });
    const whole = most(item.id);
    return (
        <div className='plrs-thing-facts' dir={dir}>
            {!bare && <strong><bdi>{item.called ?? named(item)}</bdi></strong>}
            {item.called && <span><bdi>{named(item)}</bdi></span>}
            <span>{t('how_many', { count: item.count.toLocaleString(locale) })}</span>
            {item.enchantments?.map((one) => (
                <span key={one.id}><bdi>{one.name ?? t('enchantment_unknown', { id: one.id })} {one.level}</bdi></span>
            ))}
            {item.damage ? <span>{whole ? t('left_of', { left: Math.max(0, whole - item.damage).toLocaleString(locale), most: whole.toLocaleString(locale) }) : t('used', { count: item.damage.toLocaleString(locale) })}</span> : null}
            {item.inside && item.inside.length > 0 && (
                <span>
                    {t('inside', { count: item.inside.length })}
                    {!bare && <bdi>: {item.inside.slice(0, 4).map((one) => one.called ?? named(one)).join(', ')}{item.inside.length > 4 ? ' …' : ''}</bdi>}
                </span>
            )}
            {!bare && <small dir='ltr'>{item.id}</small>}
        </div>
    );
}

function List({ title, items = [], onOpen }: { title: string; items?: Item[]; onOpen: (open: Open) => void }) {
    const { t, locale } = useWords();
    return (
        <section className='plrs-things'>
            <h3>{title}</h3>
            {items.length === 0 ? (
                <p className='plrs-quiet'>{t('nothing')}</p>
            ) : (
                <ul>
                    {items.map((item, n) => (
                        <li key={item.at ?? n}>
                            <button type='button' className='plrs-tile' onClick={() => onOpen({ at: item.at ?? '', item })}>
                                <Thing id={item.id} />
                                <span className='plrs-tile-text'>
                                    <bdi className='plrs-tile-name'>{item.called ?? item.name ?? t('item_unknown', { id: item.id })}</bdi>
                                    <small>{[item.on && t(`on_${item.on}`), item.enchantments && t('enchanted'), item.inside?.length ? t('inside', { count: item.inside.length }) : ''].filter(Boolean).join(', ')}</small>
                                </span>
                                {item.count > 1 && <span className='plrs-tile-count'>{item.count.toLocaleString(locale)}</span>}
                            </button>
                        </li>
                    ))}
                </ul>
            )}
        </section>
    );
}

/** One place: what lies there, and what can be done with it. */
function Look({ open: { at, item }, about, why, onClose }: { open: Open; about: About; why: string | null; onClose: () => void }) {
    const { t, dir, locale } = useWords();
    const { doing, busy } = useDo();
    const form = useId();
    const [sure, setSure] = useState(false);
    const [typed, setTyped] = useState('');
    const [count, setCount] = useState<number | null>(item?.count ?? 1);
    const [problem, setProblem] = useState('');
    const name = about.person.name ?? '';
    const has = (action: Action) => why === null && at !== '' && about.can.actions.includes(action);
    // Older versions can only put a new one there, which would lose what makes this one special.
    const plain = about.desk.counts || !item || !(item.called || item.enchantments || item.damage || item.inside);
    const run = async (action: 'take' | 'amount' | 'put') => {
        setProblem('');
        const about = { action, name, slot: at, mark: item?.mark, ...(action === 'take' ? {} : { count: count ?? 1 }), ...(action === 'put' ? { item: idOf(typed) } : {}) };
        if (await doing(about, setProblem)) onClose();
    };
    const can = item ? has('take') || has('amount') : has('put');
    const title = sure ? t('ask_take', { item: item?.called ?? item?.name ?? '' }) : item ? <span className='plrs-look-title'><Thing id={item.id} size={28} /><bdi>{item.called ?? item.name ?? t('item_unknown', { id: item.id })}</bdi></span> : t('ask_put');

    return (
        <Dialog open onClose={onClose} preventExternalClose={busy} title={title} description={sure ? t('ask_take_text') : item ? undefined : t('ask_put_text')}>
            <form
                id={form}
                ref={mark}
                className='plrs-ask'
                dir={dir}
                onSubmit={(event) => {
                    event.preventDefault();
                    if (!busy) void run(sure ? 'take' : item ? 'amount' : 'put');
                }}
            >
                {item && !sure && (
                    <>
                        <Facts item={item} bare />
                        <code className='plrs-id' dir='ltr'>{item.id}</code>
                        {item.inside && item.inside.length > 0 && (
                            <ul className='plrs-inside'>
                                {item.inside.map((one, n) => (
                                    <li key={n}>
                                        <Thing id={one.id} />
                                        <bdi>{one.called ?? one.name ?? one.id}</bdi>
                                        <span className='plrs-number'>{one.count.toLocaleString(locale)}</span>
                                    </li>
                                ))}
                            </ul>
                        )}
                        {has('amount') && (plain ? <Field label={t('count')}>{(id) => <NumberInput id={id} value={count} min={1} max={99} onValueChange={(value) => { setCount(value); setProblem(''); }} />}</Field> : <p className='plrs-quiet'>{t('stop.special')}</p>)}
                    </>
                )}
                {!item && (
                    <div className='plrs-give'>
                        <ItemField value={typed} onChange={(value) => { setTyped(value); setProblem(''); }} />
                        <Field label={t('count')}>{(id) => <NumberInput id={id} value={count} min={1} max={64} onValueChange={(value) => { setCount(value); setProblem(''); }} />}</Field>
                    </div>
                )}
                {!can && <p className='plrs-quiet'>{why ?? t('only_look')}</p>}
                {problem && <p className='plrs-wrong' role='alert'>{problem}</p>}
            </form>
            <Dialog.Footer>
                {item && !sure && has('take') && <Button.Danger isSecondary className='plrs-first' disabled={busy} onClick={() => { setSure(true); setProblem(''); }}>{t('do_take')}</Button.Danger>}
                <Button.Text onClick={sure ? () => { setSure(false); setProblem(''); } : onClose} disabled={busy}>{t(can ? 'cancel' : 'close')}</Button.Text>
                {sure ? (
                    <Button type='submit' form={form} color='red' isLoading={busy}>{t('do_take')}</Button>
                ) : item ? (
                    has('amount') && plain && <Button type='submit' form={form} disabled={count === null || count === item.count} isLoading={busy}>{t('do_amount')}</Button>
                ) : (
                    has('put') && <Button type='submit' form={form} disabled={typed.trim() === '' || count === null} isLoading={busy}>{t('do_put')}</Button>
                )}
            </Dialog.Footer>
        </Dialog>
    );
}
