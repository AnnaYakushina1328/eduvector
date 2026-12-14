<?php
namespace Tests\Unit;
use App\Services\ContentGraph;
use PHPUnit\Framework\TestCase;
class ContentGraphTest extends TestCase
{
    public function test_content_evidence_and_direction(): void
    {
        $doc = fn($id,$title,$text,$course=1)=>['id'=>$id,'title'=>$title,'text'=>$text,'course_id'=>$course,'module_position'=>1,'position'=>$id];
        $docs = [$doc(1,'SQL SELECT','SQL SELECT таблица выборка данные'),$doc(2,'SQL JOIN','SQL SELECT таблица выборка данные JOIN'),$doc(3,'Дизайн','палитра композиция'),$doc(4,'SQL JOIN','SQL SELECT таблица выборка данные',2)];
        $edges=(new ContentGraph)->infer($docs);
        $this->assertCount(1,$edges);
        $this->assertSame(1,$edges[0]['source']);
        $this->assertSame(2,$edges[0]['target']);
        $this->assertNotEmpty($edges[0]['terms']);
        $docs[1]['text']='палитра композиция';
        $this->assertSame([], (new ContentGraph)->infer($docs));
    }
}
