<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\{Course, QuizAttempt};
use App\Services\{ContentGraph, LearningRoute, RecommendationEngine};
use Illuminate\Http\Request;

class LearningInsightsController extends Controller
{
    public function route(Request $request, RecommendationEngine $engine, LearningRoute $route)
    {
        abort_unless($request->user()->role === 'student',403);
        $data=$engine->build($request->user(), automaticGraph:true);
        $sequence=app(\App\Services\StudySequence::class);
        return response()->json($sequence->route($data,$sequence->all($request->user()),$route->build($data)))->header('Cache-Control','private, no-store');
    }

    public function analytics(Request $request, RecommendationEngine $engine, ContentGraph $graph)
    {
        abort_unless($request->user()->role === 'teacher',403);
        $input = $request->validate(['course_id'=>'required|integer','group_id'=>'nullable|integer','page'=>'nullable|integer|min:1']);
        $course = Course::where('teacher_id',$request->user()->id)->findOrFail($input['course_id']);
        $students = $course->students()->where('role','student')->with('group:id,name');
        $groups = (clone $students)->get()->pluck('group')->filter()->unique('id')->values();
        if (isset($input['group_id'])) $students->where('group_id',$input['group_id']);
        $page = $students->orderBy('users.id')->paginate(30);
        $content = $graph->forCourses([$course->id]);
        $topics = collect($content['topics'])->map(fn($t)=>['id'=>$t['id'],'title'=>$t['title']])->values();
        $demoUsers=QuizAttempt::where('is_demo',true)->whereIn('user_id',$page->getCollection()->pluck('id'))->whereHas('quiz.topic.module',fn($q)=>$q->where('course_id',$course->id))->distinct()->pluck('user_id')->all();
        $rows = [];
        foreach ($page as $student) {
            $data = $engine->build($student, automaticGraph:true, scope:[$course->id], graph:$content);
            $rows[] = ['id'=>$student->id,'name'=>$student->name,'group'=>$student->group?->name,'has_demo_results'=>in_array($student->id,$demoUsers),'scores'=>collect($data['topics'])->pluck('mastery','id')->all()];
        }
        $summary = $topics->map(function($topic) use ($rows) {
            $values = collect($rows)->map(fn($row)=>$row['scores'][$topic['id']] ?? null)->filter(fn($v)=>$v!==null);
            return $topic + ['known'=>$values->count(),'weak'=>$values->filter(fn($v)=>$v<60)->count(),'average'=>$values->isEmpty()?null:round($values->avg(),1)];
        });
        return response()->json(['topics'=>$topics,'groups'=>$groups,'rows'=>$rows,'summary'=>$summary,'page'=>$page->currentPage(),'pages'=>$page->lastPage(),'total'=>$page->total()])->header('Cache-Control', 'private, no-store');
    }
}
