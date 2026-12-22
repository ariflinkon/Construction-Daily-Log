import type { Field, Values } from '@/components/form';
import type { Key, Texts } from '@/lib/i18n';
import type { FieldRule, Lists, Row } from '@/types';

/** The list of words a choice belongs to. */
const GROUPS: Record<string, string> = {
    'work_done.status': 'work_status',
    'equipment.condition': 'condition',
    'issues.type': 'issue_type',
    'safety.type': 'safety_type',
};
/** Numbers that a reader expects. When nobody said them, the row says so instead of staying silent. */
const EXPECTED: Record<string, string[]> = { manpower: ['count'], materials: ['received', 'used'] };

export const groupOf = (section: string, name: string): string => GROUPS[`${section}.${name}`];

/** The words of a row: what it is about, and the rest. */
export function rowText(section: string, row: Row, rules: FieldRule[], { t, label, amount }: Texts): { title: string; rest: string[] } {
    const title = rules.find((rule) => rule.type === 'text' && rule.required)!.name;
    const unit = row.unit ? ` ${label('units', String(row.unit))}` : '';
    const rest: string[] = [];
    for (const { name, type } of rules) {
        const value = row[name];
        if (name === title || name === 'unit' || type === 'bool') {
            continue;
        }
        if (value === null || value === undefined) {
            if (EXPECTED[section]?.includes(name)) {
                rest.push(`${label('fields', name)}: ${t('log.not_mentioned')}`);
            }
            continue;
        }
        if (type === 'enum') {
            rest.push(label(groupOf(section, name), String(value)));
        } else if (type === 'text') {
            rest.push(`${label('fields', name)}: ${value}`);
        } else {
            const end = name === 'progress_percent' ? '%' : ['quantity', 'received', 'used'].includes(name) ? unit : '';
            rest.push(`${label('fields', name)}: ${amount(Number(value))}${end}`);
        }
    }

    return { title: String(row[title] ?? ''), rest };
}

/** The form of a row, built from the same table as the server's checks. */
export function rowFields(section: string, rules: FieldRule[], lists: Lists, { label, t }: Texts): Field[] {
    return rules.map(({ name, type, required, max, options }): Field => {
        const field: Field = { name, label: label('fields', name), optional: !required };
        if (type === 'enum') {
            return { ...field, type: 'select', options: options!.map((value) => ({ value, label: label(groupOf(section, name), value) })) };
        }
        if (type === 'bool') {
            return { ...field, type: 'check', label: t('log.resolved'), wide: true };
        }
        if (type !== 'text') {
            return { ...field, type: 'number', label: name === 'progress_percent' ? `${field.label} (%)` : field.label };
        }
        if (name === 'unit') {
            return { ...field, max: max!, suggestions: lists.units.map((value) => ({ value, label: label('units', value) })) };
        }

        return { ...field, max: max!, wide: required, type: max! >= 300 ? 'textarea' : 'text', rows: required ? 3 : 2 };
    });
}

/** "ব্যাগ" is kept as "bag", so that totals and the other language agree. */
export function readRow(values: Values, lists: Lists, { label }: Texts): Row {
    const known = lists.units.find((unit) => label('units', unit).toLowerCase() === String(values.unit ?? '').toLowerCase());

    return known ? { ...values, unit: known } : (values as Row);
}

export const showRow = (row: Row, { label }: Texts): Values => (row.unit ? { ...row, unit: label('units', String(row.unit)) } : row);

export const sectionName = (section: string): Key => `sections.${section}` as Key;
