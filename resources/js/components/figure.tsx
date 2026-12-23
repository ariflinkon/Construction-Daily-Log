import { Link } from '@inertiajs/react';
import { CircleAlert, CircleCheck, TriangleAlert } from 'lucide-react';
import { type KeyboardEvent, type PointerEvent, useEffect, useId, useRef, useState } from 'react';
import { type Texts, useText } from '@/lib/i18n';
import { to } from '@/lib/path';
import { type Chart, type Figure, type FigureTable, type FigureTone, isMoney, isNumber, show } from '@/lib/works';

const inks = { good: 'text-good', warn: 'text-gap', bad: 'text-stop' };
const signs = { good: CircleCheck, warn: TriangleAlert, bad: CircleAlert };

function Sign({ tone }: { tone: FigureTone }) {
    if (tone === null) {
        return null;
    }
    const Icon = signs[tone];

    return <Icon className={`size-4 shrink-0 ${inks[tone]}`} aria-hidden />;
}

/** Links of the server start at the root of the site, so they already have the folder of the app. */
const inside = (href: string): string => (href.startsWith(to('/')) ? href : to(href));

export function Cards({ cards, words }: { cards: Figure['cards']; words?: Figure['words'] }) {
    const text = useText();
    if (cards.length === 0) {
        return null;
    }

    return (
        <ul className="mb-6 grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-4">
            {cards.map((card, n) => {
                const body = (
                    <>
                        <span className="flex items-start gap-1.5 text-sm text-soft">
                            <span className="min-w-0 flex-1">{card.label}</span>
                            <Sign tone={card.tone} />
                        </span>
                        <strong
                            className={`mt-1 block font-display text-xl leading-tight font-semibold wrap-anywhere sm:text-2xl ${card.tone ? inks[card.tone] : ''}`}
                        >
                            {isMoney(card.type) && card.value !== null && <span className="mr-0.5 text-[0.75em] font-medium">৳</span>}
                            {/^\d+\/\d+$/.test(String(card.value))
                                ? text.num(String(card.value))
                                : show(text, card.type, card.value, { words: words?.pick })}
                        </strong>
                    </>
                );

                return (
                    <li key={n} className="sheet">
                        {card.href ? (
                            <Link
                                href={inside(card.href)}
                                className="block h-full rounded-[inherit] px-4 py-3 transition-colors hover:bg-sunk"
                            >
                                {body}
                            </Link>
                        ) : (
                            <div className="px-4 py-3">{body}</div>
                        )}
                    </li>
                );
            })}
        </ul>
    );
}

/** A round top for the scale, and the lines below it. */
export function scale(low: number, high: number): number[] {
    const span = Math.max(high, 0) - Math.min(low, 0) || 1;
    const rough = span / 4;
    const power = 10 ** Math.floor(Math.log10(rough));
    const step = [1, 2, 2.5, 5, 10].map((times) => times * power).find((size) => size >= rough)!;
    const ticks: number[] = [];
    for (let at = Math.floor(Math.min(low, 0) / step); at <= Math.ceil(Math.max(high, 0) / step); at++) {
        ticks.push(Number((at * step).toPrecision(12)));
    }

    return ticks;
}

/** Large sums the way people here say them: 2.5 lakh, 1.2 crore. */
export function short(text: Texts, value: number, unit: string | null): string {
    const size = Math.abs(value);
    const [part, word] =
        unit === 'percent'
            ? [value, '%']
            : size >= 1e7
              ? [value / 1e7, ` ${text.t('chart.crore')}`]
              : size >= 1e5
                ? [value / 1e5, ` ${text.t('chart.lakh')}`]
                : [value, ''];

    return `${text.amount(Number(part.toFixed(part % 1 === 0 ? 0 : 1)))}${word}`;
}

const H = 240;
const PAD = { left: 70, right: 14, top: 12, bottom: 30 };

export function ChartView({ chart }: { chart: Chart }) {
    const text = useText();
    const id = useId();
    const [at, setAt] = useState<number | null>(null);
    // Drawn at its real width, so that its words keep their size on a phone.
    const [W, setW] = useState(640);
    const box = useRef<HTMLDivElement>(null);
    useEffect(() => {
        const watcher = new ResizeObserver(([entry]) => setW(Math.max(240, Math.round(entry.contentRect.width))));
        if (box.current) {
            watcher.observe(box.current);
        }

        return () => watcher.disconnect();
    }, []);
    const all = chart.series.flatMap((series) => series.values).filter((value): value is number => value !== null);
    if (all.every((value) => value === 0)) {
        return (
            <figure className="sheet p-4">
                <figcaption className="font-display font-semibold">{chart.title}</figcaption>
                <p className="py-8 text-center text-soft">{text.t('chart.nothing')}</p>
            </figure>
        );
    }
    const type = chart.unit ?? 'money';
    const day = /^\d{4}-\d{2}-\d{2}$/;
    const month = /^\d{4}-\d{2}$/;
    const name = (label: string): string => (day.test(label) ? text.day(label) : month.test(label) ? text.month(`${label}-15`) : label);
    const brief = (label: string): string => {
        const full = month.test(label)
            ? text.month(`${label}-15`).split(' ')[0]
            : day.test(label)
              ? text.date(label).split(' ').slice(0, 2).join(' ')
              : name(label);

        return full.length > 14 ? `${full.slice(0, 13)}…` : full;
    };
    const count = chart.labels.length;
    // Names of things need room to be read, so those bars lie down.
    const lying = chart.type === 'bar' && !chart.labels.some((label) => day.test(label) || month.test(label));
    const tip = at !== null && (
        <div role="status" className="mt-2 flex min-h-7 flex-wrap gap-x-4 gap-y-1 text-sm">
            <strong>{name(chart.labels[at])}</strong>
            {chart.series.map((series, n) => (
                <span key={n} className="inline-flex items-center gap-1.5">
                    <i aria-hidden className="size-2.5 rounded-xs" style={{ background: `var(--chart-${n + 1})` }} />
                    {series.label}: {show(text, type, series.values[at])}
                </span>
            ))}
        </div>
    );
    const legend = chart.series.length > 1 && (
        <ul className="flex flex-wrap gap-x-4 text-sm text-soft">
            {chart.series.map((series, n) => (
                <li key={n} className="inline-flex items-center gap-1.5">
                    <i aria-hidden className="size-2.5 rounded-xs" style={{ background: `var(--chart-${n + 1})` }} />
                    {series.label}
                </li>
            ))}
        </ul>
    );
    const numbers = (
        <details className="mt-2 text-sm">
            <summary className="link inline-flex min-h-11 cursor-pointer items-center">{text.t('chart.numbers')}</summary>
            <div className="max-h-72 overflow-auto" tabIndex={0} role="group" aria-label={chart.title}>
                <table className="w-full text-left">
                    <thead>
                        <tr>
                            <th scope="col" className="py-1 pr-4" />
                            {chart.series.map((series, n) => (
                                <th key={n} scope="col" className="py-1 pr-2 text-right font-semibold">
                                    {series.label}
                                </th>
                            ))}
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-line">
                        {chart.labels.map((label, n) => (
                            <tr key={n}>
                                <th scope="row" className="py-1 pr-4 font-normal">
                                    {name(label)}
                                </th>
                                {chart.series.map((series, s) => (
                                    <td key={s} className="py-1 pr-2 text-right">
                                        {show(text, type, series.values[n])}
                                    </td>
                                ))}
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
        </details>
    );
    const head = (
        <figcaption className="mb-2 flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1">
            <span className="font-display font-semibold">{chart.title}</span>
            {legend}
        </figcaption>
    );

    if (lying) {
        const most = Math.max(...all.map(Math.abs));

        return (
            <figure className="sheet p-4" aria-label={chart.title}>
                {head}
                <ul className="grid gap-3">
                    {chart.labels.map((label, n) => (
                        <li key={n}>
                            <span className="text-sm">{label}</span>
                            {chart.series.map((series, s) => {
                                const value = series.values[n];

                                return (
                                    <span key={s} className="mt-0.5 flex items-center gap-2">
                                        <span className="h-3 flex-1">
                                            <span
                                                aria-hidden
                                                className="block h-full min-w-0.5 rounded-r-sm"
                                                style={{
                                                    width: `${(Math.abs(value ?? 0) / most) * 100}%`,
                                                    background: `var(--chart-${s + 1})`,
                                                }}
                                            />
                                        </span>
                                        <span className="w-28 shrink-0 text-right text-sm">
                                            {chart.series.length > 1 && <span className="sr-only">{series.label}: </span>}
                                            {show(text, type, value)}
                                        </span>
                                    </span>
                                );
                            })}
                        </li>
                    ))}
                </ul>
            </figure>
        );
    }

    const ticks = scale(Math.min(...all), Math.max(...all));
    const [low, high] = [ticks[0], ticks[ticks.length - 1]];
    const y = (value: number) => PAD.top + ((high - value) / (high - low)) * (H - PAD.top - PAD.bottom);
    const band = (W - PAD.left - PAD.right) / count;
    const line = chart.type === 'line';
    const x = (n: number) => (line && count > 1 ? PAD.left + (n / (count - 1)) * (W - PAD.left - PAD.right) : PAD.left + band * (n + 0.5));
    const every = Math.ceil(count / Math.max(2, Math.floor((W - PAD.left) / 84)));
    const width = Math.min(24, (band * 0.72 - 2 * (chart.series.length - 1)) / chart.series.length);
    const find = (event: PointerEvent<SVGSVGElement>) => {
        const box = event.currentTarget.getBoundingClientRect();
        const spot = ((event.clientX - box.left) / box.width) * W;
        const n = line ? Math.round(((spot - PAD.left) / (W - PAD.left - PAD.right)) * (count - 1)) : Math.floor((spot - PAD.left) / band);
        setAt(Math.max(0, Math.min(count - 1, n)));
    };
    const step = (event: KeyboardEvent) => {
        const by = { ArrowLeft: -1, ArrowRight: 1 }[event.key];
        if (by) {
            event.preventDefault();
            setAt((old) => Math.max(0, Math.min(count - 1, (old ?? (by > 0 ? -1 : count)) + by)));
        }
    };

    return (
        <figure className="sheet p-4">
            {head}
            <div ref={box}>
                <svg
                    viewBox={`0 0 ${W} ${H}`}
                    role="img"
                    aria-labelledby={id}
                    tabIndex={0}
                    className="block w-full touch-pan-y"
                    onPointerMove={find}
                    onPointerDown={find}
                    onPointerLeave={() => setAt(null)}
                    onKeyDown={step}
                    onBlur={() => setAt(null)}
                >
                    <title id={id}>{`${chart.title}. ${chart.series.map((series) => series.label).join(', ')}`}</title>
                    {ticks.map((tick) => (
                        <g key={tick}>
                            <line
                                x1={PAD.left}
                                x2={W - PAD.right}
                                y1={y(tick)}
                                y2={y(tick)}
                                stroke={tick === 0 ? 'var(--edge)' : 'var(--line)'}
                                strokeWidth={1}
                            />
                            <text x={PAD.left - 8} y={y(tick) + 4} textAnchor="end" fontSize={12} fill="var(--soft)">
                                {short(text, tick, chart.unit)}
                            </text>
                        </g>
                    ))}
                    {chart.labels.map(
                        (label, n) =>
                            n % every === 0 && (
                                <text
                                    key={n}
                                    x={x(n)}
                                    y={H - 8}
                                    textAnchor={line && n === 0 ? 'start' : 'middle'}
                                    fontSize={12}
                                    fill="var(--soft)"
                                >
                                    {brief(label)}
                                </text>
                            ),
                    )}
                    {line && at !== null && (
                        <line x1={x(at)} x2={x(at)} y1={PAD.top} y2={H - PAD.bottom} stroke="var(--edge)" strokeWidth={1} />
                    )}
                    {chart.series.map((series, s) =>
                        line ? (
                            <g key={s}>
                                <path
                                    fill="none"
                                    stroke={`var(--chart-${s + 1})`}
                                    strokeWidth={2.25}
                                    strokeLinejoin="round"
                                    strokeLinecap="round"
                                    strokeDasharray={s === 1 ? '6 5' : undefined}
                                    d={series.values
                                        .map((value, n) =>
                                            value === null
                                                ? ''
                                                : `${n === 0 || series.values[n - 1] === null ? 'M' : 'L'}${x(n).toFixed(1)} ${y(value).toFixed(1)}`,
                                        )
                                        .join('')}
                                />
                                {at !== null && series.values[at] !== null && (
                                    <circle
                                        cx={x(at)}
                                        cy={y(series.values[at]!)}
                                        r={5}
                                        fill={`var(--chart-${s + 1})`}
                                        stroke="var(--sheet)"
                                        strokeWidth={2}
                                    />
                                )}
                            </g>
                        ) : (
                            series.values.map((value, n) => {
                                if (!value) {
                                    return null;
                                }
                                const left = x(n) - (chart.series.length * width + 2 * (chart.series.length - 1)) / 2 + s * (width + 2);
                                const [top, bottom] = [Math.min(y(value), y(0)), Math.max(y(value), y(0))];
                                const round = Math.min(4, width / 2, bottom - top);

                                return (
                                    <path
                                        key={`${s}-${n}`}
                                        fill={`var(--chart-${s + 1})`}
                                        opacity={at === null || at === n ? 1 : 0.55}
                                        d={
                                            value > 0
                                                ? `M${left} ${bottom}V${top + round}Q${left} ${top} ${left + round} ${top}H${left + width - round}Q${left + width} ${top} ${left + width} ${top + round}V${bottom}Z`
                                                : `M${left} ${top}V${bottom - round}Q${left} ${bottom} ${left + round} ${bottom}H${left + width - round}Q${left + width} ${bottom} ${left + width} ${bottom - round}V${top}Z`
                                        }
                                    />
                                );
                            })
                        ),
                    )}
                </svg>
            </div>
            {tip || <div aria-hidden className="mt-2 min-h-7" />}
            {numbers}
        </figure>
    );
}

export function FigureTableView({ table, words }: { table: FigureTable; words: Figure['words'] }) {
    const text = useText();
    const cell = (type: string, value: any) => show(text, type, value, { words: type === 'status' ? words.status : words.pick });
    // Signing lines are for the printed page.
    const columns = table.columns.filter((column) => column.type !== 'sign');

    return (
        <section className="mb-6">
            {table.title && <h2 className="mb-2 text-lg">{table.title}</h2>}
            {table.rows.length === 0 ? (
                <p className="sheet px-4 py-6 text-center text-soft">{text.t('works.nothing')}</p>
            ) : (
                <div className="sheet overflow-x-auto" tabIndex={0} role="group" aria-label={table.title ?? undefined}>
                    <table className="w-full text-left">
                        <thead>
                            <tr className="border-b border-line bg-sunk">
                                {columns.map((column) => (
                                    <th
                                        key={column.key}
                                        scope="col"
                                        className={`px-3 py-2 text-sm font-semibold ${isNumber(column.type) ? 'text-right' : ''}`}
                                    >
                                        {column.label}
                                    </th>
                                ))}
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-line">
                            {table.rows.map((row, n) => (
                                <tr key={n} className={row.href ? 'hover:bg-sunk' : ''}>
                                    {columns.map((column, c) => (
                                        <td
                                            key={column.key}
                                            className={`px-3 py-2 align-top ${c === 0 ? 'min-w-36' : ''} ${isNumber(column.type) || column.type === 'date' ? 'whitespace-nowrap' : ''} ${isNumber(column.type) ? 'text-right' : ''}`}
                                        >
                                            {c === 0 ? (
                                                <span className="flex items-start gap-1.5">
                                                    <Sign tone={row.tone ?? null} />
                                                    {row.href?.includes('/api/') ? (
                                                        <a className="link" href={inside(row.href)}>
                                                            {cell(column.type, row[column.key])}
                                                        </a>
                                                    ) : row.href ? (
                                                        <Link className="link" href={inside(row.href)}>
                                                            {cell(column.type, row[column.key])}
                                                        </Link>
                                                    ) : (
                                                        cell(column.type, row[column.key])
                                                    )}
                                                </span>
                                            ) : (
                                                cell(column.type, row[column.key])
                                            )}
                                        </td>
                                    ))}
                                </tr>
                            ))}
                        </tbody>
                        {table.total && (
                            <tfoot>
                                <tr className="border-t-2 border-line font-semibold">
                                    {columns.map((column, c) => (
                                        <td
                                            key={column.key}
                                            className={`px-3 py-2 whitespace-nowrap ${isNumber(column.type) ? 'text-right' : ''}`}
                                        >
                                            {table.total![column.key] === undefined
                                                ? c === 0
                                                    ? text.t('works.total')
                                                    : ''
                                                : cell(column.type, table.total![column.key])}
                                        </td>
                                    ))}
                                </tr>
                            </tfoot>
                        )}
                    </table>
                </div>
            )}
        </section>
    );
}

export function FigureView({ figure }: { figure: Figure }) {
    return (
        <>
            <Cards cards={figure.cards} words={figure.words} />
            {figure.charts.length > 0 && (
                <div className={`mb-6 grid items-start gap-4 ${figure.charts.length > 1 ? 'xl:grid-cols-2' : ''}`}>
                    {figure.charts.map((chart, n) => (
                        <ChartView key={n} chart={chart} />
                    ))}
                </div>
            )}
            {figure.tables.map((table, n) => (
                <FigureTableView key={n} table={table} words={figure.words} />
            ))}
            {figure.note && <p className="max-w-3xl text-sm text-soft">{figure.note}</p>}
        </>
    );
}
