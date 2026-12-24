import { Button, Dialog, Input, NumberInput, Select, TextArea, toast } from '@pterodactyl/sdk';
import { useId, useState, type KeyboardEvent, type ReactNode } from 'react';
import { act, useUuid, why, type Action, type Can, type Doing, type Known } from './api';
import { exactly } from './when';
import { useWords } from './words';

/** Sends one thing to the server and says how it went, in the server's own words when it has some. */
export function useDo() {
    const uuid = useUuid();
    const { t } = useWords();
    const [busy, setBusy] = useState(false);
    /** With "inside" a problem is said where the question is, not in a corner that empties itself. */
    const doing = async (what: Doing, inside?: (problem: string) => void): Promise<boolean> => {
        setBusy(true);
        try {
            const done = await act(uuid, what);
            const said = done.said ? { description: `\u2068${done.said}\u2069` } : undefined;
            if (done.ok === false && inside) inside(done.said ? `${t('refused')}: ${said?.description}` : t('refused'));
            else if (done.ok === false) toast.error(t('refused'), { ...said, duration: 10_000 });
            else if (done.ok === null) toast.info(t(done.how === 'file' ? 'meanwhile' : 'sent'), { description: t(done.how === 'file' ? 'meanwhile_text' : 'sent_text') });
            else toast.success(done.how === 'file' ? t('written') : t('done'), said);
            return done.ok !== false;
        } catch (error) {
            if (inside) inside(why(error, t));
            else toast.error(why(error, t), { duration: 10_000 });
            return false;
        } finally {
            setBusy(false);
        }
    };
    return { doing, busy };
}

export type Question =
    | { action: 'add'; known: Known }
    | { action: Exclude<Action, 'whitelist' | 'heal' | 'feed' | 'spawn' | 'allow' | 'disallow' | 'unban'>; name: string; id?: string; game: 'java' | 'bedrock'; state: string; level: number; names: string[] };

const lengths: [number, 'hour' | 'day' | 'week', number][] = [[1, 'hour', 1], [6, 'hour', 1], [1, 'day', 24], [3, 'day', 24], [1, 'week', 168], [30, 'day', 24], [90, 'day', 24]];

/** A short list to choose from while typing. Any other id works as well. */
const things = 'diamond,iron_ingot,gold_ingot,emerald,netherite_ingot,coal,redstone,lapis_lazuli,oak_log,oak_planks,cobblestone,stone,dirt,glass,torch,lantern,chest,crafting_table,furnace,white_bed,bread,cooked_beef,golden_carrot,golden_apple,apple,arrow,bow,crossbow,shield,elytra,firework_rocket,ender_pearl,experience_bottle,name_tag,lead,saddle,water_bucket,bucket,diamond_sword,diamond_pickaxe,diamond_axe,diamond_shovel,iron_pickaxe,iron_sword,diamond_helmet,diamond_chestplate,diamond_leggings,diamond_boots,oak_boat,rail,powered_rail,minecart,shulker_box,book,writable_book,compass,clock,map'.split(',');

export function Ask({ question, onClose }: { question: Question; onClose: () => void }) {
    const { t, dir, locale } = useWords();
    const { doing, busy } = useDo();
    const field = useId();
    const adding = question.action === 'add';
    const game = adding ? question.known.game : question.game;
    const off = (adding ? question.known.state : question.state) === 'offline';
    const usual = adding ? question.known.level : question.level;
    const can: Can | null = adding ? question.known.can : null;
    const kinds = can ? ([can.actions.includes('allow') && 'allow', can.actions.includes('op') && 'op', can.actions.includes('ban') && game === 'java' && 'ban'].filter(Boolean) as ('allow' | 'op' | 'ban')[]) : [];
    const [kind, setKind] = useState(kinds[0] ?? 'allow');
    const action: Action = question.action === 'add' ? kind : question.action;
    const [name, setName] = useState('');
    const [text, setText] = useState('');
    const [hours, setHours] = useState(0);
    const [problem, setProblem] = useState('');
    const change = <T,>(set: (value: T) => void) => (value: T) => {
        set(value);
        setProblem('');
    };
    const [level, setLevel] = useState(usual);
    const [mode, setMode] = useState('survival');
    const others = adding ? [] : question.names.filter((one) => one !== question.name);
    const [other, setOther] = useState(others[0] ?? '');
    const [item, setItem] = useState('');
    const [count, setCount] = useState<number | null>(1);
    const who = adding ? name.trim() : question.name;
    const danger = action === 'ban' || action === 'kick' || action === 'clear' || action === 'deop';
    const ready = who !== '' && (action !== 'message' || text.trim() !== '') && (action !== 'to' || other !== '') && (action !== 'give' || (item.trim() !== '' && count !== null));

    const send = async () => {
        const about: Doing = { action, name: who, id: adding ? undefined : question.id };
        if (action === 'message' || action === 'kick' || action === 'ban') about.text = text.trim() || undefined;
        if (action === 'ban' && hours) about.hours = hours;
        if (action === 'op') about.level = level;
        if (action === 'mode') about.mode = mode;
        if (action === 'to') about.other = other;
        if (action === 'give') Object.assign(about, { item: item.trim().toLowerCase().replace(/ +/g, '_'), count: count ?? 1 });
        setProblem('');
        if (await doing(about, setProblem)) onClose();
    };

    // The game knows no second line, so Enter sends, as in its own chat.
    const enter = (event: KeyboardEvent<HTMLTextAreaElement>) => {
        if (event.key !== 'Enter' || event.nativeEvent.isComposing) return;
        event.preventDefault();
        event.currentTarget.form?.requestSubmit();
    };

    return (
        <Dialog open onClose={onClose} preventExternalClose={busy} title={adding ? t('add_title') : <>{t(`ask_${action}`, { name: `\u2068${who}\u2069` })}</>} description={adding ? undefined : t(`ask_${action}_text`)}>
            <form
                id={field}
                className='plrs-ask'
                dir={dir}
                onSubmit={(event) => {
                    event.preventDefault();
                    if (ready && !busy) void send();
                }}
            >
                {adding && (
                    <>
                        <Field label={t('name')} problem={problem} note={game === 'bedrock' ? t('name_bedrock') : off ? t('name_off') : t('name_note')}>
                            {(id, note) => <Input id={id} aria-describedby={note} value={name} maxLength={32} autoComplete='off' spellCheck={false} dir='auto' aria-invalid={problem !== ''} onChange={(event) => change(setName)(event.currentTarget.value)} />}
                        </Field>
                        <fieldset className='plrs-choice'>
                            <legend>{t('add_what')}</legend>
                            {kinds.map((one) => (
                                <label key={one} className='plrs-option'>
                                    <input type='radio' name={`${field}-kind`} checked={kind === one} onChange={() => change(setKind)(one)} />
                                    <span>
                                        <strong>{t(`add_${one}`)}</strong>
                                        <small>{t(`add_${one}_text`)}</small>
                                    </span>
                                </label>
                            ))}
                        </fieldset>
                    </>
                )}
                {(action === 'message' || action === 'kick' || action === 'ban') && (
                    <Field label={action === 'message' ? t('text') : t('reason')} note={action === 'message' ? undefined : t('reason_note')}>
                        {(id, note) => <TextArea id={id} aria-describedby={note} rows={2} maxLength={200} value={text} onKeyDown={enter} onChange={(event) => change(setText)(event.currentTarget.value.replace(/\n/g, ' '))} />}
                    </Field>
                )}
                {action === 'ban' && (
                    <Field label={t('length')} note={hours ? t('length_note', { date: exactly(Date.now() / 1000 + hours * 3600, locale) }) : undefined}>
                        {(id) => <Select id={id} value={hours} onChange={(value) => setHours(Number(value))} options={[{ value: 0, label: t('forever') }, ...lengths.map(([count, unit, each]) => ({ value: count * each, label: new Intl.NumberFormat(locale, { style: 'unit', unit, unitDisplay: 'long' }).format(count) }))]} />}
                    </Field>
                )}
                {action === 'op' && game === 'java' && (
                    <Field label={t('level')} note={off ? undefined : t('level_running', { level: usual })}>
                        {(id) => <Select id={id} value={level} disabled={!off} onChange={(value) => setLevel(Number(value))} options={[1, 2, 3, 4].map((one) => ({ value: one, label: t(`level_${one}`) }))} />}
                    </Field>
                )}
                {action === 'mode' && (
                    <Field label={t('mode')}>{(id) => <Select id={id} value={mode} onChange={(value) => setMode(String(value))} options={['survival', 'creative', 'adventure', 'spectator'].map((one) => ({ value: one, label: t(`mode_${one}`) }))} />}</Field>
                )}
                {action === 'to' &&
                    (others.length ? (
                        <Field label={t('other')}>{(id) => <Select id={id} value={other} onChange={(value) => setOther(String(value))} options={others.map((one) => ({ value: one, label: one }))} />}</Field>
                    ) : (
                        <p className='plrs-quiet'>{t('other_none')}</p>
                    ))}
                {action === 'give' && (
                    <div className='plrs-give'>
                        <Field label={t('item')} note={t('item_note')}>
                            {(id, note) => (
                                <>
                                    <Input id={id} aria-describedby={note} list={`${field}-things`} value={item} maxLength={120} autoComplete='off' spellCheck={false} dir='ltr' onChange={(event) => change(setItem)(event.currentTarget.value)} />
                                    <datalist id={`${field}-things`}>
                                        {things.map((one) => (
                                            <option key={one} value={one} />
                                        ))}
                                    </datalist>
                                </>
                            )}
                        </Field>
                        <Field label={t('count')}>{(id) => <NumberInput id={id} value={count} min={1} max={6400} onValueChange={setCount} />}</Field>
                    </div>
                )}
                {off && (action === 'ban' || action === 'op' || action === 'deop' || action === 'allow') && <p className='plrs-quiet'>{t('next_start')}</p>}
                {problem && !adding && <p className='plrs-wrong' role='alert'>{problem}</p>}
            </form>
            <Dialog.Footer>
                <Button.Text onClick={onClose} disabled={busy}>
                    {t('cancel')}
                </Button.Text>
                <Button type='submit' form={field} color={danger ? 'red' : undefined} disabled={!ready} isLoading={busy}>
                    {t(`do_${action}`)}
                </Button>
            </Dialog.Footer>
        </Dialog>
    );
}

function Field({ label, note, problem, children }: { label: string; note?: string; problem?: string; children: (id: string, note?: string) => ReactNode }) {
    const id = useId();
    return (
        <div className='plrs-field'>
            <label htmlFor={id}>{label}</label>
            {children(id, note ? `${id}-note` : undefined)}
            {problem && <p className='plrs-wrong' role='alert'>{problem}</p>}
            {note && <small id={`${id}-note`}>{note}</small>}
        </div>
    );
}
