<?php

namespace App\Services;

use App\Models\Course;
use Illuminate\Support\Facades\DB;

/** Completion state for the course navigator, independent of mastery. */
class CourseProgress
{
    public const QUIZ_PASS = 60;

    public function load(Course $course, int $userId): Course
    {
        $course->load([
            'modules' => fn ($q) => $q->orderBy('position')->orderBy('id'),
            'modules.topics' => fn ($q) => $q->orderBy('position')->orderBy('id'),
            'modules.topics.materials' => fn ($q) => $q->orderBy('id'),
            'modules.topics.quizzes' => fn ($q) => $q->withCount('questions')->orderBy('id'),
            'modules.topics.materials.progress' => fn ($q) => $q->where('user_id', $userId),
        ]);
        $this->annotate($course, $userId);
        return $course;
    }

    public function annotate(Course $course, int $userId): void
    {
        $topics = $course->modules->flatMap(fn ($module) => $module->topics);
        $materials = $topics->flatMap(fn ($topic) => $topic->materials);
        $quizzes = $topics->flatMap(fn ($topic) => $topic->quizzes);
        $materialIds = $materials->pluck('id');
        $quizIds = $quizzes->pluck('id');

        $views = DB::table('material_views')->where('user_id', $userId)
            ->whereIn('material_id', $materialIds)->pluck('material_id')->flip();
        $drafts = DB::table('practice_drafts')->where('user_id', $userId)
            ->whereIn('material_id', $materialIds)->pluck('material_id')->flip();
        $submissions = DB::table('practice_submissions as s')
            ->join('practice_tasks as t', 't.id', '=', 's.practice_task_id')
            ->where('s.user_id', $userId)->whereIn('t.material_id', $materialIds)
            ->orderByDesc('s.id')->get(['t.material_id', 's.status'])
            ->unique('material_id')->keyBy('material_id');
        $attempts = DB::table('quiz_attempts')->where('user_id', $userId)
            ->whereIn('quiz_id', $quizIds)->whereNotNull('submitted_at')
            ->select('quiz_id')->selectRaw('MAX(score) AS best_score')
            ->groupBy('quiz_id')->pluck('best_score', 'quiz_id');

        foreach ($materials as $material) {
            $submission = $submissions->get($material->id);
            $done = $material->progress->contains(fn ($progress) => $progress->completed_at !== null);
            $state = match (true) {
                $done => 'completed',
                $submission?->status === 'graded' => 'failed',
                $submission?->status === 'returned' => 'returned',
                in_array($submission?->status, ['processing', 'pending'], true) => 'pending',
                $views->has($material->id) || $drafts->has($material->id) || $material->progress->isNotEmpty() => 'in_progress',
                default => 'not_started',
            };
            $material->setAttribute('learning_status', $state);
        }
        foreach ($quizzes as $quiz) {
            $best = $attempts->get($quiz->id);
            $state = match (true) {
                (int) $quiz->questions_count === 0 => 'unavailable',
                $best === null => 'not_started',
                (float) $best >= self::QUIZ_PASS => 'completed',
                default => 'failed',
            };
            $quiz->setAttribute('learning_status', $state);
            $quiz->setAttribute('best_score', $best === null ? null : (float) $best);
        }

        $completed = 0;
        $total = 0;
        $completedTopics = 0;
        $totalTopics = 0;
        $blocking = null;
        foreach ($topics as $topic) {
            $actions = collect($topic->materials->all())->concat($topic->quizzes->all())
                ->reject(fn ($item) => $item->learning_status === 'unavailable');
            $count = $actions->count();
            $done = $actions->where('learning_status', 'completed')->count();
            $started = $actions->contains(fn ($item) => $item->learning_status !== 'not_started');
            $state = match (true) {
                $count === 0 => 'empty',
                $done === $count => 'completed',
                $started => 'in_progress',
                default => 'not_started',
            };
            $topic->setAttribute('learning_status', $state);
            $topic->setAttribute('locked', $blocking !== null);
            $topic->setAttribute('blocked_by', $blocking);
            foreach (collect($topic->materials->all())->concat($topic->quizzes->all()) as $action) {
                $action->setAttribute('locked', $blocking !== null || $action->learning_status === 'unavailable');
                $action->setAttribute('blocked_by', $blocking);
            }
            if ($blocking === null && $count > 0 && $done !== $count) {
                $blocking = ['id' => $topic->id, 'title' => $topic->title];
            }
            $topic->setAttribute('learning_progress', ['completed' => $done, 'total' => $count]);
            $completed += $done;
            $total += $count;
            $completedTopics += (int) ($state === 'completed');
            $totalTopics += (int) ($count > 0);
        }
        $course->setAttribute('learning_progress', [
            'completed' => $completed,
            'total' => $total,
            'completed_topics' => $completedTopics,
            'total_topics' => $totalTopics,
            'percent' => $total ? (int) round(100 * $completed / $total) : 0,
        ]);
    }
}
