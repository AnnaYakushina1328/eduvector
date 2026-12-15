<?php
namespace Tests\Feature;

use App\Models\{Course, Topic, Quiz, User, Question, Material, TopicRelation};
use Database\Seeders\{EduVectorDemoSeeder, ExpandedCurriculumSeeder};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TeachingTest extends TestCase
{
    use RefreshDatabase;

    public function test_teacher_manages_content_but_admin_controls_enrollment(): void
    {
        $this->seed(EduVectorDemoSeeder::class);
        $teacher=User::where('role','teacher')->firstOrFail();
        $student=User::where('role','student')->firstOrFail();
        Sanctum::actingAs($teacher);
        $this->getJson('/api/teaching')->assertOk()->assertJsonCount(1,'courses');
        $this->postJson('/api/teaching/content/courses',['title'=>'Запрет'])->assertForbidden();
        $admin=User::where('role','admin')->firstOrFail();
        Sanctum::actingAs($admin);
        $course=$this->postJson('/api/admin/courses',['title'=>'Новая дисциплина','teacher_id'=>$teacher->id])->assertCreated()->json('id');
        Sanctum::actingAs($teacher);
        $this->getJson('/api/teaching')->assertOk()->assertJsonCount(2,'courses')->assertJsonMissingPath('students');
        $module=$this->postJson('/api/teaching/content/modules',['title'=>'Модуль','course_id'=>$course,'position'=>1])->assertCreated()->json('id');
        $topic=$this->postJson('/api/teaching/content/topics',['title'=>'Тема','module_id'=>$module,'position'=>1])->assertCreated()->json('id');
        $material=$this->postJson('/api/teaching/content/materials',['title'=>'Материал','topic_id'=>$topic,'type'=>'theory','difficulty'=>1,'content'=>'Текст'])->assertCreated()->json('id');
        $quiz=$this->postJson('/api/teaching/content/quizzes',['title'=>'Тест','topic_id'=>$topic])->assertCreated()->json('id');
        $question=$this->postJson("/api/teaching/quizzes/$quiz/questions",['text'=>'2+2','position'=>1,'options'=>['4','3'],'correct'=>0])->assertOk()->json('id');
        $this->assertDatabaseHas('question_options',['question_id'=>$question,'text'=>'4','is_correct'=>true]);
        $this->putJson("/api/teaching/content/materials/$material",['title'=>'Новый материал','type'=>'practice','difficulty'=>2,'content'=>'Задание'])->assertOk();
        Sanctum::actingAs($student);
        $this->getJson("/api/courses/$course")->assertForbidden();
        Sanctum::actingAs($teacher);
        $this->putJson("/api/teaching/courses/$course/enrollment",['student_id'=>$student->id,'enrolled'=>true])->assertForbidden();
        Sanctum::actingAs($student);
        $this->getJson("/api/courses/$course")->assertForbidden();
        Sanctum::actingAs($admin);
        $this->postJson("/api/admin/courses/$course/enroll-group",['group_id'=>$student->group_id])->assertOk()->assertJsonPath('added',1);
        Sanctum::actingAs($student);
        $this->getJson('/api/courses')->assertOk()->assertJsonFragment(['id'=>$course,'title'=>'Новая дисциплина']);
        $this->getJson("/api/courses/$course")->assertOk()
            ->assertJsonPath('modules.0.id',$module)
            ->assertJsonPath('modules.0.topics.0.id',$topic)
            ->assertJsonPath('modules.0.topics.0.materials.0.title','Новый материал')
            ->assertJsonPath('modules.0.topics.0.materials.0.content','Задание')
            ->assertJsonPath('modules.0.topics.0.quizzes.0.id',$quiz);
        $this->getJson("/api/quizzes/$quiz")->assertOk()->assertJsonMissingPath('questions.0.options.0.is_correct');
        $this->getJson('/api/teaching')->assertForbidden();
        $this->postJson('/api/teaching/content/courses',['title'=>'Запрет'])->assertForbidden();
        Sanctum::actingAs($teacher);
        $this->putJson("/api/teaching/courses/$course/enrollment",['student_id'=>$student->id,'enrolled'=>false])->assertForbidden();
        Sanctum::actingAs($student);
        $this->getJson("/api/courses/$course")->assertOk();
        $this->assertDatabaseHas('course_enrollments',['course_id'=>$course,'user_id'=>$student->id]);
        Sanctum::actingAs($teacher);
        $this->deleteJson("/api/teaching/content/courses/$course")->assertForbidden();
        $this->assertDatabaseHas('courses',['id'=>$course]);
    }

    public function test_teacher_cannot_modify_foreign_courses_or_used_tests_or_create_cycles(): void
    {
        $this->seed(EduVectorDemoSeeder::class);
        $course=Course::firstOrFail(); $quiz=Quiz::firstOrFail();
        $student=User::where('role','student')->firstOrFail();
        Sanctum::actingAs(User::factory()->create(['role'=>'teacher']));
        $this->getJson('/api/teaching')->assertOk()->assertJsonCount(0,'courses');
        $this->putJson("/api/teaching/content/courses/$course->id",['title'=>'Чужая'])->assertForbidden();
        $this->postJson('/api/teaching/content/modules',['title'=>'Чужой','position'=>1,'course_id'=>$course->id])->assertForbidden();
        Sanctum::actingAs(User::where('role','teacher')->firstOrFail());
        $quiz->attempts()->create(['user_id'=>$student->id,'correct_count'=>1,'question_count'=>1,'score'=>100,'submitted_at'=>now()]);
        $this->postJson("/api/teaching/quizzes/$quiz->id/questions",['text'=>'Новый','position'=>2,'options'=>['A','B'],'correct'=>0])->assertStatus(409);
        $this->deleteJson("/api/teaching/content/quizzes/$quiz->id")->assertStatus(409);
        $this->deleteJson("/api/teaching/content/courses/$course->id")->assertForbidden();
        $first=Topic::where('title','Переменные')->firstOrFail();
        $last=Topic::where('title','Циклы')->firstOrFail();
        $this->putJson("/api/teaching/topics/$first->id/prerequisite",['prerequisite_id'=>$last->id,'linked'=>true])->assertUnprocessable();
    }

    public function test_expanded_curriculum_is_repeatable_and_preserves_attempts(): void
    {
        $this->seed(EduVectorDemoSeeder::class);
        $quiz=Quiz::firstOrFail(); $student=User::where('role','student')->firstOrFail();
        $quiz->attempts()->create(['user_id'=>$student->id,'correct_count'=>1,'question_count'=>1,'score'=>100,'submitted_at'=>now()]);
        $this->seed(ExpandedCurriculumSeeder::class);
        $this->seed(ExpandedCurriculumSeeder::class);
        $this->assertEquals(6,Course::count());
        $this->assertEquals(30,Topic::count());
        $this->assertEquals(66,Material::count());
        $this->assertEquals(31,Quiz::count());
        $this->assertEquals(151,Question::count());
        $this->assertEquals(31,TopicRelation::count());
        $this->assertEquals(6,$student->courses()->count());
        $this->assertEquals(1,$quiz->questions()->count());
        $this->assertDatabaseCount('quiz_attempts',1);
        $this->assertTrue(Question::with('options')->get()->every(fn($q)=>$q->options->count()===3 && $q->options->where('is_correct',true)->count()===1));
    }
}
