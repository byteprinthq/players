import { Button, Card, Dialog, Input } from '@pterodactyl/sdk';
import { useId, useState, type ReactNode } from 'react';
import type { Counted, Statistics as Numbers } from './api';
import { Thing } from './things';
import { length } from './when';
import { mark } from './mark';
import { useWords } from './words';

const FIRST = 5;
type Kind = 'ways' | 'broken' | 'used' | 'killed';
const kinds: Kind[] = ['ways', 'broken', 'used', 'killed'];

/** Numbers of the game about one person: what counts most on top, the long lists shortened until somebody wants all of them. */
export default function Statistics({ numbers, children }: { numbers: Numbers; children?: ReactNode }) {
    const { t, locale } = useWords();
    const [all, setAll] = useState<Kind | null>(null);
    const plain = (value: number) => value.toLocaleString(locale);
    const top: [string, string][] = [
        ...(numbers.played !== null ? [[t('played'), length(numbers.played, locale)] as [string, string]] : []),
        [t('kills'), plain(numbers.people)],
        [t('deaths'), plain(numbers.deaths)],
        // Without a death there is nothing to divide by; the game's players then take the number itself.
        [t('ratio'), (numbers.people / Math.max(1, numbers.deaths)).toLocaleString(locale, { maximumFractionDigits: 2 })],
        [t('monsters'), plain(numbers.monsters)],
        [t('walked'), far(numbers.metres, locale)],
        [t('mined'), plain(numbers.mined)],
        [t('jumps'), plain(numbers.jumps)],
    ];
    return (
        <Card className='plrs-part plrs-part-statistics'>
            <div className='plrs-part-top'>
                <h2 className='plrs-part-title'>{t('statistics')}</h2>
                {children}
            </div>
            <dl className='plrs-totals'>
                {top.map(([label, value]) => (
                    <div key={label}>
                        <dt>{label}</dt>
                        <dd>{value}</dd>
                    </div>
                ))}
            </dl>
            <div className='plrs-four'>
                {kinds.map((kind) => (
                    <section key={kind}>
                        <h3>{t(`list_${kind}`)}</h3>
                        {numbers[kind].length === 0 ? <p className='plrs-quiet'>{t('nothing')}</p> : <Lines kind={kind} lines={numbers[kind].slice(0, FIRST)} most={numbers[kind][0].count} />}
                        {numbers[kind].length > FIRST && <button type='button' className='plrs-more' onClick={() => setAll(kind)}>{t('show_all_of', { count: numbers[kind].length })}</button>}
                    </section>
                ))}
            </div>
            {all && <All kind={all} lines={numbers[all]} onClose={() => setAll(null)} />}
        </Card>
    );
}

const far = (metres: number, locale: string) => new Intl.NumberFormat(locale, { style: 'unit', unit: metres < 1000 ? 'meter' : 'kilometer', maximumFractionDigits: 1 }).format(metres < 1000 ? metres : metres / 1000);

/** The ways of the game that have a word here; a new one keeps the game's own. */
const ways = ['walk', 'sprint', 'crouch', 'swim', 'walk_under_water', 'walk_on_water', 'fall', 'climb', 'fly', 'aviate', 'boat', 'minecart', 'horse', 'pig', 'strider', 'happy_ghast', 'nautilus', 'dive'];

function useName(kind: Kind) {
    const { t } = useWords();
    return (one: Counted) => (kind === 'ways' ? (ways.includes(one.id) ? t(`way_by_${one.id}`) : one.id.replaceAll('_', ' ')) : (one.name ?? t('item_unknown', { id: one.id })));
}

function Lines({ kind, lines, most }: { kind: Kind; lines: Counted[]; most: number }) {
    const { locale } = useWords();
    const name = useName(kind);
    return (
        <ul className='plrs-counts'>
            {lines.map((one) => (
                <li key={one.id}>
                    {(kind === 'broken' || kind === 'used') && <Thing id={one.id} />}
                    <bdi>{name(one)}</bdi>
                    <span className='plrs-number'>{kind === 'ways' ? far(one.count, locale) : one.count.toLocaleString(locale)}</span>
                    <span className='plrs-count-bar' aria-hidden><span style={{ transform: `scaleX(${one.count / (most || 1)})` }} /></span>
                </li>
            ))}
        </ul>
    );
}

function All({ kind, lines, onClose }: { kind: Kind; lines: Counted[]; onClose: () => void }) {
    const { t, dir, locale } = useWords();
    const id = useId();
    const [search, setSearch] = useState('');
    const name = useName(kind);
    const wanted = search.trim().toLocaleLowerCase(locale);
    const found = wanted ? lines.filter((one) => name(one).toLocaleLowerCase(locale).includes(wanted) || one.id.includes(wanted.replaceAll(' ', '_'))) : lines;
    return (
        <Dialog open onClose={onClose} title={t(`list_${kind}`)}>
            <div ref={mark} className='plrs-ask' dir={dir}>
                {lines.length > 12 && (
                    <div className='plrs-field'>
                        <label htmlFor={id}>{t('find')}</label>
                        <Input id={id} value={search} maxLength={60} autoComplete='off' spellCheck={false} onChange={(event) => setSearch(event.currentTarget.value)} />
                    </div>
                )}
                <div className='plrs-all' tabIndex={0} role='region' aria-label={t(`list_${kind}`)}>
                    {found.length ? <Lines kind={kind} lines={found} most={lines[0].count} /> : <p className='plrs-quiet'>{t('none')}</p>}
                </div>
            </div>
            <Dialog.Footer>
                <Button.Text onClick={onClose}>{t('close')}</Button.Text>
            </Dialog.Footer>
        </Dialog>
    );
}
