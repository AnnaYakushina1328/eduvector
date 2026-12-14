<?php
namespace App\Services;

use RuntimeException;

class SqlPracticeRunner
{
    public const DEFAULT_SETUP = "CREATE TABLE students (id INTEGER PRIMARY KEY, name TEXT, score INTEGER);\nINSERT INTO students VALUES (1,'Анна',85),(2,'Иван',72),(3,'Мария',94),(4,'Олег',60);";

    public function __construct(private PistonRunner $runner) {}

    public static function validExpected(?string $value): bool
    {
        $rows=json_decode($value??'');
        if (!is_array($rows) || !array_is_list($rows) || count($rows)>100) return false;
        $width=null;
        foreach ($rows as $row) {
            if (!is_array($row) || !array_is_list($row) || count($row)<1 || count($row)>30) return false;
            $width ??= count($row);
            if (count($row)!==$width) return false;
            foreach ($row as $cell) if ((!is_scalar($cell) && $cell!==null) || is_bool($cell)) return false;
        }
        return true;
    }

    public function evaluate(string $code, ?string $setup, array $cases): array
    {
        if (!$this->runner->enabled() || !$cases) throw new RuntimeException('SQL runner unavailable');
        $script=file_get_contents(__DIR__.'/sql_check.py');
        $passed=0; $results=[];
        foreach ($cases as $i=>$c) {
            $r=$this->runner->run('python',$script,json_encode(['setup'=>$setup??self::DEFAULT_SETUP,'fixture'=>$c['input']??'','query'=>$code,'expected'=>json_decode($c['expected']??'',true)],JSON_THROW_ON_ERROR));
            $answer=json_decode($r['stdout'],true);
            if (!$r['ok'] || $r['truncated'] || !is_array($answer) || !isset($answer['kind'])) throw new RuntimeException('SQL runner failed');
            if ($answer['kind']==='fixture_error') throw new RuntimeException('Invalid SQL fixture');
            if (!in_array($answer['kind'],['passed','wrong','query_error'],true)) throw new RuntimeException('Invalid SQL result');
            $ok=$answer['kind']==='passed'; $passed+=(int)$ok;
            $results[]=['number'=>$i+1,'hidden'=>(bool)$c['hidden'],'passed'=>$ok,'status'=>$ok?'Пройден':($answer['kind']==='wrong'?'Неверная таблица':'Ошибка SQL'),'input'=>$c['input']??'','expected'=>$c['expected'],'stdout'=>json_encode($answer['rows']??[],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),'stderr'=>$answer['error']??'','time_ms'=>$r['time_ms'],'memory'=>$r['memory']];
        }
        return ['score'=>(int)round(100*$passed/count($cases)),'feedback'=>"Пройдено тестов: $passed / ".count($cases),'results'=>$results];
    }
}
