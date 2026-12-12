<?php

namespace Tests\Feature;

use App\Models\{Course, Group, Module, Topic, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LearningSchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_student_enrollment_and_topic_prerequisites(): void
    {
        $group = Group::create(['name' => 'Test group']);
        $student = User::factory()->create();
        $student->forceFill(['group_id' => $group->id])->save();
        $teacher = User::factory()->create();
        $teacher->forceFill(['role' => 'teacher'])->save();
        $course = Course::create(['teacher_id' => $teacher->id, 'title' => 'Test course']);
        $course->students()->attach($student);
        $module = Module::create(['course_id' => $course->id, 'title' => 'Test module']);
        $first = Topic::create(['module_id' => $module->id, 'title' => 'First']);
        $second = Topic::create(['module_id' => $module->id, 'title' => 'Second']);
        $second->prerequisites()->attach($first);
        $this->assertTrue($student->courses()->first()->is($course));
        $this->assertTrue($student->group->is($group));
        $this->assertTrue($second->prerequisites()->first()->is($first));
        $this->assertTrue($course->teacher->is($teacher));
    }
}
