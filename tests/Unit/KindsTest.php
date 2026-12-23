<?php

use App\Modules\Records\Kinds;

it('has words in both languages for every kind, field, choice and step', function (string $locale): void {
    app()->setLocale($locale);
    $missing = [];
    $say = function (string $key) use (&$missing): void {
        if (__("records.$key") === "records.$key") {
            $missing[] = $key;
        }
    };
    foreach (Kinds::all() as $name => $kind) {
        foreach (["kinds.$name", "many.$name", "areas.{$kind['area']}"] as $key) {
            $say($key);
        }
        foreach ([$kind['fields'], ...array_values($kind['lines'])] as $fields) {
            foreach ($fields as $field) {
                if (! str_starts_with(Kinds::label($name, $field->name), 'records.')) {
                    foreach ($field->type === 'pick' ? $field->options : [] as $option) {
                        $say("options.$option");
                    }

                    continue;
                }
                $missing[] = "fields.{$field->name}";
            }
        }
        foreach (array_keys($kind['lines']) as $part) {
            $say("parts.$name.$part");
        }
        foreach (Kinds::statuses($name) as $status) {
            $say("status.$status");
        }
        foreach (array_merge(...array_values($kind['steps']['to'] ?: [[]])) as $step) {
            $say("moves.$step");
        }
    }
    expect(array_unique($missing))->toBe([]);
})->with(['bn', 'en']);

it('points only to kinds and fields that exist', function (): void {
    foreach (Kinds::all() as $name => $kind) {
        foreach ([$kind['fields'], ...array_values($kind['lines'])] as $fields) {
            foreach ($fields as $field) {
                foreach (in_array($field->type, ['ref', 'refs'], true) ? $field->options : [] as $target) {
                    expect(Kinds::names())->toContain($target);
                }
            }
        }
        foreach (array_filter([$kind['due'], $kind['ref'], ...$kind['title']]) as $field) {
            expect(isset($kind['fields'][$field]))->toBeTrue("$name.$field");
        }
        expect(['starter', 'pro', 'business'])->toContain($kind['plan'])->and(Kinds::FLOWS)->toHaveKey($kind['flow'])->and(strlen($name))->toBeLessThanOrEqual(24);
    }
});

it('does not call the sum of a line the sum of the paper', function (): void {
    app()->setLocale('en');
    expect(Kinds::label('bill', 'amount'))->toBe('Net payable')
        ->and(Kinds::label('bill', 'amount', true))->toBe('Amount')
        ->and(Kinds::label('grn', 'qty', true))->toBe('Received in good order');
});
