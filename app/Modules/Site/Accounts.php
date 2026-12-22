<?php

namespace App\Modules\Site;

use App\Models\User;
use Illuminate\Support\Str;

/** The local copy of a main site account. Its id there is the only thing that identifies a person here. */
final class Accounts
{
    /** @param array<string, mixed> $account */
    public function sync(array $account): User
    {
        $english = ($account['locale'] ?? 'bn') === 'en';
        $user = User::query()->firstOrNew(['geckox_id' => $account['id']], ['locale' => $english ? 'en' : 'bn', 'digits' => $english ? 'en' : 'bn']);
        $user->forceFill([
            'name' => mb_substr((string) $account['name'], 0, 250), 'email' => Str::lower((string) $account['email']),
            'phone' => ($account['phone'] ?? null) === null ? null : mb_substr((string) $account['phone'], 0, 20),
            'email_verified' => (bool) $account['email_verified'], 'admin' => (bool) $account['admin'],
        ])->save();

        return $user;
    }
}
