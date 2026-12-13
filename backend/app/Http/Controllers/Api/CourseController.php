<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Course;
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
        return response()->json($course->load([
            'teacher:id,name',
            'modules' => fn ($q) => $q->orderBy('position')->orderBy('id'),
            'modules.topics' => fn ($q) => $q->orderBy('position')->orderBy('id'),
            'modules.topics.materials' => fn ($q) => $q->orderBy('id'),
            'modules.topics.quizzes',
            'modules.topics.materials.progress' => fn ($q) => $q->where('user_id', $user->id),
        ]))->header('Cache-Control', 'private, no-store');
    }
}
