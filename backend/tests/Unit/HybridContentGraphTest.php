<?php
namespace Tests\Unit;
use App\Services\ContentGraph;
use PHPUnit\Framework\TestCase;
class HybridContentGraphTest extends TestCase
{
    public function test_semantics_does_not_create_edge_without_directional_evidence(): void
    {
        $docs=[['id'=>1,'title'=>'SQL SELECT','text'=>'SQL SELECT таблица выборка данные','course_id'=>1,'module_position'=>1,'position'=>1],['id'=>2,'title'=>'SQL JOIN','text'=>'SQL SELECT таблица выборка данные JOIN','course_id'=>1,'module_position'=>1,'position'=>2],['id'=>3,'title'=>'Дизайн','text'=>'палитра композиция','course_id'=>1,'module_position'=>1,'position'=>3]];
        $edges=(new ContentGraph)->infer($docs,[1=>[1.,0.],2=>[1.,0.],3=>[1.,0.]]);
        $this->assertCount(1,$edges);
        $this->assertSame(1,$edges[0]['source']);
        $this->assertSame(2,$edges[0]['target']);
        $this->assertEquals(1.,$edges[0]['semantic_similarity']);
        $this->assertNotEmpty($edges[0]['evidence']);
    }
}
