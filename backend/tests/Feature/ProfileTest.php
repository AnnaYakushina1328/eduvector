<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\AccountPasswordReset;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_requires_authentication_and_active_account(): void
    {
        $this->putJson('/api/profile', [])->assertUnauthorized();
        $this->getJson('/api/profile/avatar')->assertUnauthorized();
        $this->putJson('/api/profile/password', [])->assertUnauthorized();
        $blocked = User::factory()->create(['role' => 'student', 'blocked_at' => now()]);
        $this->actingAs($blocked)->putJson('/api/profile', [])->assertForbidden();
    }

    public function test_email_change_requires_password_and_unique_address_and_preserves_role(): void
    {
        $user = User::factory()->create(['role' => 'student']);
        $other = User::factory()->create(['role' => 'teacher']);
        $this->actingAs($user);
        $this->putJson('/api/profile', ['email'=>'new@example.test','current_password'=>'wrong'])->assertUnprocessable()->assertJsonValidationErrors('current_password');
        $this->putJson('/api/profile', ['email'=>$other->email,'current_password'=>'password'])->assertUnprocessable()->assertJsonValidationErrors('email');
        $oldEmail = $user->email;
        Password::createToken($user);
        $this->putJson('/api/profile', ['email'=>'new@example.test','current_password'=>'password','role'=>'admin','name'=>'Changed'])->assertOk()->assertJsonPath('email','new@example.test')->assertJsonPath('role','student')->assertJsonPath('name',$user->name)->assertJsonMissingPath('avatar_path')->assertJsonMissingPath('password');
        $this->assertDatabaseMissing('password_reset_tokens',['email'=>$oldEmail]);
        $this->assertNull($user->fresh()->email_verified_at);
        $this->assertSame($other->email, $other->fresh()->email);
    }

    public function test_password_change_checks_confirmation_and_revokes_tokens(): void
    {
        $user = User::factory()->create(['role'=>'teacher']);
        $user->createToken('old');
        Password::createToken($user);
        $this->actingAs($user);
        $data = ['current_password'=>'password','password'=>'NewPassword123','password_confirmation'=>'NewPassword123'];
        $this->putJson('/api/profile/password',array_replace($data,['current_password'=>'wrong']))->assertUnprocessable()->assertJsonValidationErrors('current_password');
        $this->putJson('/api/profile/password',array_replace($data,['password_confirmation'=>'wrong']))->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->putJson('/api/profile/password',$data)->assertNoContent();
        $this->assertTrue(Hash::check('NewPassword123',$user->fresh()->password));
        $this->assertFalse(Hash::check('password',$user->fresh()->password));
        $this->assertDatabaseMissing('password_reset_tokens',['email'=>$user->email]);
        $this->assertDatabaseMissing('personal_access_tokens',['tokenable_id'=>$user->id]);
    }

    public function test_avatar_is_private_and_can_be_replaced_and_removed(): void
    {
        Storage::fake('local');
        $user = User::factory()->create(['role'=>'admin']);
        $other = User::factory()->create(['role'=>'teacher']);
        $this->actingAs($user);
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRysAAAAASUVORK5CYII=');
        $upload = fn () => UploadedFile::fake()->createWithContent('avatar.png', $png);
        $this->post('/api/profile/avatar',['avatar'=>UploadedFile::fake()->createWithContent('bad.svg','<svg xmlns="http://www.w3.org/2000/svg"/>')],['Accept'=>'application/json'])->assertUnprocessable();
        $this->post('/api/profile/avatar',['avatar'=>$upload()],['Accept'=>'application/json'])->assertOk()->assertJsonMissingPath('avatar_path');
        $path = $user->fresh()->avatar_path;
        Storage::disk('local')->assertExists($path);
        $url = $user->fresh()->avatar_url;
        $this->get($url)->assertOk()->assertHeader('Content-Type','image/png');
        $this->actingAs($other)->get($url)->assertNotFound();
        $this->post('/api/profile/avatar',['avatar'=>$upload()],['Accept'=>'application/json'])->assertOk();
        $this->get($url)->assertNotFound();
        $this->get($other->fresh()->avatar_url)->assertOk();
        $this->actingAs($user);
        $this->post('/api/profile/avatar',['avatar'=>$upload()],['Accept'=>'application/json'])->assertOk();
        Storage::disk('local')->assertMissing($path);
        $replacement = $user->fresh()->avatar_path;
        $this->assertNotSame($path,$replacement);
        $this->get($url)->assertNotFound();
        $replacementUrl = $user->fresh()->avatar_url;
        $this->get($replacementUrl)->assertOk()->assertHeader('Content-Type','image/png');
        $this->deleteJson('/api/profile/avatar')->assertOk()->assertJsonPath('avatar_url',null);
        Storage::disk('local')->assertMissing($replacement);
        $this->get($replacementUrl)->assertNotFound();
    }

    public function test_password_recovery_hides_account_existence_and_token_is_single_use(): void
    {
        Notification::fake();
        $user = User::factory()->create(['role'=>'student']);
        $blocked = User::factory()->create(['role'=>'student','blocked_at'=>now()]);
        $user->createToken('old');
        $response = $this->postJson('/api/forgot-password',['email'=>$user->email])->assertOk()->json();
        $this->postJson('/api/forgot-password',['email'=>'unknown@example.test'])->assertOk()->assertExactJson($response);
        $this->postJson('/api/forgot-password',['email'=>$blocked->email])->assertOk()->assertExactJson($response);
        Notification::assertNotSentTo($blocked,AccountPasswordReset::class);
        $token = null;
        Notification::assertSentTo($user,AccountPasswordReset::class,function ($notice) use (&$token, $user) {
            $token = $notice->token;
            $this->assertStringContainsString('/reset-password#token=', $notice->toMail($user)->actionUrl);
            return true;
        });
        $this->assertNotNull($token);
        $data = ['email'=>$user->email,'token'=>$token,'password'=>'RecoveredPassword123','password_confirmation'=>'RecoveredPassword123'];
        $this->postJson('/api/reset-password',array_replace($data,['token'=>'invalid']))->assertUnprocessable();
        $this->postJson('/api/reset-password',$data)->assertOk();
        $this->assertTrue(Hash::check('RecoveredPassword123',$user->fresh()->password));
        $this->assertDatabaseMissing('personal_access_tokens',['tokenable_id'=>$user->id]);
        $this->postJson('/api/reset-password',$data)->assertUnprocessable();
    }

    public function test_expired_and_blocked_reset_tokens_are_rejected(): void
    {
        $user = User::factory()->create(['role'=>'student']);
        $token = Password::createToken($user);
        DB::table('password_reset_tokens')->where('email',$user->email)->update(['created_at'=>now()->subMinutes(61)]);
        $data = ['email'=>$user->email,'token'=>$token,'password'=>'RecoveredPassword123','password_confirmation'=>'RecoveredPassword123'];
        $this->postJson('/api/reset-password',$data)->assertUnprocessable();
        $token = Password::createToken($user);
        $user->forceFill(['blocked_at'=>now()])->save();
        $this->postJson('/api/reset-password',array_replace($data,['token'=>$token]))->assertUnprocessable();
        $this->assertTrue(Hash::check('password',$user->fresh()->password));
    }

    public function test_admin_password_and_status_changes_invalidate_existing_reset_links(): void
    {
        $admin = User::factory()->create(['role'=>'admin']);
        $user = User::factory()->create(['role'=>'student']);
        Password::createToken($user);
        $this->actingAs($admin)->putJson('/api/admin/users/'.$user->id, [
            'name'=>$user->name,'email'=>$user->email,'role'=>'student','password'=>'AdminChangedPassword123',
        ])->assertOk();
        $this->assertDatabaseMissing('password_reset_tokens',['email'=>$user->email]);
        Password::createToken($user->fresh());
        $this->putJson('/api/admin/users/'.$user->id.'/status',['blocked'=>true])->assertOk();
        $this->assertDatabaseMissing('password_reset_tokens',['email'=>$user->email]);
    }

}
