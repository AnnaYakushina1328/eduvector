<?php
namespace Tests\Unit;
use App\Services\RankingMetrics;
use PHPUnit\Framework\TestCase;
class RankingMetricsTest extends TestCase
{
    public function test_perfect_and_incomplete_rankings(): void
    {
        $truth=['a'=>2,'b'=>1,'c'=>0];
        $perfect=RankingMetrics::calculate(['a','b'],$truth,2);
        $this->assertEquals(['precision'=>1,'recall'=>1,'ndcg'=>1],$perfect);
        $partial=RankingMetrics::calculate(['b','b'],$truth,2);
        $this->assertEquals(.5,$partial['precision']);
        $this->assertEquals(.5,$partial['recall']);
        $this->assertLessThan(1,$partial['ndcg']);
        $this->assertNull(RankingMetrics::calculate([],['a'=>0],5)['ndcg']);
    }
}
