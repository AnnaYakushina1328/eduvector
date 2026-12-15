<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Services\CourseProgress;
use Illuminate\Http\Request;

class CourseController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $query = match ($user->role) {
            'student' => $user->courses(),
            'teacher' => $user->taughtCourses(),
            'admin' => Course::query(),
            default => abort(403),
        };
        return response()->json($query->with('teacher:id,name')->withCount('modules')->orderBy('title')->get())->header('Cache-Control', 'private, no-store');
    }

    public function show(Request $request, Course $course)
    {
        $user = $request->user();
        $allowed = match ($user->role) {
            'student' => $user->courses()->where('courses.id', $course->id)->exists(),
            'teacher' => (int) $course->teacher_id === (int) $user->id,
            'admin' => true,
            default => false,
        };
        abort_unless($allowed, 403);
        $course->load([
            'teacher:id,name',
            'modules' => fn ($q) => $q->orderBy('position')->orderBy('id'),
            'modules.topics' => fn ($q) => $q->orderBy('position')->orderBy('id'),
            'modules.topics.materials' => fn ($q) => $q->orderBy('id'),
            'modules.topics.quizzes' => fn ($q) => $q->withCount('questions')->orderBy('id'),
            'modules.topics.materials.progress' => fn ($q) => $q->where('user_id', $user->id),
        ]);
        if ($user->role === 'student') {
            app(CourseProgress::class)->annotate($course, (int) $user->id);
            foreach ($course->modules as $module) foreach ($module->topics as $topic) {
                if ($topic->locked) foreach ($topic->materials as $material) $material->makeHidden('content');
            }
        }
        return response()->json($course)->header('Cache-Control', 'private, no-store');
    }
}
