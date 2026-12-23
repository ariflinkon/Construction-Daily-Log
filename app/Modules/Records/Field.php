<?php

namespace App\Modules\Records;

/**
 * One field of a kind, written short in the lists under kinds/: "money!" is money that must be given, "=money" is worked out here
 * and never taken from a person, "pick:cost" is one of a list and "ref:party|worker" points to another record.
 */
final readonly class Field
{
    /** Shown only to people who may see money. */
    public const MONEY = ['money', 'signedmoney', 'rate'];

    public const NUMBERS = ['money', 'signedmoney', 'rate', 'qty', 'signed', 'number', 'percent', 'int', 'coord', 'share'];

    /** @param list<string> $options kinds of a "ref", words of a "pick", or the limits of a number */
    private function __construct(public string $name, public string $type, public array $options, public bool $required, public bool $computed) {}

    public static function read(string $name, string $text): self
    {
        $computed = str_starts_with($text, '=');
        $required = str_ends_with($text, '!');
        [$type, $more] = explode(':', trim($text, '=!')) + [1 => ''];
        $options = match (true) {
            $more === '' => [],
            $type === 'pick' => Kinds::PICKS[$more],
            $type === 'int' => explode(',', $more),
            default => explode('|', $more),
        };

        return new self($name, $type, $options, $required, $computed);
    }

    public function isMoney(): bool
    {
        return in_array($this->type, self::MONEY, true);
    }

    public function isNumber(): bool
    {
        return in_array($this->type, self::NUMBERS, true);
    }

    /** @return list<mixed> rules for Laravel's validator */
    public function rules(): array
    {
        $most = $this->options[0] ?? null;

        return [$this->required ? 'required' : 'nullable', ...match ($this->type) {
            'text' => ['string', 'max:'.($most ?? 200)], 'area' => ['string', 'max:'.($most ?? 3000)], 'unit' => ['string', 'max:20'],
            'date' => ['date_format:Y-m-d', 'after:1970-01-01', 'before:2100-01-01'], 'month' => ['date_format:Y-m'],
            'money' => ['numeric', 'min:0', 'max:99999999999'], 'signedmoney' => ['numeric', 'between:-99999999999,99999999999'], 'rate' => ['numeric', 'min:0', 'max:9999999999'],
            'qty', 'number' => ['numeric', 'min:0', 'max:9999999999'], 'signed' => ['numeric', 'between:-9999999999,9999999999'], 'percent' => ['numeric', 'between:0,100'],
            'int' => ['integer', 'between:'.implode(',', $this->options)], 'coord' => ['numeric', 'between:-180,180'], 'share' => ['numeric', 'between:0,1'],
            'pick' => ['string', 'in:'.implode(',', $this->options)], 'ref', 'person', 'project', 'uuid' => ['uuid'],
            'refs' => ['array', 'max:20'], 'words' => ['array', 'min:1', 'max:20'], 'check' => ['boolean'],
            default => ['prohibited'],
        }];
    }

    /** A checked value in the form it is kept in. */
    public function clean(mixed $value): mixed
    {
        if ($value === null || $value === '') {
            return $this->type === 'check' ? false : null;
        }

        return match ($this->type) {
            'money', 'signedmoney' => Num::round($value, 2), 'rate' => Num::round($value, 4), 'qty', 'signed' => Num::round($value, 3),
            'number', 'percent' => Num::round($value, 4), 'coord' => Num::round($value, 6), 'share' => Num::round($value, 5), 'int' => (int) $value, 'check' => (bool) $value,
            'refs', 'words' => array_values(array_unique(array_filter($value, 'is_string'))), 'text' => trim((string) preg_replace('/\s+/u', ' ', $value)),
            'area' => trim($value), default => $value,
        };
    }

    /** @return array<string, mixed> for the screens and the apps */
    public function describe(string $kind, bool $line = false): array
    {
        return [
            'name' => $this->name, 'type' => $this->type, 'label' => Kinds::label($kind, $this->name, $line), 'required' => $this->required, 'computed' => $this->computed,
            'options' => $this->type === 'pick' ? array_map(fn (string $value): array => ['value' => $value, 'label' => Kinds::option($value)], $this->options) : null,
            'kinds' => in_array($this->type, ['ref', 'refs'], true) ? $this->options : null,
            'hint' => ($hint = __("records.hints.$kind.{$this->name}")) !== "records.hints.$kind.{$this->name}" ? $hint : null,
        ];
    }
}
