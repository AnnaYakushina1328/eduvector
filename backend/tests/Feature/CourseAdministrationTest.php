<?php
namespace Tests\Feature;

use App\Models\{Course, Group, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CourseAdministrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_admin_creates_courses_and_assigns_active_teachers(): void
    {
        $admin=User::factory()->create(['role'=>'admin']);
        $teacher=User::factory()->create(['role'=>'teacher']);
        $blocked=User::factory()->create(['role'=>'teacher','blocked_at'=>now()]);
        $student=User::factory()->create(['role'=>'student']);
        $body=['title'=>'Новая дисциплина','description'=>'Описание','teacher_id'=>$teacher->id];
        foreach ([$teacher,$student] as $user) {
            Sanctum::actingAs($user);
            $this->postJson('/api/admin/courses',$body)->assertForbidden();
            $this->postJson('/api/teaching/content/courses',$body)->assertForbidden();
        }
        Sanctum::actingAs($admin);
        foreach ([$blocked->id,$student->id,$admin->id] as $id) {
            $this->postJson('/api/admin/courses',array_replace($body,['teacher_id'=>$id]))->assertUnprocessable()->assertJsonValidationErrors('teacher_id');
        }
        $this->postJson('/api/admin/courses',['title'=>'Без преподавателя'])->assertUnprocessable();
        $id=$this->postJson('/api/admin/courses',$body)->assertCreated()->assertJsonPath('teacher.id',$teacher->id)->assertJsonPath('students_count',0)->json('id');
        $this->assertDatabaseCount('courses',1);
        Sanctum::actingAs($teacher);
        $this->getJson('/api/teaching')->assertOk()->assertJsonPath('courses.0.id',$id)->assertJsonMissingPath('students');
        $this->putJson("/api/teaching/content/courses/$id",['title'=>'Уточнённое название','teacher_id'=>$blocked->id])->assertOk();
        $this->assertDatabaseHas('courses',['id'=>$id,'teacher_id'=>$teacher->id,'title'=>'Уточнённое название']);
        $this->deleteJson("/api/teaching/content/courses/$id")->assertForbidden();
    }

    public function test_batch_enrollment_is_admin_only_and_idempotent(): void
    {
        $admin=User::factory()->create(['role'=>'admin']);
        $teacher=User::factory()->create(['role'=>'teacher']);
        $groups=[Group::create(['name'=>'A']),Group::create(['name'=>'B'])];
        $students=array_map(fn($g)=>User::factory()->create(['role'=>'student','group_id'=>$g->id]),$groups);
        User::factory()->create(['role'=>'student','group_id'=>$groups[0]->id,'blocked_at'=>now()]);
        User::factory()->create(['role'=>'student']);
        $courses=[Course::create(['title'=>'A','teacher_id'=>$teacher->id]),Course::create(['title'=>'B','teacher_id'=>$teacher->id])];
        $body=['group_ids'=>array_map(fn($g)=>$g->id,$groups),'course_ids'=>array_map(fn($c)=>$c->id,$courses)];
        Sanctum::actingAs($teacher);
        $this->postJson('/api/admin/enroll-batch',$body)->assertForbidden();
        $this->putJson('/api/teaching/courses/'.$courses[0]->id.'/enrollment',['student_id'=>$students[0]->id,'enrolled'=>true])->assertForbidden();
        $this->assertDatabaseCount('course_enrollments',0);
        Sanctum::actingAs($admin);
        $this->postJson('/api/admin/enroll-batch',$body)->assertOk()->assertJsonPath('added',4)->assertJsonPath('students',2);
        $this->postJson('/api/admin/enroll-batch',$body)->assertOk()->assertJsonPath('added',0);
        $this->assertDatabaseCount('course_enrollments',4);
        Sanctum::actingAs($teacher);
        $this->putJson('/api/teaching/courses/'.$courses[0]->id.'/enrollment',['student_id'=>$students[0]->id,'enrolled'=>false])->assertForbidden();
        $this->getJson('/api/teaching')->assertOk()->assertJsonPath('courses.0.students_count',2)->assertJsonMissingPath('students');
        $this->assertDatabaseCount('course_enrollments',4);
        Sanctum::actingAs($students[0]);
        $this->getJson('/api/courses/'.$courses[0]->id)->assertOk();
        $this->postJson('/api/admin/enroll-batch',$body)->assertForbidden();
        $url='/api/admin/courses/'.$courses[0]->id.'/enrollment';
        $change=['student_id'=>$students[0]->id,'enrolled'=>false];
        $this->putJson($url,$change)->assertForbidden();
        Sanctum::actingAs($teacher);
        $this->putJson($url,$change)->assertForbidden();
        Sanctum::actingAs($admin);
        $this->putJson($url,$change)->assertOk()->assertJsonPath('changed',1)->assertJsonPath('total',1);
        $this->putJson($url,$change)->assertOk()->assertJsonPath('changed',0);
        $this->assertDatabaseCount('course_enrollments',3);
        Sanctum::actingAs($students[0]);
        $this->getJson('/api/courses/'.$courses[0]->id)->assertForbidden();
        Sanctum::actingAs($admin);
        $this->putJson($url,array_replace($change,['enrolled'=>true]))->assertOk()->assertJsonPath('changed',1);
        $this->assertDatabaseCount('course_enrollments',4);
    }
}
