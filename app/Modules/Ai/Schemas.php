<?php

namespace App\Modules\Ai;

use App\Models\DailyLog;
use App\Models\Photo;
use App\Modules\Logs\Sections;

/** The shape of every answer, as JSON Schema for the provider and as a check for what came back. */
final class Schemas
{
    /** Stands for null in a list of allowed words, because not every provider takes null there. */
    public const UNKNOWN = 'unknown';

    /** @return array<string, mixed> */
    public static function transcribe(): array
    {
        return self::object(['language' => self::choice(['bn', 'en', 'mixed']), 'segments' => self::list(self::object(['start_ms' => ['type' => 'integer'], 'end_ms' => ['type' => 'integer'], 'text' => ['type' => 'string']]))]);
    }

    /** @return array<string, mixed> */
    public static function photos(): array
    {
        return self::object(['photos' => self::list(self::object([
            'ref' => ['type' => 'string'], 'category' => self::choice(Photo::CATEGORIES), 'caption_bn' => ['type' => 'string'], 'caption_en' => ['type' => 'string'], 'confidence' => ['type' => 'number'],
        ]))]);
    }

    /** @return array<string, mixed> */
    public static function paper(): array
    {
        [$text, $number] = [['type' => ['string', 'null']], ['type' => ['number', 'null']]];

        return self::object(['supplier' => $text, 'number' => $text, 'date' => $text, 'truck' => $text, 'total' => $number, 'confidence' => ['type' => 'number'], 'items' => self::list(self::object(['name' => ['type' => 'string'], 'qty' => $number, 'unit' => $text, 'rate' => $number, 'amount' => $number]))]);
    }

    /** @return array<string, mixed> */
    public static function translate(): array
    {
        return self::object(['texts' => self::list(self::object(['id' => ['type' => 'string'], 'text' => ['type' => 'string']]))]);
    }

    /** @return array<string, mixed> */
    public static function extract(): array
    {
        $lists = [];
        foreach (Sections::FIELDS as $section => $fields) {
            $row = [];
            foreach (array_diff_key($fields, array_flip(Sections::HUMAN_ONLY)) as $name => [$type, $limit, $required]) {
                $row[$name] = match ($type) {
                    'enum' => self::choice([...Sections::ENUMS[$limit], self::UNKNOWN]),
                    'int' => ['type' => ['integer', 'null']], 'number' => ['type' => ['number', 'null']],
                    default => ['type' => $required ? 'string' : ['string', 'null']],
                };
            }
            $lists[$section] = self::list(self::object($row + [
                'source' => ['type' => 'string'], 'start_ms' => ['type' => ['integer', 'null']], 'end_ms' => ['type' => ['integer', 'null']],
                'spoken' => ['type' => ['string', 'null']], 'confidence' => ['type' => 'number'], 'needs_check' => ['type' => 'boolean'],
            ]));
        }

        return self::object([
            'log_type' => self::choice(DailyLog::TYPES), 'no_work_reason' => self::choice([...DailyLog::NO_WORK_REASONS, self::UNKNOWN]), 'summary' => ['type' => ['string', 'null']],
            'weather' => self::object(['condition' => self::choice([...DailyLog::WEATHER, self::UNKNOWN]), 'note' => ['type' => ['string', 'null']], 'hours_lost' => ['type' => ['number', 'null']]]),
            ...$lists,
            'photos' => self::list(self::object(['ref' => ['type' => 'string'], 'related_section' => self::choice([...Sections::names(), self::UNKNOWN])])),
            'open_questions' => self::list(['type' => 'string']),
        ]);
    }

    /**
     * What is wrong with an answer, or null when it fits.
     *
     * @param  array<string, mixed>  $schema
     */
    public static function problem(array $schema, mixed $value, string $at = 'answer'): ?string
    {
        $fits = fn (string $type): bool => match ($type) {
            'object' => is_array($value) && ($value === [] || ! array_is_list($value)), 'array' => is_array($value) && array_is_list($value),
            'string' => is_string($value), 'integer' => is_int($value) || (is_float($value) && floor($value) === $value), 'number' => is_int($value) || is_float($value), 'boolean' => is_bool($value), 'null' => $value === null,
        };
        if (! array_filter((array) $schema['type'], $fits)) {
            return "$at must be ".implode(' or ', (array) $schema['type']);
        }
        if (isset($schema['enum']) && ! in_array($value, $schema['enum'], true)) {
            return "$at must be one of ".implode(', ', $schema['enum']);
        }
        foreach ($schema['required'] ?? [] as $name) {
            if (! array_key_exists($name, $value)) {
                return "$at.$name is missing";
            }
        }
        foreach ($schema['properties'] ?? [] as $name => $inner) {
            if (array_key_exists($name, $value) && ($problem = self::problem($inner, $value[$name], "$at.$name")) !== null) {
                return $problem;
            }
        }
        foreach (isset($schema['items']) ? $value : [] as $n => $row) {
            if (($problem = self::problem($schema['items'], $row, "{$at}[$n]")) !== null) {
                return $problem;
            }
        }

        return null;
    }

    /**
     * @param  array<string, array<string, mixed>>  $properties
     * @return array<string, mixed>
     */
    private static function object(array $properties): array
    {
        return ['type' => 'object', 'properties' => $properties, 'required' => array_keys($properties)];
    }

    /**
     * @param  array<string, mixed>  $items
     * @return array<string, mixed>
     */
    private static function list(array $items): array
    {
        return ['type' => 'array', 'items' => $items];
    }

    /**
     * @param  list<string>  $words
     * @return array<string, mixed>
     */
    private static function choice(array $words): array
    {
        return ['type' => 'string', 'enum' => $words];
    }
}
