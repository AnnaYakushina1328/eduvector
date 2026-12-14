<?php
namespace Tests\Unit;
use App\Services\LearningRoute;
use PHPUnit\Framework\TestCase;
class LearningRouteTest extends TestCase
{
    public function test_prerequisites_precede_urgent_topics_and_mastered_topics_are_skipped(): void
    {
        $data=['topics'=>[['id'=>1,'title'=>'A','mastery'=>null],['id'=>2,'title'=>'B','mastery'=>10],['id'=>3,'title'=>'C','mastery'=>90]], 'edges'=>[['source'=>1,'target'=>2],['source'=>3,'target'=>2]], 'recommendations'=>[['topic_id'=>2,'type'=>'quiz','priority'=>.9],['topic_id'=>2,'type'=>'theory','priority'=>.8],['topic_id'=>1,'type'=>'theory','priority'=>.1]]];
        $route=(new LearningRoute)->build($data);
        $this->assertSame(1,$route['mastered']);
        $this->assertSame([1,2],array_column($route['steps'],'id'));
        $this->assertSame([1],array_column($route['steps'][1]['prerequisites'],'id'));
        $this->assertSame(['theory','quiz'],array_column($route['steps'][1]['actions'],'type'));
    }
}
