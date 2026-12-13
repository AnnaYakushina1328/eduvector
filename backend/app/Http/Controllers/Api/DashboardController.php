<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\{Course, Group, User};
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __invoke(Request $request)
    {
        $user = $request->user();
        $query = match ($user->role) {
            'student' => $user->courses(),
            'teacher' => $user->taughtCourses(),
            'admin' => Course::query(),
            default => abort(403),
        };
        $courses = $query->with('teacher:id,name')->withCount('modules')->orderBy('title')->get();
        $stats = ['Дисциплины' => $courses->count(), 'Учебные модули' => $courses->sum('modules_count')];
        if ($user->role === 'admin') {
            $stats['Пользователи'] = User::count();
            $stats['Группы'] = Group::count();
        } elseif ($user->role === 'student') {
            $stats['Попытки тестирования'] = $user->attempts()->count();
        }
        return response()->json(['stats' => $stats, 'courses' => $courses]);
    }
}
