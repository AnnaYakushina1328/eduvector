<?php
namespace Tests\Feature;
use App\Models\{Course,User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;
class LearningInsightsTest extends TestCase
{
    use RefreshDatabase;
    public function test_route_and_teacher_analytics_are_scoped(): void
    {
        $teacher=User::factory()->create(['role'=>'teacher']);
        $student=User::factory()->create(['role'=>'student']);
        $other=User::factory()->create(['role'=>'student']);
        $course=Course::create(['title'=>'SQL','teacher_id'=>$teacher->id]);
        $course->students()->attach($student->id);
        $topic=$course->modules()->create(['title'=>'SQL','position'=>1])->topics()->create(['title'=>'SELECT','position'=>1]);
        $topic->materials()->create(['title'=>'Выборка','content'=>'SQL SELECT','type'=>'theory','difficulty'=>1]);
        Sanctum::actingAs($student);
        $this->getJson('/api/learning-route')->assertOk()->assertJsonPath('total',1)->assertJsonPath('steps.0.id',$topic->id)->assertJsonPath('steps.0.mastery',null)->assertJsonCount(1,'steps.0.actions');
        $this->getJson('/api/teaching/analytics?course_id='.$course->id)->assertForbidden();
        Sanctum::actingAs($other);
        $this->getJson('/api/learning-route')->assertOk()->assertJsonPath('total',0);
        Sanctum::actingAs($teacher);
        $this->getJson('/api/learning-route')->assertForbidden();
        $this->getJson('/api/teaching/analytics?course_id='.$course->id)->assertOk()->assertJsonCount(1,'rows')->assertJsonPath('rows.0.id',$student->id)->assertJsonPath('summary.0.known',0)->assertJsonPath('summary.0.average',null);
        Sanctum::actingAs(User::factory()->create(['role'=>'teacher']));
        $this->getJson('/api/teaching/analytics?course_id='.$course->id)->assertNotFound();
    }
}
