<?php

namespace Tests\Feature;

use App\Models\{Quiz, User};
use Database\Seeders\EduVectorDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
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
        $before = app(\App\Services\RecommendationEngine::class)->build($student);
        $this->assertCount(3, $before['topics']);
        $this->assertCount(2, $before['edges']);
        $this->getJson('/api/adaptive')->assertOk()->assertJsonCount(3, 'topics');
        $this->assertNull(collect($before['topics'])->firstWhere('id', $topic->id)['mastery']);
        $quiz->attempts()->create(['user_id' => $student->id, 'correct_count' => 0, 'question_count' => 1, 'score' => 0, 'submitted_at' => now()->subMinute()]);
        $weak = app(\App\Services\RecommendationEngine::class)->build($student);
        $this->assertEquals(0, collect($weak['topics'])->firstWhere('id', $topic->id)['mastery']);
        $this->assertTrue(collect($weak['recommendations'])->contains(fn ($r) => str_contains($r['reason'], 'Предшествующая тема')));
        $quiz->attempts()->create(['user_id' => $student->id, 'correct_count' => 1, 'question_count' => 1, 'score' => 100, 'submitted_at' => now()]);
        $after = $this->getJson('/api/adaptive')->assertOk()->json();
        $this->assertEquals(48, collect($after['topics'])->firstWhere('id', $topic->id)['mastery']);
        $this->assertEquals(60, collect($after['topics'])->firstWhere('id', $topic->id)['test_score']);
    }

    public function test_practice_scores_update_mastery_without_quizzes(): void
    {
        $this->seed(EduVectorDemoSeeder::class);
        $student = User::where('role','student')->firstOrFail();
        $material = \App\Models\Material::where('type','practice')->firstOrFail();
        $task = DB::table('practice_tasks')->insertGetId(['material_id'=>$material->id,'language'=>'text','starter'=>'','cases'=>'[]','created_at'=>now(),'updated_at'=>now()]);
        $add = fn ($status,$score,$user) => DB::table('practice_submissions')->insertGetId(['practice_task_id'=>$task,'user_id'=>$user,'code'=>'demo','status'=>$status,'score'=>$score,'created_at'=>now(),'updated_at'=>now()]);
        Sanctum::actingAs($student);
        $node = fn () => collect($this->getJson('/api/adaptive')->assertOk()->json('topics'))->firstWhere('id',$material->topic_id);
        $this->assertNull($node()['mastery']);
        $add('graded',20,$student->id);
        $add('pending',null,$student->id);
        $add('graded',100,User::factory()->create(['role'=>'student'])->id);
        $this->assertEquals(20,$node()['practice_score']);
        $this->assertEquals(16,$node()['mastery']);
        $add('graded',100,$student->id);
        $this->assertEquals(80,$node()['mastery']);
        $this->assertEquals(1,$node()['practice_tasks_used']);
        $legacy = app(\App\Services\RecommendationEngine::class)->build($student,true,.8,.85,false);
        $this->assertNull(collect($legacy['topics'])->firstWhere('id',$material->topic_id)['mastery']);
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
