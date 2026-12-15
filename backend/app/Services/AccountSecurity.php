<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AccountSecurity
{
    public function clearResetTokens(string ...$emails): void
    {
        DB::table(config('auth.passwords.users.table'))->whereIn('email', $emails)->delete();
    }

    public function revokeAccess(User $user, ?string $keepSession = null): void
    {
        $user->forceFill(['remember_token' => Str::random(60)])->save();
        $user->tokens()->delete();
        if (config('session.driver') === 'database') {
            $sessions = DB::connection(config('session.connection'))
                ->table(config('session.table'))->where('user_id', $user->id);
            if ($keepSession !== null) {
                $sessions->where('id', '!=', $keepSession);
            }
            $sessions->delete();
        }
    }
}
