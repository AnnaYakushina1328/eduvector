<?php
namespace Tests\Feature;

use App\Models\{Course, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CourseAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_student_only_sees_enrolled_courses(): void
    {
        $student = User::factory()->create(['role' => 'student']);
        $teacher = User::factory()->create(['role' => 'teacher']);
        $visible = Course::create(['title' => 'Visible', 'teacher_id' => $teacher->id]);
        $hidden = Course::create(['title' => 'Hidden', 'teacher_id' => $teacher->id]);
        $visible->students()->attach($student);
        Sanctum::actingAs($student);
        $this->getJson('/api/courses')->assertOk()->assertJsonCount(1)->assertJsonPath('0.id', $visible->id);
        $this->getJson('/api/courses/'.$visible->id)->assertOk();
        $this->getJson('/api/courses/'.$hidden->id)->assertForbidden();
    }
}
