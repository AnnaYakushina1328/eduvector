<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\{Material, MaterialProgress, Quiz, QuizAttempt};
use App\Services\StudySequence;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, Crypt};
use Illuminate\Validation\ValidationException;

class LearningController extends Controller
{
    public function complete(Request $request, Material $material)
    {
        app(StudySequence::class)->assertOpen($request->user(), $material);
        abort_unless($material->type === 'theory', 422, 'Практика засчитывается после проверки решения.');
        $now = now();
        MaterialProgress::upsert([['material_id' => $material->id, 'user_id' => $request->user()->id, 'completed_at' => $now]], ['material_id', 'user_id'], ['completed_at']);
        return response()->json(['completed' => true]);
    }

    public function quiz(Request $request, Quiz $quiz)
    {
        app(StudySequence::class)->assertOpen($request->user(), $quiz);
        $quiz->load(['questions' => fn ($q) => $q->orderBy('position')->orderBy('id'), 'questions.options']);
        $limit=(int)$quiz->question_limit;
        if ($limit > 0 && $limit < $quiz->questions->count()) {
            $questions=$quiz->questions->shuffle()->take($limit)->values();
            $quiz->setRelation('questions',$questions);
            $quiz->setAttribute('selection_token',Crypt::encryptString(json_encode(['quiz'=>$quiz->id,'user'=>$request->user()->id,'ids'=>$questions->pluck('id')->all(),'expires'=>now()->addHours(2)->timestamp],JSON_THROW_ON_ERROR)));
        }
        return response()->json($quiz)->header('Cache-Control','private, no-store');
    }

    public function submit(Request $request, Quiz $quiz)
    {
        app(StudySequence::class)->assertOpen($request->user(), $quiz);
        $input = $request->validate(['answers' => 'required|array', 'answers.*.question_id' => 'required|integer|distinct', 'answers.*.option_id' => 'required|integer', 'selection_token'=>'nullable|string|max:20000']);
        return DB::transaction(function () use ($request, $quiz, $input) {
        $quiz=$quiz->newQuery()->whereKey($quiz->id)->lockForUpdate()->firstOrFail();
        $questions = $quiz->questions()->with('options')->get();
        $limit=(int)$quiz->question_limit;
        if ($limit>0 && $limit<$questions->count()) {
            try { $selection=json_decode(Crypt::decryptString($input['selection_token']??''),true,512,JSON_THROW_ON_ERROR); }
            catch (\Throwable $e) { throw ValidationException::withMessages(['answers'=>'Обновите тест: набор вопросов недействителен.']); }
            $ids=$selection['ids']??[];
            if (($selection['quiz']??null)!==$quiz->id || ($selection['user']??null)!==$request->user()->id || ($selection['expires']??0)<now()->timestamp || count($ids)!==$limit || count(array_unique($ids))!==$limit) {
                throw ValidationException::withMessages(['answers'=>'Обновите тест: набор вопросов недействителен.']);
            }
            $questions=$questions->whereIn('id',$ids)->values();
            if($questions->count()!==$limit) throw ValidationException::withMessages(['answers'=>'Состав теста изменился. Обновите страницу.']);
        }
        $answers = collect($input['answers'])->keyBy('question_id');
        if ($questions->isEmpty() || $answers->count() !== $questions->count()) {
            throw ValidationException::withMessages(['answers' => 'Ответьте на все вопросы теста.']);
        }
        $rows = [];
        foreach ($questions as $question) {
            $option = $question->options->firstWhere('id', $answers->get($question->id)['option_id'] ?? null);
            if (!$option) {
                throw ValidationException::withMessages(['answers' => 'Вариант ответа не относится к вопросу.']);
            }
            $rows[] = ['question_id' => $question->id, 'question_option_id' => $option->id, 'is_correct' => $option->is_correct];
        }
        $correct = count(array_filter($rows, fn ($row) => $row['is_correct']));
        $score = round(100 * $correct / count($rows), 2);
        $attempt = DB::transaction(function () use ($request, $quiz, $rows, $correct, $score) {
            $attempt = $quiz->attempts()->create(['user_id' => $request->user()->id, 'correct_count' => $correct, 'question_count' => count($rows), 'score' => $score, 'submitted_at' => now()]);
            $attempt->answers()->createMany($rows);
            return $attempt;
        });
        return response()->json($this->graded($attempt), 201);
        });
    }

    public function materialNavigation(Request $request, Material $material)
    {
        return response()->json(app(StudySequence::class)->navigation($request->user(), $material))->header('Cache-Control','private, no-store');
    }

    public function quizNavigation(Request $request, Quiz $quiz)
    {
        return response()->json(app(StudySequence::class)->navigation($request->user(), $quiz))->header('Cache-Control','private, no-store');
    }

    private function graded(QuizAttempt $attempt): array
    {
        $score = $attempt->score;
        return [...$attempt->toArray(), 'grade' => match (true) { $score >= 90 => 5, $score >= 75 => 4, $score >= 60 => 3, default => 2 }];
    }

    public function history(Request $request)
    {
        $user = $request->user();
        $query = QuizAttempt::query()->whereNotNull('submitted_at')->with(['quiz.topic.module.course', 'user:id,name']);
        if ($user->role === 'student') {
            $query->where('user_id', $user->id);
        } elseif ($user->role === 'teacher') {
            $query->whereHas('quiz.topic.module.course', fn ($q) => $q->where('teacher_id', $user->id));
        } else {
            abort_unless($user->role === 'admin', 403);
        }
        return response()->json($query->latest('submitted_at')->orderByDesc('id')->get()->map(fn ($attempt) => $this->graded($attempt)));
    }
    public function practiceHistory(Request $request)
    {
        $user=$request->user();
        $q=DB::table('practice_submissions as s')->join('practice_tasks as p','p.id','=','s.practice_task_id')->join('materials as m','m.id','=','p.material_id')->join('topics as t','t.id','=','m.topic_id')->join('modules as mo','mo.id','=','t.module_id')->join('courses as c','c.id','=','mo.course_id')->join('users as u','u.id','=','s.user_id');
        if($user->role==='student') $q->where('s.user_id',$user->id);
        elseif($user->role==='teacher') $q->where('c.teacher_id',$user->id);
        else abort_unless($user->role==='admin',403);
        $rows=$q->select('s.id','s.status','s.score','s.feedback','s.created_at','s.updated_at','m.id as material_id','m.title as material','c.id as course_id','c.title as course','u.id as user_id','u.name as student')->orderByDesc('s.created_at')->orderByDesc('s.id')->get();
        return response()->json($rows)->header('Cache-Control','private, no-store');
    }
}
