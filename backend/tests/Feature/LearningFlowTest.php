<?php
namespace Tests\Feature;

use App\Models\{Course, Material, Quiz, User};
use Database\Seeders\EduVectorDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class LearningFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_student_completes_material_and_submits_quiz(): void
    {
        $this->seed(EduVectorDemoSeeder::class);
        $student = User::where('role', 'student')->firstOrFail();
        Sanctum::actingAs($student);
        $material = Material::firstOrFail();
        $quiz = Quiz::firstOrFail();
        // This test checks scoring; put its quiz in the initially accessible topic.
        $quiz->update(['topic_id'=>$material->topic_id]);
        $question = $quiz->questions()->firstOrFail();
        $option = $question->options()->where('is_correct', true)->firstOrFail();
        $this->postJson('/api/materials/'.$material->id.'/complete')->assertOk();
        $this->postJson('/api/materials/'.$material->id.'/complete')->assertOk();
        $this->assertDatabaseCount('material_progress', 1);
        $this->getJson('/api/quizzes/'.$quiz->id)->assertOk()->assertJsonMissingPath('questions.0.options.0.is_correct');
        $this->postJson('/api/quizzes/'.$quiz->id.'/submit', ['answers' => [['question_id' => $question->id, 'option_id' => $option->id]], 'score' => 0])->assertCreated()->assertJsonPath('grade', 5);
        $this->assertDatabaseCount('attempt_answers', 1);
        $this->getJson('/api/attempts')->assertOk()->assertJsonCount(1);
        $this->postJson('/api/quizzes/'.$quiz->id.'/submit', ['answers' => [['question_id' => $question->id, 'option_id' => 999999]]])->assertUnprocessable();
        $this->assertDatabaseCount('quiz_attempts', 1);
        Sanctum::actingAs(User::where('role', 'teacher')->firstOrFail());
        $this->getJson('/api/attempts')->assertOk()->assertJsonCount(1);
        Sanctum::actingAs(User::factory()->create(['role' => 'teacher']));
        $this->getJson('/api/attempts')->assertOk()->assertJsonCount(0);
        $this->getJson('/api/quizzes/'.$quiz->id)->assertForbidden();
    }

    public function test_unenrolled_student_cannot_access_learning_resources(): void
    {
        $this->seed(EduVectorDemoSeeder::class);
        Sanctum::actingAs(User::factory()->create(['role' => 'student']));
        $this->getJson('/api/quizzes/'.Quiz::firstOrFail()->id)->assertForbidden();
        $this->postJson('/api/materials/'.Material::firstOrFail()->id.'/complete')->assertForbidden();
        $this->getJson('/api/attempts')->assertOk()->assertJsonCount(0);
        $this->getJson('/api/courses/'.Course::firstOrFail()->id)->assertForbidden();
    }
}
