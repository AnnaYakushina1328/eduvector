import { useEffect, useState } from 'react'
import { Alert, Button, Form, Spinner } from 'react-bootstrap'
import { api } from '../api/client'
import '../styles/learning-workspace.css'
const color = v => v == null ? '#ebeae7' : v>=80 ? '#d0e6d9' : v>=60 ? '#f0dfb8' : '#f1d2cc'
export default function TeacherAnalytics(){
  const [courses,setCourses]=useState(null), [course,setCourse]=useState(''), [group,setGroup]=useState(''), [page,setPage]=useState(1), [revision,setRevision]=useState(0), [result,setResult]=useState(null), [error,setError]=useState(false)
  useEffect(()=>{let active=true;api.get('api/courses').then(({data})=>{if(active){setCourses(data);setCourse(String(data[0]?.id??''))}}).catch(()=>{if(active)setError(true)});return()=>{active=false}},[])
  useEffect(()=>{
    if(!course)return
    let active=true, running=false
    const controller=new AbortController()
    async function load(){
      if(!active||running||document.hidden)return
      running=true
      try{
        const {data}=await api.get('api/teaching/analytics',{params:{course_id:course,group_id:group||undefined,page},signal:controller.signal})
        if(active){setResult({course,group,page,revision,data});setError(false)}
      }catch{if(active)setError(true)}finally{running=false}
    }
    load()
    const timer=setInterval(load,15000)
    window.addEventListener('focus',load)
    document.addEventListener('visibilitychange',load)
    return()=>{active=false;controller.abort();clearInterval(timer);window.removeEventListener('focus',load);document.removeEventListener('visibilitychange',load)}
  },[course,group,page,revision])
  const data=result?.course===course&&result?.group===group&&result?.page===page?result.data:null
  const groups=result?.course===course?result.data.groups:[]
  const weak=data?[...data.summary].filter(t=>t.weak>0).sort((a,b)=>b.weak-a.weak || a.average-b.average):[]
  return <section className="lw-page"><header className="lw-heading"><h1>Аналитика обучения</h1><Button variant="outline-secondary" size="sm" onClick={()=>setRevision(v=>v+1)}>Обновить</Button></header><div className="d-flex flex-wrap gap-2"><Form.Select aria-label="Дисциплина" style={{maxWidth:400}} value={course} onChange={e=>{setCourse(e.target.value);setGroup('');setPage(1)}}><option value="" disabled>Дисциплина</option>{courses?.map(c=><option key={c.id} value={c.id}>{c.title}</option>)}</Form.Select><Form.Select aria-label="Группа" style={{maxWidth:230}} value={group} onChange={e=>{setGroup(e.target.value);setPage(1)}}><option value="">Все группы</option>{groups.map(g=><option key={g.id} value={g.id}>{g.name}</option>)}</Form.Select></div>
    {error?<Alert variant="danger">Не удалось загрузить аналитику.</Alert>:courses?.length===0?<div className="lw-surface p-4">Нет дисциплин.</div>:!data?<Spinner animation="border"/>:<><div className="lw-inline-stats"><span><b>{data.total}</b> студентов</span><span><b>{data.topics.length}</b> тем</span><span><b>{data.rows.length}</b> на странице</span></div><div className="lw-surface p-3"><h2 className="h5">Карта освоения</h2><div className="table-responsive"><table className="table align-middle mb-0"><thead><tr><th>Студент</th>{data.topics.map(t=><th key={t.id} style={{minWidth:105,maxWidth:180,fontSize:13}}>{t.title}</th>)}</tr></thead><tbody>{data.rows.map(s=><tr key={s.id}><th scope="row" style={{minWidth:145}}>{s.name}<small className="d-block text-muted fw-normal">{s.group||'Без группы'}{s.has_demo_results?' · демо-результаты':''}</small></th>{data.topics.map(t=>{const v=s.scores[t.id];return <td key={t.id} className="text-center"><div className="rounded p-2" style={{background:color(v),color:'#242424'}}>{v==null?'—':`${v}%`}</div></td>})}</tr>)}</tbody></table></div>{!data.rows.length&&<p className="text-muted mt-3">Нет студентов.</p>}<div className="d-flex gap-3 flex-wrap mt-3 small">{[[90,'Освоено'],[70,'Закрепить'],[30,'Повторить'],[null,'Нет данных']].map(([v,label])=><span key={label}><span className="d-inline-block rounded me-1" style={{width:12,height:12,background:color(v)}}/>{label}</span>)}</div><div className="d-flex justify-content-end align-items-center gap-2 mt-3"><Button size="sm" variant="outline-secondary" disabled={page<=1} onClick={()=>setPage(p=>p-1)}>Назад</Button>{page} / {data.pages}<Button size="sm" variant="outline-secondary" disabled={page>=data.pages} onClick={()=>setPage(p=>p+1)}>Далее</Button></div></div><div className="lw-surface p-3"><h2 className="h5">Темы, требующие внимания</h2><small className="text-muted">По студентам текущей страницы; неоценённые темы исключены из среднего.</small>{weak.map(t=><div className="border-bottom py-3 d-flex justify-content-between gap-2" key={t.id}><strong>{t.title}</strong><span>{t.weak} из {t.known} ниже 60% · среднее {t.average}%</span></div>)}{!weak.length&&<p className="mt-3 mb-0">Нет выявленных низких результатов.</p>}</div></>}
  </section>
}
