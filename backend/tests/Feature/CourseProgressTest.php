<?php

namespace Tests\Feature;

use App\Models\{Course, Material, MaterialProgress, Quiz, QuizAttempt, Topic, User};
use Database\Seeders\EduVectorDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CourseProgressTest extends TestCase
{
    use RefreshDatabase;

    public function test_completion_is_based_on_saved_results_for_the_current_student(): void
    {
        $this->seed(EduVectorDemoSeeder::class);
        $student = User::where('role', 'student')->firstOrFail();
        $other = User::factory()->create(['role' => 'student']);
        $course = Course::firstOrFail();
        $course->students()->syncWithoutDetaching([$other->id]);
        $theory = Material::where('title', 'let и const')->firstOrFail();
        $practice = Material::where('title', 'Практика: переменные')->firstOrFail();
        $quiz = Quiz::where('title', 'Проверка знаний: циклы')->firstOrFail();
        $topic = Topic::findOrFail($theory->topic_id);
        $emptyQuiz = Quiz::create(['topic_id' => $topic->id, 'title' => 'Пустой тест']);

        MaterialProgress::create(['user_id' => $other->id, 'material_id' => $theory->id, 'completed_at' => now()]);
        $attempt = fn ($user, $score) => QuizAttempt::create([
            'user_id' => $user->id, 'quiz_id' => $quiz->id, 'score' => $score,
            'correct_count' => $score >= 60 ? 1 : 0, 'question_count' => 1, 'submitted_at' => now(),
        ]);
        $attempt($other, 100);
        Sanctum::actingAs($student);
        $load = function () use ($course) {
            $data = $this->getJson('/api/courses/'.$course->id)->assertOk()->json();
            $topics = collect($data['modules'])->pluck('topics')->flatten(1);
            return [$data['learning_progress'], $topics->keyBy('id'), $topics->pluck('materials')->flatten(1)->keyBy('id'), $topics->pluck('quizzes')->flatten(1)->keyBy('id')];
        };
        [$progress, $topics, $materials, $quizzes] = $load();
        $this->assertSame(0, $progress['completed']);
        $this->assertSame(7, $progress['total']);
        $this->assertSame('not_started', $materials[$theory->id]['learning_status']);
        $this->assertSame('not_started', $quizzes[$quiz->id]['learning_status']);
        $this->assertSame('unavailable', $quizzes[$emptyQuiz->id]['learning_status']);
        $this->getJson('/api/materials/'.$theory->id.'/workspace')->assertOk();
        [, $topics, $materials] = $load();
        $this->assertSame('in_progress', $materials[$theory->id]['learning_status']);
        $this->assertSame('in_progress', $topics[$topic->id]['learning_status']);
        $this->postJson('/api/materials/'.$theory->id.'/complete')->assertOk();
        $taskId = DB::table('practice_tasks')->insertGetId([
            'material_id' => $practice->id, 'language' => 'text', 'starter' => '', 'cases' => '[]', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $submissionId = DB::table('practice_submissions')->insertGetId([
            'practice_task_id' => $taskId, 'user_id' => $student->id, 'code' => 'test', 'status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $attempt($student, 0);
        [$progress, , $materials, $quizzes] = $load();
        $this->assertSame(1, $progress['completed']);
        $this->assertSame('completed', $materials[$theory->id]['learning_status']);
        $this->assertSame('pending', $materials[$practice->id]['learning_status']);
        $this->assertSame('failed', $quizzes[$quiz->id]['learning_status']);
        DB::table('practice_submissions')->where('id', $submissionId)->update(['status' => 'graded', 'score' => 25]);
        [, , $materials] = $load();
        $this->assertSame('failed', $materials[$practice->id]['learning_status']);
        DB::table('practice_submissions')->where('id', $submissionId)->update(['status' => 'graded', 'score' => 100]);
        MaterialProgress::create(['user_id' => $student->id, 'material_id' => $practice->id, 'completed_at' => now()]);
        $attempt($student, 100);
        $attempt($student, 0);
        [$progress, $topics, $materials, $quizzes] = $load();
        $this->assertSame(3, $progress['completed']);
        $this->assertSame(43, $progress['percent']);
        $this->assertSame(1, $progress['completed_topics']);
        $this->assertSame('completed', $topics[$topic->id]['learning_status']);
        $this->assertSame('completed', $materials[$practice->id]['learning_status']);
        $this->assertSame('completed', $quizzes[$quiz->id]['learning_status']);
        Sanctum::actingAs(User::where('role', 'teacher')->firstOrFail());
        $this->getJson('/api/courses/'.$course->id)->assertOk()->assertJsonMissingPath('learning_progress');
    }
}
