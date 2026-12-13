<?php

namespace Tests\Feature;

use App\Models\{Quiz, User};
use Database\Seeders\EduVectorDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdaptiveTest extends TestCase
{
    use RefreshDatabase;

    public function test_recommendations_recalculate_after_attempts(): void
    {
        $this->seed(EduVectorDemoSeeder::class);
        $student = User::where('role', 'student')->firstOrFail();
        Sanctum::actingAs($student);
        $quiz = Quiz::firstOrFail();
        $topic = $quiz->topic;
        $before = $this->getJson('/api/adaptive')->assertOk()->assertJsonCount(3, 'topics')->assertJsonCount(2, 'edges')->json();
        $this->assertNull(collect($before['topics'])->firstWhere('id', $topic->id)['mastery']);
        $quiz->attempts()->create(['user_id' => $student->id, 'correct_count' => 0, 'question_count' => 1, 'score' => 0, 'submitted_at' => now()->subMinute()]);
        $weak = $this->getJson('/api/adaptive')->assertOk()->json();
        $this->assertEquals(0, collect($weak['topics'])->firstWhere('id', $topic->id)['mastery']);
        $this->assertTrue(collect($weak['recommendations'])->contains(fn ($r) => str_contains($r['reason'], 'Предшествующая тема')));
        $quiz->attempts()->create(['user_id' => $student->id, 'correct_count' => 1, 'question_count' => 1, 'score' => 100, 'submitted_at' => now()]);
        $after = $this->getJson('/api/adaptive')->assertOk()->json();
        $this->assertEquals(48, collect($after['topics'])->firstWhere('id', $topic->id)['mastery']);
        $this->assertEquals(60, collect($after['topics'])->firstWhere('id', $topic->id)['test_score']);
    }

    public function test_adaptive_access_is_private(): void
    {
        $this->seed(EduVectorDemoSeeder::class);
        $this->getJson('/api/adaptive')->assertUnauthorized();
        Sanctum::actingAs(User::where('role', 'teacher')->firstOrFail());
        $this->getJson('/api/adaptive')->assertForbidden();
        Sanctum::actingAs(User::factory()->create(['role' => 'student']));
        $this->getJson('/api/adaptive')->assertOk()->assertJsonCount(0, 'topics')->assertJsonCount(0, 'recommendations');
    }
}
