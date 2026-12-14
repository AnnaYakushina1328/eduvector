import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import { Alert, Button, Spinner, Accordion, ProgressBar } from 'react-bootstrap'
import { api } from '../api/client'
import '../styles/learning-workspace.css'
const labels={theory:'Изучить теорию',practice:'Выполнить практику',quiz:'Проверить знания'}
export default function LearningRoute(){
  const [data,setData]=useState(null), [error,setError]=useState(false), [revision,setRevision]=useState(0)
  useEffect(()=>{let active=true;api.get('api/learning-route').then(({data})=>{if(active){setData(data);setError(false)}}).catch(()=>{if(active)setError(true)});return()=>{active=false}},[revision])
  useEffect(()=>{const refresh=()=>setRevision(v=>v+1);window.addEventListener('focus',refresh);return()=>window.removeEventListener('focus',refresh)},[])
  return <section className="lw-page"><header className="lw-heading"><h1>Мой маршрут</h1><Button variant="outline-secondary" size="sm" onClick={()=>setRevision(v=>v+1)}>Обновить</Button></header>
    {error?<Alert variant="danger">Не удалось загрузить маршрут.</Alert>:!data?<Spinner animation="border"/>:<><div className="lw-surface p-3"><div className="d-flex justify-content-between mb-2"><strong>Освоено тем</strong><span>{data.mastered} из {data.total}</span></div><ProgressBar now={data.total?100*data.mastered/data.total:0} variant="success"/></div>
      {!data.steps.length?<div className="lw-surface p-4">{data.total?'Все темы освоены.':'Нет доступных учебных тем.'}</div>:<Accordion defaultActiveKey="0">{data.steps.map((t,i)=><Accordion.Item key={t.id} eventKey={String(i)}><Accordion.Header><div className="w-100 me-3"><div className="d-flex justify-content-between gap-2"><strong>{i+1}. {t.title}</strong><span>{t.mastery==null?'Не проверено':`${t.mastery}%`}</span></div><small className="text-muted">{t.course}</small></div></Accordion.Header><Accordion.Body>{t.prerequisites.length>0&&<div className="mb-3 text-muted">Сначала рекомендуется повторить: {t.prerequisites.map(p=>p.title).join(', ')}</div>}{t.actions.map(a=><div key={`${a.kind}-${a.id}`} className="d-flex flex-wrap align-items-center justify-content-between gap-2 border-bottom py-3"><div><small className="text-muted">{labels[a.type]}</small><div>{a.title}</div></div><Link className="btn btn-outline-primary btn-sm" to={a.kind==='quiz'?`/quizzes/${a.id}`:`/materials/${a.id}`}>Открыть</Link></div>)}{!t.actions.length&&<Link to={`/courses/${t.course_id}`}>Открыть дисциплину</Link>}</Accordion.Body></Accordion.Item>)}</Accordion>}</>}
  </section>
}
