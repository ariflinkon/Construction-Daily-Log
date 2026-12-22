import { type FormEvent, type ReactNode, useId, useState } from 'react';
import { Button } from '@/components/ui';
import { ApiError } from '@/lib/api';
import { useText } from '@/lib/i18n';
import { readNumber } from '@/lib/numbers';

export interface Option {
    value: string;
    label: string;
}

export interface Field {
    name: string;
    label: string;
    type?: 'text' | 'email' | 'tel' | 'number' | 'date' | 'select' | 'check' | 'textarea' | 'color';
    hint?: string;
    options?: Option[];
    /** Offered while typing. Anything else may be typed too. */
    suggestions?: Option[];
    optional?: boolean;
    max?: number;
    rows?: number;
    wide?: boolean;
    when?: (values: Values) => boolean;
}

export type Values = Record<string, any>;

export function FieldRow({ field, value, error, onChange }: { field: Field; value: any; error?: string; onChange: (value: any) => void }) {
    const id = useId();
    const { t } = useText();
    const type = field.type ?? 'text';
    const common = { id, 'aria-invalid': !!error, 'aria-describedby': error || field.hint ? `${id}-note` : undefined, className: 'field' };
    const note = (error || field.hint) && (
        <p id={`${id}-note`} className={`mt-1 text-sm ${error ? 'font-medium text-stop' : 'text-soft'}`}>
            {error ?? field.hint}
        </p>
    );
    if (type === 'check') {
        return (
            <div>
                <label className="flex min-h-11 cursor-pointer items-center gap-3">
                    <input
                        {...common}
                        type="checkbox"
                        className="size-5 shrink-0 accent-teal"
                        checked={!!value}
                        onChange={(event) => onChange(event.target.checked)}
                    />
                    <span className="font-medium">{field.label}</span>
                </label>
                {note}
            </div>
        );
    }

    return (
        <div>
            <label htmlFor={id} className="mb-1 block font-medium">
                {field.label}
                {field.optional && <span className="font-normal text-soft"> ({t('common.optional')})</span>}
            </label>
            {type === 'select' ? (
                <select {...common} value={value ?? ''} onChange={(event) => onChange(event.target.value)}>
                    {(field.optional || !value) && <option value="">{t('common.choose')}</option>}
                    {field.options?.map((option) => (
                        <option key={option.value} value={option.value}>
                            {option.label}
                        </option>
                    ))}
                </select>
            ) : type === 'textarea' ? (
                <textarea
                    {...common}
                    rows={field.rows ?? 3}
                    maxLength={field.max}
                    value={value ?? ''}
                    onChange={(event) => onChange(event.target.value)}
                />
            ) : (
                <input
                    {...common}
                    className={type === 'color' ? 'field w-24 p-1' : 'field'}
                    type={type === 'number' ? 'text' : type}
                    inputMode={type === 'number' ? 'decimal' : undefined}
                    maxLength={type === 'text' ? field.max : undefined}
                    list={field.suggestions && `${id}-list`}
                    value={value ?? ''}
                    required={!field.optional}
                    onChange={(event) => onChange(event.target.value)}
                />
            )}
            {field.suggestions && (
                <datalist id={`${id}-list`}>
                    {field.suggestions.map((option) => (
                        <option key={option.value} value={option.label} />
                    ))}
                </datalist>
            )}
            {note}
        </div>
    );
}

interface Props {
    fields: Field[];
    values?: Values;
    /** Sends the values. An ApiError it throws is shown at the fields it names. */
    onSend: (values: Values) => Promise<unknown>;
    submit?: string;
    look?: 'main' | 'danger' | 'plain';
    /** Clears the form after saving, for lists that people add to. */
    reset?: boolean;
    children?: ReactNode;
    columns?: boolean;
    disabled?: boolean;
}

/** Every form in the app: labelled fields, errors beside them, and one button that says what it does. */
export function Form({ fields, values = {}, onSend, submit, look = 'main', reset, children, columns, disabled }: Props) {
    const { t, locale, num } = useText();
    const fresh = (): Values =>
        Object.fromEntries(
            fields.map((field) => [
                field.name,
                field.type === 'number' && typeof values[field.name] === 'number'
                    ? num(values[field.name])
                    : (values[field.name] ?? (field.type === 'check' ? false : '')),
            ]),
        );
    const [data, setData] = useState(fresh);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [state, setState] = useState<'open' | 'sending' | 'saved'>('open');
    const shown = fields.filter((field) => field.when?.(data) ?? true);

    async function send(event: FormEvent) {
        event.preventDefault();
        const wrong: Record<string, string> = {};
        const out: Values = {};
        for (const field of shown) {
            const value = typeof data[field.name] === 'string' ? data[field.name].trim() : data[field.name];
            const read = field.type === 'number' ? readNumber(value) : value === '' ? null : value;
            if (Number.isNaN(read)) {
                wrong[field.name] = t('form.number');
            } else if (read === null && !field.optional) {
                wrong[field.name] = t('form.required');
            }
            out[field.name] = read;
        }
        setErrors(wrong);
        if (Object.keys(wrong).length > 0) {
            return;
        }
        setState('sending');
        try {
            await onSend(out);
            setState('saved');
            if (reset) {
                setData(fresh());
            }
        } catch (error) {
            if (!(error instanceof ApiError)) {
                throw error;
            }
            const named = Object.fromEntries(
                Object.entries(error.fields).map(([name, messages]) => [name.replace(/^data\./, ''), messages[0]]),
            );
            setErrors(Object.keys(named).length > 0 ? named : { '': error.text(locale) });
            setState('open');
        }
    }
    const loose = Object.entries(errors).filter(([name]) => !shown.some((field) => field.name === name));

    return (
        <form onSubmit={(event) => void send(event)} className="grid gap-4" noValidate>
            <div className={columns ? 'grid items-start gap-4 sm:grid-cols-2' : 'grid gap-4'}>
                {shown.map((field) => (
                    <div key={field.name} className={columns && (field.wide || field.type === 'textarea') ? 'sm:col-span-2' : ''}>
                        <FieldRow
                            field={field}
                            value={data[field.name]}
                            error={errors[field.name]}
                            onChange={(value) => {
                                setData((old) => ({ ...old, [field.name]: value }));
                                setState('open');
                            }}
                        />
                    </div>
                ))}
            </div>
            {children}
            {loose.map(([name, message]) => (
                <p key={name} role="alert" className="font-medium text-stop">
                    {message}
                </p>
            ))}
            <div className="flex items-center gap-3">
                <Button type="submit" look={look} disabled={disabled || state === 'sending'}>
                    {state === 'sending' ? t('common.saving') : (submit ?? t('common.save'))}
                </Button>
                {state === 'saved' && (
                    <span role="status" className="text-good">
                        {t('common.saved')}
                    </span>
                )}
            </div>
        </form>
    );
}
