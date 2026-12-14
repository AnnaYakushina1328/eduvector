<?php

namespace App\Services;

use App\Models\{MaterialProgress, QuizAttempt, Topic, User};
use Illuminate\Support\Facades\DB;

class RecommendationEngine
{
    public function build(User $user, bool $useGraph = true, float $testWeight = .8, float $decay = .85, bool $usePractice = true, bool $automaticGraph = false, ?array $scope = null, ?array $graph = null): array
    {
        if ($testWeight < 0 || $testWeight > 1 || $decay < 0 || $decay > 1) {
            throw new \InvalidArgumentException("Weights must be between zero and one.");
        }
        $courseIds = $user->courses()->pluck('courses.id');
        if ($scope !== null) $courseIds = $courseIds->intersect($scope)->values();
        $topics = Topic::query()->whereHas('module', fn ($q) => $q->whereIn('course_id', $courseIds))
            ->with(['module.course', 'materials', 'quizzes:id,topic_id,title', 'prerequisites:id'])
            ->orderBy('module_id')->orderBy('position')->orderBy('id')->get()->keyBy('id');
        $inferred = $automaticGraph ? ($graph ?? app(ContentGraph::class)->forCourses($courseIds))['edges'] : [];
        $inferredParents = collect($inferred)->groupBy('target');
        $attempts = QuizAttempt::query()->where('user_id', $user->id)->whereNotNull('submitted_at')
            ->whereHas('quiz', fn ($q) => $q->whereIn('topic_id', $topics->keys()))
            ->with('quiz:id,topic_id')->latest('submitted_at')->orderByDesc('id')->get()->groupBy(fn ($a) => $a->quiz->topic_id);
        $completed = MaterialProgress::where('user_id', $user->id)->whereNotNull('completed_at')
            ->whereIn('material_id', $topics->flatMap(fn ($t) => $t->materials->pluck('id')))->pluck('material_id')->flip();
        // Latest graded submission per task; pending submissions and other users never count.
        $practice = collect();
        if ($usePractice) {
            $practice = DB::table('practice_submissions as s')
                ->join('practice_tasks as t', 't.id', '=', 's.practice_task_id')
                ->join('materials as m', 'm.id', '=', 't.material_id')
                ->where('s.user_id', $user->id)->where('s.status', 'graded')->whereNotNull('s.score')
                ->where('m.type', 'practice')->whereIn('m.topic_id', $topics->keys())
                ->orderByDesc('s.created_at')->orderByDesc('s.id')
                ->get(['s.practice_task_id', 's.score', 'm.topic_id'])
                ->unique('practice_task_id')->groupBy('topic_id');
        }
        $nodes = []; $edges = []; $parents = []; $needs = [];
        foreach ($topics as $topic) {
            $recent = $attempts->get($topic->id, collect())->take(3)->values();
            $weight = 0; $sum = 0;
            foreach ($recent as $i => $attempt) {
                $w = 3 - $i; $weight += $w; $sum += $w * $attempt->score;
            }
            $test = $weight ? $sum / $weight : null;
            $count = $topic->materials->count();
            $done = $topic->materials->filter(fn ($m) => $completed->has($m->id))->count();
            $progress = $count ? 100 * $done / $count : null;
            $mastery = $test === null ? null : ($progress === null ? $test : $testWeight * $test + (1 - $testWeight) * $progress);
            $graded = $practice->get($topic->id, collect());
            $practical = $graded->avg('score');
            if ($practical !== null) {
                // Preserve the original test/progress model when practice is absent.
                // With both forms of evidence: 5:3 assessment weights; progress remains 20% by default.
                $assessment = $test === null ? $practical : (.625 * $test + .375 * $practical);
                $mastery = $progress === null ? $assessment : $testWeight * $assessment + (1 - $testWeight) * $progress;
            }
            $nodes[$topic->id] = ['id' => $topic->id, 'title' => $topic->title, 'course_id' => $topic->module->course_id,
                'course' => $topic->module->course->title, 'test_score' => $test === null ? null : round($test, 2),
                'mastery' => $mastery === null ? null : round($mastery, 2), 'progress' => $progress === null ? null : round($progress, 2),
                'practice_score' => $practical === null ? null : round($practical, 2), 'practice_tasks_used' => $graded->count(),
                'attempts_used' => $recent->count(), 'quizzes' => $topic->quizzes->toArray()];
            $parents[$topic->id] = $automaticGraph ? $inferredParents->get($topic->id, collect())->pluck('source')->all() : $topic->prerequisites->pluck('id')->filter(fn ($id) => $topics->has($id))->values()->all();
            foreach ($parents[$topic->id] as $id) $edges[] = ['source' => $id, 'target' => $topic->id];
            if ($mastery !== null && $mastery < 80) $needs[$topic->id] = ['weight' => (100 - $mastery) / 100, 'reason' => $practical !== null && $practical < 60 ? 'Низкий результат практических заданий; требуется повторение темы.' : 'Низкий уровень освоения текущей темы.'];
            elseif ($mastery === null) $needs[$topic->id] = ['weight' => .25, 'reason' => 'Недостаточно оценённых результатов; требуется первичная проверка.'];
        }
        // Propagate each measured deficit along shortest prerequisite paths. Visited set prevents cycles.
        foreach ($nodes as $id => $node) {
            if (!$useGraph || $node['mastery'] === null || $node['mastery'] >= 80) continue;
            $queue = [[$id, 0]]; $visited = [$id => true];
            for ($i = 0; $i < count($queue); $i++) {
                [$current, $distance] = $queue[$i];
                foreach ($parents[$current] as $parent) {
                    if (isset($visited[$parent])) continue;
                    $visited[$parent] = true; $queue[] = [$parent, $distance + 1];
                    $k = $nodes[$parent]['mastery'];
                    if ($k !== null && $k >= 80) continue;
                    $priority = (100 - $node['mastery']) / 100 * pow($decay, $distance + 1) * ($k === null ? .85 : (100 - $k) / 100);
                    if ($priority > ($needs[$parent]['weight'] ?? 0)) $needs[$parent] = ['weight' => $priority, 'reason' => 'Предшествующая тема для «'.$node['title'].'». '.($k === null ? 'Знания ещё не проверены.' : 'Обнаружен пробел в знаниях.')];
                }
            }
        }
        $recommendations = [];
        foreach ($needs as $id => $need) {
            $node = $nodes[$id]; $topic = $topics[$id];
            $target = $node['mastery'] === null || $node['mastery'] < 60 ? 1 : 2;
            foreach ($topic->materials as $material) {
                $done = $completed->has($material->id);
                $fit = 1 / (1 + abs($material->difficulty - $target));
                $priority = round($need['weight'] * (.65 + .2 * $fit + .15 * ($done ? 0 : 1)), 5);
                $recommendations[] = ['id' => $material->id, 'kind' => 'material', 'title' => $material->title, 'type' => $material->type,
                    'topic' => $topic->title, 'topic_id' => $id, 'course_id' => $node['course_id'], 'priority' => $priority,
                    'reason' => $need['reason'].' '.($done ? 'Повторите изученный материал.' : 'Материал ещё не отмечен изученным.')];
            }
            foreach ($topic->quizzes as $quiz) $recommendations[] = ['id' => $quiz->id, 'kind' => 'quiz', 'title' => $quiz->title,
                'type' => 'quiz', 'topic' => $topic->title, 'topic_id' => $id, 'course_id' => $node['course_id'], 'priority' => round($need['weight'] * .6, 5), 'reason' => $need['reason'].' Проверьте знания после повторения.'];
        }
        usort($recommendations, fn ($a, $b) => ($b['priority'] <=> $a['priority']) ?: ($a['kind'] <=> $b['kind']) ?: ($a['id'] <=> $b['id']));
        return ['topics' => array_values($nodes), 'edges' => $edges, 'recommendations' => $recommendations];
    }
}
