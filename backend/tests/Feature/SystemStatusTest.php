<?php
namespace Tests\Feature;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;
class SystemStatusTest extends TestCase {
    use RefreshDatabase;
    public function test_status_is_private_and_reports_unavailable_services(): void {
        config(['embeddings.url'=>'http://embeddings.test','judge.local_demo'=>true,'judge.piston_url'=>'http://piston.test']);
        Http::fake(['*'=>Http::response([],503)]);
        $this->getJson('/api/admin/system-status')->assertUnauthorized();
        Sanctum::actingAs(User::factory()->create(['role'=>'teacher']));
        $this->getJson('/api/admin/system-status')->assertForbidden();
        Sanctum::actingAs(User::factory()->create(['role'=>'student']));
        $this->getJson('/api/admin/system-status')->assertForbidden();
        Sanctum::actingAs(User::factory()->create(['role'=>'admin']));
        $r=$this->getJson('/api/admin/system-status')->assertOk()->assertJsonPath('checks.database','ready')->assertJsonPath('checks.cache','ready')->assertJsonPath('checks.embeddings','unavailable')->assertJsonPath('checks.piston','unavailable');
        $this->assertStringContainsString('no-store',$r->headers->get('Cache-Control'));
        $this->assertStringNotContainsString('piston.test',$r->getContent());
    }
}
