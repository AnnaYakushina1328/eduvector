<?php
namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_cannot_access_dashboard(): void
    {
        $this->getJson('/api/dashboard')->assertUnauthorized();
    }

    public function test_student_cannot_list_users(): void
    {
        $user = User::factory()->create(['role' => 'student']);
        $this->actingAs($user)->getJson('/api/admin/users')->assertForbidden();
        $this->getJson('/api/dashboard')->assertOk()->assertJsonPath('stats.Дисциплины', 0);
    }

    public function test_admin_can_list_users(): void
    {
        $user = User::factory()->create(['role' => 'admin']);
        $this->actingAs($user)->getJson('/api/admin/users')->assertOk()->assertJsonMissingPath('0.password');
    }

    public function test_session_login_and_logout(): void
    {
        $user = User::factory()->create(['role' => 'student']);
        config(['sanctum.stateful' => ['localhost:3000']]);
	$this->withoutMiddleware(
		\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class
	);
        $this->withHeader('Origin', 'http://localhost:3000');
        $this->postJson('/api/login', ['email' => $user->email, 'password' => 'wrong'])->assertUnprocessable();
        $this->postJson('/api/login', ['email' => $user->email, 'password' => 'password'])->assertOk()->assertJsonPath('id', $user->id);
        $this->assertAuthenticatedAs($user);
        $this->postJson('/api/logout')->assertNoContent();
	$this->app['auth']->forgetGuards();
	$this->assertGuest('web');
	$this->getJson('/api/user')->assertUnauthorized();
    }
}
