<?php

namespace App\Services;

final class RankingMetrics
{
    /** @param list<string> $ranking @param array<string,int> $relevance */
    public static function calculate(array $ranking, array $relevance, int $k): array
    {
        if ($k < 1) throw new \InvalidArgumentException('K must be positive');
        $ranking = array_slice(array_values(array_unique($ranking)), 0, $k);
        $hits = 0;
        $dcg = 0.0;
        foreach ($ranking as $i => $key) {
            $rel = $relevance[$key] ?? 0;
            $hits += (int) ($rel > 0);
            $dcg += (2 ** $rel - 1) / log($i + 2, 2);
        }
        $ideal = array_values($relevance);
        rsort($ideal, SORT_NUMERIC);
        $idcg = 0.0;
        foreach (array_slice($ideal, 0, $k) as $i => $rel) {
            $idcg += (2 ** $rel - 1) / log($i + 2, 2);
        }
        $total = count(array_filter($relevance, fn ($r) => $r > 0));
        return ['precision' => $hits / $k, 'recall' => $total ? $hits / $total : null, 'ndcg' => $idcg ? $dcg / $idcg : null];
    }
}
