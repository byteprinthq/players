import { Button, Card, Dialog, TextArea, toast } from '@pterodactyl/sdk';
import { useId, useState } from 'react';
import { useUuid, why } from './api';
import { forgetNote, useRecord, writeNote } from './other';
import { exactly } from './when';
import { useWords } from './words';

const known = ['kick', 'ban', 'unban', 'allow', 'disallow', 'op', 'deop', 'message', 'note'];

/** What was written down about somebody and what was done to them from this page. */
export default function Record({ who, name, id }: { who: string; name: string; id?: string }) {
    const { t, locale } = useWords();
    const uuid = useUuid();
    const { data } = useRecord(who);
    const field = useId();
    const [text, setText] = useState('');
    const [busy, setBusy] = useState(false);
    const [forget, setForget] = useState<number | null>(null);
    const run = async (work: () => Promise<void>) => {
        setBusy(true);
        try {
            await work();
        } catch (error) {
            toast.error(why(error, t));
        } finally {
            setBusy(false);
        }
    };
    if (!data) return null;

    return (
        <Card className='plrs-record'>
            <h2 className='plrs-record-title'>{t('o.record')}</h2>
            {data.can.note && (
                <form
                    className='plrs-note-form'
                    onSubmit={(event) => {
                        event.preventDefault();
                        if (text.trim() && !busy) void run(async () => { await writeNote(uuid, { who, name, id, text: text.trim() }); setText(''); });
                    }}
                >
                    <label htmlFor={field}>{t('o.note_label')}</label>
                    <TextArea id={field} rows={2} maxLength={500} value={text} onChange={(event) => setText(event.currentTarget.value.replace(/\n/g, ' '))} />
                    <div className='plrs-note-send'>
                        <span className='plrs-quiet'>{t('o.note_hint')}</span>
                        <Button type='submit' isSecondary disabled={!text.trim()} isLoading={busy}>{t('o.note_add')}</Button>
                    </div>
                </form>
            )}
            {data.history.length === 0 ? (
                <p className='plrs-quiet'>{t('o.record_none')}</p>
            ) : (
                <ol className='plrs-log'>
                    {data.history.map((one) => (
                        <li key={one.number} className='plrs-log-line'>
                            <p className='plrs-log-what'>
                                <strong>{t(`o.h_${known.includes(one.action) ? one.action : 'other'}`)}</strong>
                                {one.text && <bdi className='plrs-log-text'>{one.text}</bdi>}
                            </p>
                            <p className='plrs-quiet'>
                                <bdi>{exactly(one.at, locale)}</bdi>
                                {one.until ? <span>{t('o.until', { date: exactly(one.until, locale) })}</span> : null}
                                {one.by && <span>{t('o.by', { name: one.by })}</span>}
                            </p>
                            {one.action === 'note' && data.can.note && (
                                <button type='button' className='plrs-log-forget' onClick={() => setForget(one.number)}>{t('o.note_forget')}</button>
                            )}
                        </li>
                    ))}
                </ol>
            )}
            {forget !== null && (
                <Dialog open onClose={() => setForget(null)} title={t('o.note_forget_ask')}>
                    <div className='plrs-ask' />
                    <Dialog.Footer>
                        <Button.Text onClick={() => setForget(null)}>{t('cancel')}</Button.Text>
                        <Button color='red' isLoading={busy} onClick={() => void run(async () => { await forgetNote(uuid, forget); setForget(null); })}>{t('o.note_forget')}</Button>
                    </Dialog.Footer>
                </Dialog>
            )}
        </Card>
    );
}
