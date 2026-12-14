import {useState} from 'react'
import {Button,Form} from 'react-bootstrap'
export default function BatchEnrollment({groups,courses,busy,onSave}){
 const [g,setG]=useState([]),[c,setC]=useState([])
 const toggle=(setter,id,checked)=>setter(a=>checked?[...a,id]:a.filter(x=>x!==id))
 return <details className="border rounded p-3 mt-3"><summary>Массовое зачисление групп</summary><div className="row mt-3"><div className="col-md-5"><strong>Группы</strong>{groups.map(x=><Form.Check key={x.id} label={x.name} checked={g.includes(x.id)} onChange={e=>toggle(setG,x.id,e.target.checked)}/>)}</div><div className="col-md-7"><strong>Дисциплины</strong><Button className="ms-2" size="sm" variant="link" onClick={()=>setC(courses.map(x=>x.id))}>Все</Button>{courses.map(x=><Form.Check key={x.id} label={x.title} checked={c.includes(x.id)} onChange={e=>toggle(setC,x.id,e.target.checked)}/>)}</div></div><Button className="mt-3" disabled={busy||!g.length||!c.length} onClick={()=>onSave({group_ids:g,course_ids:c})}>Зачислить выбранные группы</Button></details>
}
