import { usePage } from '@inertiajs/react';
import {
    BarChart3,
    Calculator,
    CalendarDays,
    CalendarRange,
    ClipboardList,
    Crown,
    DraftingCompass,
    FileSpreadsheet,
    FileText,
    FolderKanban,
    Handshake,
    HardHat,
    Home,
    Images,
    Package,
    PlugZap,
    ReceiptText,
    Settings,
    ShieldCheck,
    Smartphone,
    Stamp,
    Truck,
    Users,
    Wallet,
    Warehouse,
} from 'lucide-react';
import { type Key, useText } from '@/lib/i18n';
import type { Right, Shared } from '@/types';

export interface Place {
    href: string;
    /** Under an icon. */
    short: string;
    label: string;
    icon: typeof Home;
    /** The subject this place is, if it is one. */
    area?: string;
    open: boolean;
}
type Item = { href: string; label: Key; icon: typeof Home; right?: Right };

const ICONS: Record<string, typeof Home> = {
    money: Wallet,
    people: HardHat,
    store: Warehouse,
    sub: Truck,
    contract: ReceiptText,
    schedule: CalendarRange,
    quality: ShieldCheck,
    papers: DraftingCompass,
    client: Handshake,
};
/** Pages of a subject that are neither a book nor a report. */
const TOOLS: Record<string, Item[]> = {
    people: [{ href: '/attendance', label: 'attendance.title', icon: HardHat, right: 'people.write' }],
    store: [
        { href: '/materials', label: 'nav.materials', icon: Package },
        { href: '/calculator', label: 'calculator.title', icon: Calculator },
    ],
    contract: [{ href: '/boq/import', label: 'boq.title', icon: FileSpreadsheet, right: 'plan.write' }],
    schedule: [{ href: '/schedule', label: 'schedule.title', icon: CalendarRange }],
    papers: [{ href: '/timeline', label: 'timeline.title', icon: Images }],
};
const FIRST: Item[] = [
    { href: '/today', label: 'nav.today', icon: Home },
    { href: '/overview', label: 'nav.overview', icon: BarChart3 },
];
const PROJECTS: Item = { href: '/projects', label: 'nav.projects', icon: FolderKanban };
const LAST: Item[] = [
    { href: '/summaries', label: 'nav.summaries', icon: FileText, right: 'summaries.create' },
    { href: '/history', label: 'nav.history', icon: CalendarDays },
];
const OFFICE: Item[] = [
    { href: '/team', label: 'nav.team', icon: Users },
    { href: '/branding', label: 'nav.branding', icon: Stamp, right: 'company.manage' },
    { href: '/connect', label: 'nav.connect', icon: PlugZap, right: 'company.manage' },
    { href: '/plan', label: 'nav.plan', icon: Crown },
    { href: '/devices', label: 'nav.devices', icon: Smartphone },
    { href: '/settings', label: 'nav.settings', icon: Settings },
    { href: '/sample', label: 'nav.sample', icon: ClipboardList },
];
/** What the bar at the bottom of a phone takes its places from, after "today". */
const BAR = ['overview', 'money', 'people', 'store', 'schedule'];

/** The menu of this person. The bar, the side, the tiles and the page of all menus show the same places in the same order. */
export function useMenu() {
    const { t } = useText();
    const { company } = usePage<Shared>().props;
    const place = ({ href, label, icon }: Item): Place => ({
        href,
        short: href === '/summaries' ? t('menu.reports') : t(label),
        label: t(label),
        icon,
        open: true,
    });
    const allowed = (items: Item[]) => items.filter((item) => !item.right || company?.rights[item.right]).map(place);
    const subjects: Place[] = (company?.areas ?? []).map(({ area, label, short, open }) => ({
        href: `/areas/${area}`,
        short,
        label,
        icon: ICONS[area] ?? Package,
        area,
        open,
    }));
    const first = allowed(FIRST);
    const bar = BAR.map((name) => (name === 'overview' ? first[1] : subjects.find((one) => one.area === name && one.open)));

    return {
        first,
        projects: place(PROJECTS),
        subjects,
        last: allowed(LAST),
        office: allowed(OFFICE),
        bar: [first[0], ...bar.filter((one) => one !== undefined).slice(0, 3)],
        tools: (area: string) => allowed(TOOLS[area] ?? []),
    };
}
/** The subject a tool page belongs to. Books and reports say it themselves. */
export const areaOf = (path: string): string | undefined =>
    Object.keys(TOOLS).find((area) => TOOLS[area].some((item) => path.startsWith(item.href)));
