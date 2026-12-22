<?php

namespace App\Modules\System;

use Illuminate\Support\Facades\DB;

/** Choices an administrator makes. What was never chosen comes from config/sitelog.php. */
final class Settings
{
    /** @var array<string, mixed>|null */
    private ?array $saved = null;

    public function get(string $name): mixed
    {
        $this->saved ??= DB::table('settings')->pluck('value', 'name')->map(fn (?string $value) => json_decode((string) $value, true))->all();

        return $this->saved[$name] ?? config("sitelog.settings.$name");
    }

    /** @return array<string, mixed> */
    public function all(): array
    {
        return array_map(fn (string $name) => $this->get($name), array_combine($names = array_keys(config('sitelog.settings')), $names));
    }

    public function set(string $name, mixed $value): void
    {
        DB::table('settings')->updateOrInsert(['name' => $name], ['value' => json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), 'updated_at' => now()]);
        $this->saved = null;
    }
}
