<?php
namespace App\Services;

class LearningRoute
{
    public function build(array $data): array
    {
        $nodes = array_column($data['topics'], null, 'id');
        $parents = []; $children = []; $degree = array_fill_keys(array_keys($nodes), 0);
        $actions = []; $priority = [];
        foreach ($data['recommendations'] as $r) {
            $id = $r['topic_id'];
            $actions[$id][] = $r;
            $priority[$id] = max($priority[$id] ?? 0, $r['priority']);
        }
        foreach ($data['edges'] as $e) {
            $a = $e['source']; $b = $e['target'];
            if (!isset($nodes[$a], $nodes[$b]) || isset($parents[$b][$a])) continue;
            $parents[$b][$a] = true; $children[$a][] = $b; $degree[$b]++;
        }
        // Propagate urgency backwards, then topologically order all topics.
        $order = []; $ready = array_keys(array_filter($degree, fn($d) => $d === 0));
        while ($ready) {
            $id = array_shift($ready); $order[] = $id;
            foreach ($children[$id] ?? [] as $child) if (--$degree[$child] === 0) $ready[] = $child;
        }
        if (count($order) !== count($nodes)) throw new \LogicException('Cyclic learning graph');
        foreach (array_reverse($order) as $id) foreach (array_keys($parents[$id] ?? []) as $p) {
            if (($nodes[$p]['mastery'] ?? -1) < 80) $priority[$p] = max($priority[$p] ?? 0, ($priority[$id] ?? 0) * .85);
        }
        $done = []; $result = [];
        while (count($done) < count($nodes)) {
            $ready = array_values(array_filter($order, fn($id) => !isset($done[$id]) && !array_diff(array_keys($parents[$id] ?? []), array_keys($done))));
            usort($ready, fn($a,$b) => (($priority[$b] ?? 0) <=> ($priority[$a] ?? 0)) ?: ($a <=> $b));
            $id = $ready[0]; $done[$id] = true; $node = $nodes[$id];
            if ($node['mastery'] !== null && $node['mastery'] >= 80) continue;
            $blocked = array_values(array_filter(array_keys($parents[$id] ?? []), fn($p) => ($nodes[$p]['mastery'] ?? -1) < 80));
            $steps = [];
            foreach (['theory','practice','quiz'] as $type) {
                foreach ($actions[$id] ?? [] as $action) if ($action['type'] === $type) { $steps[] = $action; break; }
            }
            $result[] = $node + ['priority'=>round($priority[$id] ?? 0, 5), 'prerequisites'=>array_map(fn($p)=>['id'=>$p,'title'=>$nodes[$p]['title']], $blocked), 'actions'=>$steps];
        }
        return ['total'=>count($nodes),'mastered'=>count($nodes)-count($result),'steps'=>$result];
    }
}
