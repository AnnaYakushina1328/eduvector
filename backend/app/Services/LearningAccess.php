<?php
namespace App\Services;

use App\Models\{Course, User};

class LearningAccess
{
    public static function student(User $user, Course $course): void
    {
        abort_unless($user->role === 'student' && $user->courses()->where('courses.id', $course->id)->exists(), 403);
    }
}
