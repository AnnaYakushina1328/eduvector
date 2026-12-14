import {useState} from 'react'
import {Button} from 'react-bootstrap'
import {Link} from 'react-router-dom'
import {utcDate} from './workflow'
const names=['Пн','Вт','Ср','Чт','Пт','Сб','Вс']
const key=d=>`${d.getFullYear()}-${d.getMonth()}-${d.getDate()}`
export default function MonthCalendar({items,student}){
 const [month,setMonth]=useState(()=>{const d=new Date();return new Date(d.getFullYear(),d.getMonth(),1)})
 const [selected,setSelected]=useState(null)
 const offset=(month.getDay()+6)%7,days=new Date(month.getFullYear(),month.getMonth()+1,0).getDate(),count=Math.ceil((offset+days)/7)*7
 const dates=Array.from({length:count},(_,i)=>new Date(month.getFullYear(),month.getMonth(),i-offset+1))
 const byDay=new Map();for(const item of items){const d=utcDate(item.due_at);if(!Number.isNaN(d.getTime())){const k=key(d);byDay.set(k,[...(byDay.get(k)||[]),item])}}
 const move=n=>{setMonth(d=>new Date(d.getFullYear(),d.getMonth()+n,1));setSelected(null)}
 const display=selected?byDay.get(selected)||[]:items.filter(i=>{const d=utcDate(i.due_at);return d.getMonth()===month.getMonth()&&d.getFullYear()===month.getFullYear()})
 const status=i=>i.completed?'Выполнено':utcDate(i.due_at)<new Date()?'Просрочено':'Предстоит'
 const color=i=>!student?'#b59152':i.completed?'#54816c':utcDate(i.due_at)<new Date()?'#b96b5e':'#b59152'
 return <><div className="d-flex justify-content-between align-items-center mb-3"><Button size="sm" variant="outline-secondary" onClick={()=>move(-1)}>‹</Button><strong className="text-capitalize">{month.toLocaleDateString('ru-RU',{month:'long',year:'numeric'})}</strong><Button size="sm" variant="outline-secondary" onClick={()=>move(1)}>›</Button></div><div style={{display:'grid',gridTemplateColumns:'repeat(7,minmax(0,1fr))',gap:4}}>{names.map(n=><div key={n} className="text-center text-secondary small">{n}</div>)}{dates.map(d=>{const k=key(d),events=byDay.get(k)||[],current=d.getMonth()===month.getMonth();return <button key={k} type="button" aria-label={`${d.toLocaleDateString('ru-RU')}, заданий: ${events.length}`} onClick={()=>setSelected(k===selected?null:k)} className="text-start rounded border p-2" style={{minHeight:78,overflow:'hidden',background:selected===k?'#f0e2c6':current?'white':'#f1f0ed',color:current?'#242424':'#888',borderColor:key(new Date())===k?'#b59152':undefined}}><strong>{d.getDate()}</strong>{events.slice(0,2).map(i=><div key={i.id} className="small text-truncate" style={{borderLeft:`3px solid ${color(i)}`,paddingLeft:4}}>{i.title}</div>)}{events.length>2&&<small>+{events.length-2}</small>}</button>})}</div><div className="mt-3"><div className="d-flex justify-content-between"><strong>{selected?'Выбранный день':'Задания месяца'}</strong>{selected&&<Button size="sm" variant="link" onClick={()=>setSelected(null)}>Показать месяц</Button>}</div>{display.length?display.map(i=><div key={i.id} className="border-bottom py-2"><Link to={`/materials/${i.id}`}>{i.title}</Link><small className="d-block text-secondary">{i.course} · {utcDate(i.due_at).toLocaleString('ru-RU')}{student?' · '+status(i):''}</small></div>):<p className="text-secondary mt-2">Нет назначенных сроков.</p>}</div></>
}
