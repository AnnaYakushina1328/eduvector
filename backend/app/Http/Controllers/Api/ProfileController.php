<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\AccountSecurity;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class ProfileController extends Controller
{
    public function update(Request $request, AccountSecurity $security)
    {
        $user = $request->user();
        if (is_string($request->input('email'))) {
            $request->merge(['email' => mb_strtolower(trim($request->input('email')))]);
        }
        $data = $request->validate([
            'email' => ['required','email','max:255',Rule::unique('users','email')->ignore($user->id)],
            'current_password' => ['required','string','max:255'],
        ]);
        $changed = DB::transaction(function () use ($user, $data, $security, $request) {
            $locked = $user->newQuery()->lockForUpdate()->findOrFail($user->id);
            abort_if($locked->blocked_at !== null, 403);
            $this->checkPassword($locked, $data['current_password']);
            if ($locked->email === $data['email']) return false;
            $security->clearResetTokens($locked->email, $data['email']);
            $locked->forceFill(['email' => $data['email'], 'email_verified_at' => null])->save();
            $security->revokeAccess($locked, $request->hasSession() ? $request->session()->getId() : null);
            return true;
        });
        if ($changed && $request->hasSession()) $request->session()->regenerate(true);
        return response()->json($user->fresh()->load('group')->append('avatar_url'));
    }

    public function password(Request $request, AccountSecurity $security)
    {
        $data = $request->validate([
            'current_password' => ['required','string','max:255'],
            'password' => ['required','string','confirmed','max:72','different:current_password',Password::min(8)],
        ]);
        if (strlen($data['password']) > 72) {
            throw ValidationException::withMessages(['password' => ['Пароль не должен превышать 72 байта.']]);
        }
        $user = $request->user();
        DB::transaction(function () use ($user, $data, $security, $request) {
            $locked = $user->newQuery()->lockForUpdate()->findOrFail($user->id);
            abort_if($locked->blocked_at !== null, 403);
            $this->checkPassword($locked, $data['current_password']);
            $locked->forceFill(['password' => Hash::make($data['password'])])->save();
            $security->clearResetTokens($locked->email);
            $security->revokeAccess($locked, $request->hasSession() ? $request->session()->getId() : null);
        });
        if ($request->hasSession()) $request->session()->regenerate(true);
        return response()->noContent();
    }

    private function checkPassword($user, string $password): void
    {
        if (!Hash::check($password, $user->password)) {
            throw ValidationException::withMessages(['current_password' => ['Неверный текущий пароль.']]);
        }
    }

    public function uploadAvatar(Request $request)
    {
        $request->validate(['avatar' => ['required','file','image','mimetypes:image/jpeg,image/png,image/webp','max:2048','dimensions:max_width=4096,max_height=4096']]);
        $disk = Storage::disk('local');
        $path = $disk->putFile('avatars', $request->file('avatar'));
        abort_unless($path, 503, 'Не удалось сохранить фотографию.');
        $user = $request->user();
        try {
            $old = DB::transaction(function () use ($user, $path) {
                $locked = $user->newQuery()->lockForUpdate()->findOrFail($user->id);
                $old = $locked->avatar_path;
                $locked->forceFill(['avatar_path' => $path])->save();
                return $old;
            });
        } catch (\Throwable $e) {
            $disk->delete($path);
            throw $e;
        }
        if ($old) $disk->delete($old);
        return response()->json($user->fresh()->load('group')->append('avatar_url'));
    }

    public function avatar(Request $request)
    {
        // Read the current persisted profile, not a potentially cached auth model.
        $path = $request->user()->fresh()?->avatar_path;
        $version = $request->query('v');
        $disk = Storage::disk('local');
        abort_unless($path && is_string($version) && hash_equals(hash('sha256', $path), $version) && $disk->exists($path), 404);
        $mime = $disk->mimeType($path);
        abort_unless(in_array($mime, ['image/jpeg','image/png','image/webp'], true), 404);
        return $disk->response($path, null, ['Content-Type' => $mime, 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff'], 'inline');
    }

    public function removeAvatar(Request $request)
    {
        $user = $request->user();
        $old = DB::transaction(function () use ($user) {
            $locked = $user->newQuery()->lockForUpdate()->findOrFail($user->id);
            $old = $locked->avatar_path;
            $locked->forceFill(['avatar_path' => null])->save();
            return $old;
        });
        if ($old) Storage::disk('local')->delete($old);
        return response()->json($user->fresh()->load('group')->append('avatar_url'));
    }
}
