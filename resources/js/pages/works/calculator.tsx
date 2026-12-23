import { Head, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { ButtonLink, Notice, Section, Title } from '@/components/ui';
import { PlanTag } from '@/components/works';
import { barWeight, CFT_PER_M3, concrete, MIXES, readMix } from '@/lib/concrete';
import { useText } from '@/lib/i18n';
import { readNumber } from '@/lib/numbers';
import { to } from '@/lib/path';
import { query } from '@/lib/works';
import type { ProjectName, Shared } from '@/types';

/** Quick sums for concrete and bars. Nothing is kept; the bar schedule has its own book. */
export default function Calculator({ project }: { projects: ProjectName[]; project: string | null }) {
    const { t } = useText();
    const { parts } = usePage<Shared>().props.company!.access;

    return (
        <>
            <Head title={t('calculator.title')} />
            <Title note={t('calculator.note')}>{t('calculator.title')}</Title>
            {parts.calculator ? (
                <>
                    <Concrete />
                    <Bars project={project} />
                </>
            ) : (
                <Notice>
                    {t('works.not_in_plan')} <PlanTag plan="pro" />{' '}
                    <ButtonLink look="quiet" href={to('/plan')}>
                        {t('access.see_plan')}
                    </ButtonLink>
                </Notice>
            )}
        </>
    );
}

function Num({ label, value, onChange, hint }: { label: string; value: string; onChange: (value: string) => void; hint?: string }) {
    return (
        <label>
            <span className="mb-1 block font-medium">{label}</span>
            <input className="field" inputMode="decimal" value={value} onChange={(event) => onChange(event.target.value)} />
            {hint && <span className="mt-1 block text-sm text-soft">{hint}</span>}
        </label>
    );
}

/** What was typed as a number, or null while it is none. */
const read = (value: string): number | null => {
    const number = readNumber(value);

    return number === null || Number.isNaN(number) ? null : number;
};

function Concrete() {
    const { t, amount, num } = useText();
    const [form, setForm] = useState({
        unit: 'ft',
        length: '',
        width: '',
        height: '',
        count: '1',
        mix: MIXES[1],
        dry: '1.54',
        waste: '3',
        water: '0.5',
    });
    const set = (name: keyof typeof form) => (value: string) => setForm((old) => ({ ...old, [name]: value }));
    const [length, width, height, count, dry, waste, water] = [
        form.length,
        form.width,
        form.height,
        form.count,
        form.dry,
        form.waste,
        form.water,
    ].map(read);
    const mix = readMix(form.mix);
    const size = length && width && height && count ? length * width * height * count * (form.unit === 'm' ? CFT_PER_M3 : 1) : null;
    const need =
        size && mix && dry && water !== null
            ? concrete(size, { cement: mix[0], sand: mix[1], stone: mix[2], dry, waste: waste ?? 0, water })
            : null;

    return (
        <Section title={t('calculator.concrete')}>
            <div className="sheet grid gap-5 p-5 lg:grid-cols-[1fr_20rem]">
                <div className="grid grid-cols-2 items-start gap-4 sm:grid-cols-3">
                    <label>
                        <span className="mb-1 block font-medium">{t('calculator.unit')}</span>
                        <select className="field" value={form.unit} onChange={(event) => set('unit')(event.target.value)}>
                            <option value="ft">{t('calculator.feet')}</option>
                            <option value="m">{t('calculator.metres')}</option>
                        </select>
                    </label>
                    <Num label={t('calculator.length')} value={form.length} onChange={set('length')} />
                    <Num label={t('calculator.width')} value={form.width} onChange={set('width')} />
                    <Num label={t('calculator.height')} value={form.height} onChange={set('height')} />
                    <Num label={t('calculator.count')} value={form.count} onChange={set('count')} />
                    <label>
                        <span className="mb-1 block font-medium">{t('calculator.mix')}</span>
                        <select className="field" value={form.mix} onChange={(event) => set('mix')(event.target.value)}>
                            {MIXES.map((one) => (
                                <option key={one} value={one}>
                                    {num(one)}
                                </option>
                            ))}
                        </select>
                    </label>
                    <Num label={t('calculator.dry')} value={form.dry} onChange={set('dry')} />
                    <Num label={t('calculator.waste')} value={form.waste} onChange={set('waste')} />
                    <Num label={t('calculator.water_ratio')} value={form.water} onChange={set('water')} />
                </div>
                <output className="block rounded-xl bg-note-wash p-4">
                    {need && size ? (
                        <dl className="grid gap-2">
                            {(
                                [
                                    [
                                        t('calculator.volume'),
                                        `${amount(Number(size.toFixed(1)))} ${t('units.cft')} (${amount(need.m3)} ${t('units.m3')})`,
                                    ],
                                    [t('calculator.cement'), `${amount(need.bags)} ${t('units.bag')} (${amount(need.exact)})`],
                                    [t('calculator.sand'), `${amount(need.sand)} ${t('units.cft')}`],
                                    [t('calculator.stone'), `${amount(need.stone)} ${t('units.cft')}`],
                                    [t('calculator.water'), `${amount(need.water)} ${t('units.litre')}`],
                                ] as const
                            ).map(([label, value]) => (
                                <div key={label} className="flex justify-between gap-3">
                                    <dt className="text-soft">{label}</dt>
                                    <dd className="text-right font-semibold">{value}</dd>
                                </div>
                            ))}
                        </dl>
                    ) : (
                        <p className="text-soft">{t('calculator.fill')}</p>
                    )}
                </output>
                <p className="text-sm text-soft lg:col-span-2">{t('calculator.rule')}</p>
            </div>
        </Section>
    );
}

const DIAS = [8, 10, 12, 16, 20, 22, 25, 28, 32];

function Bars({ project }: { project: string | null }) {
    const { t, amount, num } = useText();
    const { parts } = usePage<Shared>().props.company!.access;
    const [form, setForm] = useState({ dia: '16', unit: 'ft', length: '', count: '1' });
    const set = (name: keyof typeof form) => (value: string) => setForm((old) => ({ ...old, [name]: value }));
    const [length, count] = [read(form.length), read(form.count)];
    const metres = length && count ? length * count * (form.unit === 'ft' ? 0.3048 : 1) : null;

    return (
        <Section
            title={t('calculator.bars')}
            actions={
                parts.rebar && (
                    <ButtonLink look="quiet" href={to(`/books/rebar${query({ project_id: project, new: '1' })}`)}>
                        {t('calculator.schedule')}
                    </ButtonLink>
                )
            }
        >
            <div className="sheet grid gap-5 p-5 lg:grid-cols-[1fr_20rem]">
                <div className="grid grid-cols-2 items-start gap-4">
                    <label>
                        <span className="mb-1 block font-medium">{t('calculator.dia')}</span>
                        <select className="field" value={form.dia} onChange={(event) => set('dia')(event.target.value)}>
                            {DIAS.map((dia) => (
                                <option key={dia} value={dia}>
                                    {num(dia)} mm
                                </option>
                            ))}
                        </select>
                    </label>
                    <label>
                        <span className="mb-1 block font-medium">{t('calculator.unit')}</span>
                        <select className="field" value={form.unit} onChange={(event) => set('unit')(event.target.value)}>
                            <option value="ft">{t('calculator.feet')}</option>
                            <option value="m">{t('calculator.metres')}</option>
                        </select>
                    </label>
                    <Num label={t('calculator.bar_length')} value={form.length} onChange={set('length')} />
                    <Num label={t('calculator.count')} value={form.count} onChange={set('count')} />
                </div>
                <output className="block rounded-xl bg-note-wash p-4">
                    {metres ? (
                        <p>
                            <strong className="font-display text-2xl">
                                {amount(Number(barWeight(Number(form.dia), metres).toFixed(2)))} {t('units.kg')}
                            </strong>
                            <span className="block text-soft">
                                {amount(Number(metres.toFixed(2)))} {t('units.m')}
                            </span>
                        </p>
                    ) : (
                        <p className="text-soft">{t('calculator.fill')}</p>
                    )}
                </output>
                <p className="text-sm text-soft lg:col-span-2">{t('calculator.bar_rule')}</p>
            </div>
        </Section>
    );
}
