import {useState} from 'react'
import {Button,Form} from 'react-bootstrap'
export default function QuestionBank({quiz,courses,busy,onCopy}){
 const [id,setId]=useState(''),[search,setSearch]=useState('')
 const pool=courses.flatMap(c=>c.modules.flatMap(m=>m.topics.flatMap(t=>t.quizzes.filter(q=>q.id!==quiz.id).flatMap(q=>q.questions.map(x=>({...x,source:`${c.title} / ${q.title}`})))))).filter(x=>!quiz.questions.some(q=>q.text===x.text))
 const filtered=pool.filter(x=>`${x.text} ${x.source}`.toLowerCase().includes(search.toLowerCase()))
 return <details className="border rounded p-2 mt-2"><summary>Банк вопросов преподавателя</summary><Form.Control className="my-2" placeholder="Поиск по вопросу и дисциплине" value={search} onChange={e=>{setSearch(e.target.value);setId('')}}/><div className="d-flex gap-2"><Form.Select aria-label="Вопрос из банка" value={id} onChange={e=>setId(e.target.value)}><option value="">Выберите вопрос ({filtered.length})</option>{filtered.map(q=><option key={q.id} value={q.id}>{q.text} — {q.source}</option>)}</Form.Select><Button type="button" disabled={busy||!id} onClick={()=>{onCopy(Number(id));setId('')}}>Копировать</Button></div></details>
}
