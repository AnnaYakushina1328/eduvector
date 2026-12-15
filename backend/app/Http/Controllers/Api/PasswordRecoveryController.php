<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AccountSecurity;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;

class PasswordRecoveryController extends Controller
{
    public function forgot(Request $request)
    {
        $data = $this->email($request);
        // Never send reset links to application logs in a public deployment.
        abort_if(!app()->environment('local','testing') && in_array(config('mail.default'), ['log','array','failover'], true), 503, 'Восстановление пароля временно недоступно.');
        try {
            Password::sendResetLink($data + ['blocked_at' => null]);
        } catch (\Throwable $e) {
            // Avoid recording the token, address or SMTP credentials in error logs.
            Log::warning('Password recovery delivery failed', ['exception' => get_class($e)]);
        }
        return response()->json(['message' => 'Если активная учётная запись существует, на указанную почту будет отправлена ссылка для восстановления.']);
    }

    public function reset(Request $request, AccountSecurity $security)
    {
        $data = $this->email($request) + $request->validate([
            'token' => ['required','string','max:255'],
            'password' => ['required','string','confirmed','max:72',PasswordRule::min(8)],
            'password_confirmation' => ['required','string','max:72'],
        ]);
        if (strlen($data['password']) > 72) {
            throw ValidationException::withMessages(['password' => ['Пароль не должен превышать 72 байта.']]);
        }
        // Serialize resets for the same address to prevent concurrent reuse.
        $lock = Cache::lock('password-reset:'.hash('sha256', mb_strtolower($data['email'])), 30);
        abort_unless($lock->get(), 429, 'Повторите попытку через несколько секунд.');
        try {
            $status = Password::reset($data + ['blocked_at' => null], function (User $user, string $password) use ($security, $request, $data) {
                DB::transaction(function () use ($user, $password, $security, $data) {
                    $locked = User::query()->lockForUpdate()->findOrFail($user->id);
                    if ($locked->blocked_at !== null || $locked->email !== $user->email || !Password::tokenExists($locked, $data['token'])) {
                        throw ValidationException::withMessages(['email' => ['Ссылка недействительна или срок её действия истёк. Запросите новую ссылку.']]);
                    }
                    $locked->forceFill(['password' => Hash::make($password)])->save();
                    $security->revokeAccess($locked);
                    $security->clearResetTokens($locked->email);
                });
                if ($request->hasSession() && Auth::guard('web')->id() === $user->id) {
                    Auth::guard('web')->logout();
                    $request->session()->invalidate();
                    $request->session()->regenerateToken();
                }
                event(new PasswordReset($user));
            });
        } finally {
            $lock->release();
        }
        if ($status !== Password::PasswordReset) {
            throw ValidationException::withMessages(['email' => ['Ссылка недействительна или срок её действия истёк. Запросите новую ссылку.']]);
        }
        return response()->json(['message' => 'Пароль изменён. Войдите в систему с новым паролем.']);
    }

    private function email(Request $request): array
    {
        if (is_string($request->input('email'))) {
            $request->merge(['email' => trim($request->input('email'))]);
        }
        return $request->validate(['email' => ['required','email','max:255']]);
    }
}
