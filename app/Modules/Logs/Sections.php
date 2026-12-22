<?php

namespace App\Modules\Logs;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * The lists of a daily log and the fields of a row (Appendix A of the master prompt).
 * The web form, the API, the AI answer and the PDF all follow this one table.
 */
final class Sections
{
    /** field => [type, largest length or value, required]. "enum" fields name their list in ENUMS. */
    public const FIELDS = [
        'work_done' => ['activity' => ['text', 300, true], 'location' => ['text', 160, false], 'quantity' => ['number', 1e9, false], 'unit' => ['text', 24, false], 'progress_percent' => ['number', 100, false], 'status' => ['enum', 'work_status', false]],
        'manpower' => ['trade' => ['text', 120, true], 'count' => ['int', 10000, false], 'hours' => ['number', 24, false], 'contractor' => ['text', 160, false]],
        'equipment' => ['name' => ['text', 160, true], 'count' => ['int', 1000, false], 'hours' => ['number', 24, false], 'condition' => ['enum', 'condition', false]],
        'materials' => ['name' => ['text', 160, true], 'received' => ['number', 1e9, false], 'used' => ['number', 1e9, false], 'unit' => ['text', 24, false], 'supplier' => ['text', 160, false], 'note' => ['text', 300, false]],
        'issues' => ['type' => ['enum', 'issue_type', false], 'description' => ['text', 600, true], 'impact' => ['text', 300, false], 'action' => ['text', 300, false], 'owner' => ['text', 160, false], 'resolved' => ['bool', 1, false]],
        'safety' => ['type' => ['enum', 'safety_type', false], 'description' => ['text', 600, true], 'action' => ['text', 300, false]],
        'visitors' => ['name' => ['text', 160, true], 'organisation' => ['text', 160, false], 'purpose' => ['text', 300, false], 'instruction' => ['text', 600, false]],
        'next_day' => ['plan' => ['text', 600, true], 'needs' => ['text', 300, false]],
    ];

    public const ENUMS = [
        'work_status' => ['done', 'in_progress', 'not_started'],
        'condition' => ['working', 'idle', 'broken'],
        'issue_type' => ['delay', 'quality', 'design', 'supply', 'other'],
        'safety_type' => ['observation', 'near_miss', 'incident', 'toolbox_talk'],
    ];

    /** Fields the AI does not fill. A person says when a problem is over. */
    public const HUMAN_ONLY = ['resolved'];

    /** Text that is translated for a report in the other language. Names, units and numbers stay. */
    public const TRANSLATED = [
        'work_done' => ['activity', 'location'], 'manpower' => ['trade'], 'equipment' => ['name'], 'materials' => ['name', 'note'],
        'issues' => ['description', 'impact', 'action'], 'safety' => ['description', 'action'], 'visitors' => ['purpose', 'instruction'], 'next_day' => ['plan', 'needs'],
    ];

    public const MAX_ROWS = 100;

    /** @return list<string> */
    public static function names(): array
    {
        return array_keys(self::FIELDS);
    }

    /** @return array<string, mixed> */
    public static function rules(string $section, string $prefix = 'data.', bool $partial = false): array
    {
        $rules = [];
        foreach (self::FIELDS[$section] as $name => [$type, $limit, $required]) {
            $rules[$prefix.$name] = [$required ? ($partial ? 'sometimes' : 'required') : 'nullable', ...($required ? ['filled'] : []), ...match ($type) {
                'text' => ['string', "max:$limit"],
                'int' => ['integer', 'min:0', "max:$limit"],
                'number' => ['numeric', 'min:0', 'max:'.(int) $limit],
                'bool' => ['boolean'],
                'enum' => [Rule::in(self::ENUMS[$limit])],
            }];
        }

        return $rules;
    }

    /**
     * A row as it is stored: every field present, nothing else, numbers as numbers, empty text as null.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function clean(string $section, array $data): array
    {
        $row = [];
        foreach (self::FIELDS[$section] as $name => [$type]) {
            $value = $data[$name] ?? null;
            if (is_string($value)) {
                $value = trim($value) === '' ? null : trim($value);
            }
            $row[$name] = $value === null ? null : match ($type) {
                'int' => (int) $value,
                'number' => self::number($value),
                'bool' => (bool) $value,
                default => (string) $value,
            };
        }
        if ($section === 'issues') {
            $row['resolved'] ??= false;
        }

        return $row;
    }

    /**
     * What is left of a row the AI wrote after every field that breaks a rule became null. Null when the row says nothing.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>|null
     */
    public static function salvage(string $section, array $data): ?array
    {
        $data = array_diff_key($data, array_flip(self::HUMAN_ONLY));
        foreach (Validator::make($data, self::rules($section, ''))->errors()->keys() as $bad) {
            $limit = self::FIELDS[$section][$bad] ?? null;
            $data[$bad] = $limit !== null && $limit[0] === 'text' && is_string($data[$bad] ?? null) ? mb_substr($data[$bad], 0, $limit[1]) : null;
        }
        $row = self::clean($section, $data);
        foreach (self::FIELDS[$section] as $name => [, , $required]) {
            if ($required && $row[$name] === null) {
                return null;
            }
        }

        return $row;
    }

    private static function number(mixed $value): int|float
    {
        $number = round((float) $value, 3);

        return $number == (int) $number ? (int) $number : $number;
    }
}
