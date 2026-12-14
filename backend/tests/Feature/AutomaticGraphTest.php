<?php
namespace Tests\Feature;
use App\Models\{Course, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;
class AutomaticGraphTest extends TestCase
{
    use RefreshDatabase;
    public function test_content_graph_is_shared_by_teacher_and_student_and_recomputed(): void
    {
        $teacher=User::factory()->create(['role'=>'teacher']);
        $student=User::factory()->create(['role'=>'student']);
        $course=Course::create(['title'=>'SQL','teacher_id'=>$teacher->id]);
        $course->students()->attach($student->id);
        $module=$course->modules()->create(['title'=>'SQL','position'=>1]);
        $first=$module->topics()->create(['title'=>'SQL SELECT','position'=>1]);
        $next=$module->topics()->create(['title'=>'SQL JOIN','position'=>2]);
        $first->materials()->create(['title'=>'SELECT','content'=>'SQL SELECT таблица выборка данные','type'=>'theory','difficulty'=>1]);
        $material=$next->materials()->create(['title'=>'JOIN','content'=>'SQL SELECT таблица выборка данные JOIN','type'=>'theory','difficulty'=>2]);
        $quiz=$next->quizzes()->create(['title'=>'JOIN']);
        $quiz->attempts()->create(['user_id'=>$student->id,'score'=>0,'correct_count'=>0,'question_count'=>1,'submitted_at'=>now()]);
        $this->assertDatabaseCount('topic_relations',0);
        Sanctum::actingAs($teacher);
        $this->getJson('/api/teaching/graph')->assertOk()->assertJsonCount(1,'edges')->assertJsonPath('edges.0.source',$first->id)->assertJsonPath('edges.0.target',$next->id);
        Sanctum::actingAs($student);
        $result=$this->getJson('/api/adaptive')->assertOk()->assertJsonCount(1,'edges')->assertJsonPath('edges.0.source',$first->id)->json();
        $this->assertTrue(collect($result['recommendations'])->contains(fn($r)=>str_contains($r['reason'],'Предшествующая тема')));
        $this->getJson('/api/teaching/graph')->assertForbidden();
        Sanctum::actingAs(User::factory()->create(['role'=>'teacher']));
        $this->getJson('/api/teaching/graph')->assertOk()->assertJsonCount(0,'edges')->assertJsonCount(0,'topics');
        Sanctum::actingAs($teacher);
        $this->putJson('/api/teaching/content/materials/'.$material->id,['title'=>'JOIN','content'=>'палитра композиция','type'=>'theory','difficulty'=>2])->assertOk();
        $this->getJson('/api/teaching/graph')->assertOk()->assertJsonCount(0,'edges');
        Sanctum::actingAs($student);
        $this->getJson('/api/adaptive')->assertOk()->assertJsonCount(0,'edges');
        $this->assertDatabaseCount('topic_relations',0);
    }
}
