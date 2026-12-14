<?php
namespace Tests\Unit;
use App\Services\ContentGraph;
use PHPUnit\Framework\TestCase;
class CrossCourseGraphTest extends TestCase
{
    public function test_cross_course_evidence_and_direction(): void
    {
        $docs=[
            ['id'=>1,'title'=>'HTTP','text'=>'HTTP протокол запрос ответ методы заголовки статус','course_id'=>1,'module_position'=>1,'position'=>1],
            ['id'=>2,'title'=>'REST API','text'=>'REST API использует HTTP протокол для запросов; методы и статус ответа.','course_id'=>2,'module_position'=>1,'position'=>1],
            ['id'=>3,'title'=>'HTTP диагностика','text'=>'HTTP протокол запрос ответ методы статус','course_id'=>3,'module_position'=>1,'position'=>1],
        ];
        $g=new ContentGraph;
        $this->assertSame([], $g->infer($docs));
        $edges=$g->infer($docs,null,true);
        $this->assertCount(1,$edges);
        $this->assertSame(1,$edges[0]['source']);
        $this->assertSame(2,$edges[0]['target']);
        $this->assertTrue($edges[0]['cross_course']);
        $this->assertNotEmpty($edges[0]['evidence']);
        $this->assertSame([], $g->infer([$docs[1],$docs[2]],null,true));
    }
}
