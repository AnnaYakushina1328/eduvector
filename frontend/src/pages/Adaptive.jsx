import { useEffect, useMemo, useState } from 'react'
import { Link } from 'react-router-dom'
import { Alert, Button, Form, Spinner } from 'react-bootstrap'
import { ArrowRight, ChevronLeft, ChevronRight, Lock, Minus, Plus } from 'lucide-react'
import { ReactFlow, Background, Controls, Handle, Position, ReactFlowProvider, useReactFlow } from '@xyflow/react'
import '@xyflow/react/dist/style.css'
import '../styles/learning-workspace.css'
import { api } from '../api/client'
import { clusterLayout } from '../components/graphLayout'

const status = k => k == null ? ['Не проверено','unknown'] : k >= 80 ? ['Освоено','good'] : k >= 60 ? ['Закрепить','medium'] : ['Повторить','weak']
const typeName = t => ({quiz:'Тест',theory:'Теория',practice:'Практика'}[t] || t)
const destination = r => r.kind === 'quiz' ? `/quizzes/${r.id}` : `/materials/${r.id}`
const percent = n => n == null ? '—' : `${n}%`
const colors = {unknown:'#72869b',good:'#21864b',medium:'#b36a12',weak:'#c33d3d'}
const urgency = value => value >= 70 ? ['high','Высокий'] : value >= 40 ? ['medium','Средний'] : ['low','Низкий']

function Recommendations({data, courses}) {
  const [course,setCourse] = useState('')
  const [type,setType] = useState('')
  const [search,setSearch] = useState('')
  const [page,setPage] = useState(0)
  const [expanded,setExpanded] = useState(null)
  const filtered = data.recommendations.filter(r => (!course || String(r.course_id) === course) && (!type || r.type === type) && `${r.title} ${r.topic}`.toLowerCase().includes(search.trim().toLowerCase()))
  const size=10, pages=Math.max(1,Math.ceil(filtered.length/size)), current=Math.min(page,pages-1)
  const reset = setter => e => { setter(e.target.value); setPage(0); setExpanded(null) }
  const known=data.topics.filter(t=>t.mastery!=null)
  return <section className="lw-page"><header className="lw-heading"><h1>Рекомендации</h1><Link to="/knowledge" className="btn btn-outline-primary btn-sm">Граф знаний <ArrowRight size={15}/></Link></header>
    <div className="lw-inline-stats"><span><b>{known.length}/{data.topics.length}</b> проверено</span><span><b>{known.filter(t=>t.mastery<80).length}</b> требуют закрепления</span><span><b>{data.recommendations.length}</b> рекомендаций</span></div>
    <div className="lw-filters"><Form.Control aria-label="Поиск материала" placeholder="Поиск материала" value={search} onChange={reset(setSearch)}/><Form.Select aria-label="Дисциплина" value={course} onChange={reset(setCourse)}><option value="">Все дисциплины</option>{courses.map(([id,title])=><option key={id} value={id}>{title}</option>)}</Form.Select><Form.Select aria-label="Тип" value={type} onChange={reset(setType)}><option value="">Все типы</option>{['theory','practice','quiz'].map(t=><option key={t} value={t}>{typeName(t)}</option>)}</Form.Select></div>
    <div className="ev-status-legend" aria-label="Уровни приоритета"><span className="ev-priority-tag ev-priority-high">Высокий: 70–100</span><span className="ev-priority-tag ev-priority-medium">Средний: 40–69</span><span className="ev-priority-tag ev-priority-low">Низкий: 0–39</span></div>
    <div className="lw-surface"><div className="lw-rec-row lw-column-head"><span>Материал</span><span>Тип</span><span>Приоритет</span><span/></div>
      {filtered.slice(current*size,(current+1)*size).map(r=>{const key=`${r.kind}-${r.id}`, priority=Math.round(r.priority*100), [level,label]=urgency(priority);return <div className={`lw-rec-item ev-priority-${level}`} key={key}><div className="lw-rec-row"><button className="lw-rec-title" onClick={()=>setExpanded(old=>old===key?null:key)} aria-expanded={expanded===key}><strong>{r.title}</strong><small>{courses.find(([id])=>id===r.course_id)?.[1]} · {r.topic}</small></button><span className="lw-type">{typeName(r.type)}</span><div className="lw-priority" title={`${label} приоритет: ${priority} из 100`}><span aria-label={`${label} приоритет: ${priority} из 100`}>{priority}</span><div><i style={{width:`${Math.max(0,Math.min(100,priority))}%`}}/></div></div><>{r.locked ? <span className="lw-go ev-lock-note" title={r.blocked_by?`Сначала завершите: ${r.blocked_by.title}`:"Недоступно"}><Lock size={19} aria-label="Заблокировано"/></span> : <Link className="lw-go" to={destination(r)} aria-label={`Открыть ${r.title}`}><ArrowRight size={19}/></Link>}</></div>{expanded===key && <div className="lw-reason"><b>Почему рекомендовано</b><p>{r.reason}</p>{r.locked ? <p className="ev-lock-note">{r.blocked_by?`Сначала завершите: ${r.blocked_by.title}`:'Пока недоступно'} · <Link to={`/courses/${r.course_id}`}>К дисциплине</Link></p> : <Link to={destination(r)}>{r.kind==='quiz'?'Пройти тест':'Открыть материал'}</Link>}</div>}</div>})}
      {!filtered.length && <div className="lw-empty">Нет подходящих рекомендаций.</div>}
      <footer className="lw-pagination"><span>{filtered.length?current*size+1:0}–{Math.min((current+1)*size,filtered.length)} из {filtered.length}</span><div><Button variant="outline-secondary" size="sm" disabled={current===0} onClick={()=>{setPage(current-1);setExpanded(null)}} aria-label="Предыдущая страница"><ChevronLeft size={17}/></Button><span>{current+1} / {pages}</span><Button variant="outline-secondary" size="sm" disabled={current+1>=pages} onClick={()=>{setPage(current+1);setExpanded(null)}} aria-label="Следующая страница"><ChevronRight size={17}/></Button></div></footer>
    </div></section>
}
function TopicNode({data}) {
  const [label,kind]=status(data.topic.mastery)
  return <div className={`lw-node ${data.external?'lw-external':''}`} style={{'--node-color':colors[kind],color:'#242424'}}><Handle type="target" position={Position.Left}/><small>{data.topic.course}</small><strong>{data.topic.title}</strong><span>{data.topic.mastery==null?label:`${data.topic.mastery}% · ${label}`}</span><Handle type="source" position={Position.Right}/></div>
}
const nodeTypes={topic:TopicNode}
function layout(topics, edges, selectedCourse) {
  const core=topics.filter(t=>!selectedCourse||String(t.course_id)===selectedCourse)
  const ids=new Set(core.map(t=>t.id)), visible=new Set(ids)
  edges.forEach(e=>{if(ids.has(e.source)||ids.has(e.target)){visible.add(e.source);visible.add(e.target)}})
  const shown=topics.filter(t=>visible.has(t.id)), links=edges.filter(e=>visible.has(e.source)&&visible.has(e.target))
  return clusterLayout(shown,links,t=>({id:String(t.id),type:'topic',data:{topic:t,external:!ids.has(t.id)},draggable:false}))
}
function GraphTools(){const {zoomIn,zoomOut,fitView}=useReactFlow();return <div className="lw-graph-tools"><Button size="sm" variant="outline-secondary" onClick={()=>zoomOut()} aria-label="Уменьшить"><Minus size={16}/></Button><Button size="sm" variant="outline-secondary" onClick={()=>zoomIn()} aria-label="Увеличить"><Plus size={16}/></Button><Button size="sm" variant="outline-secondary" onClick={()=>fitView({padding:.15,duration:200})}>Вписать</Button></div>}
function Knowledge({data,courses}) {
  const [course,setCourse]=useState(courses.length?String(courses[0][0]):'')
  const [selected,setSelected]=useState(null)
  const graph=useMemo(()=>layout(data.topics,data.edges,course),[data,course])
  const topic=data.topics.find(t=>t.id===selected)
  return <section className="lw-page"><header className="lw-heading"><h1>Граф знаний</h1><Link className="btn btn-outline-primary btn-sm" to="/recommendations">Рекомендации <ArrowRight size={15}/></Link></header><div className="lw-graph-filter"><Form.Select aria-label="Дисциплина графа" value={course} onChange={e=>{setCourse(e.target.value);setSelected(null)}}><option value="">Все дисциплины</option>{courses.map(([id,title])=><option key={id} value={id}>{title}</option>)}</Form.Select><span>{graph.nodes.filter(n=>n.data.topic).length} тем · {graph.edges.length} связей</span></div><div className="lw-legend">{[[80,'Освоено'],[60,'Закрепить'],[0,'Повторить'],[null,'Не проверено']].map(([value,label])=><span key={label}><i style={{background:colors[status(value)[1]]}}/>{label}</span>)}</div>
    <div className="lw-graph-grid"><div className="lw-surface lw-graph"><ReactFlowProvider key={course}><ReactFlow nodes={graph.nodes} edges={graph.edges} nodeTypes={nodeTypes} onNodeClick={(_,node)=>node.data.topic && setSelected(node.data.topic.id)} onPaneClick={()=>setSelected(null)} nodesDraggable={false} nodesConnectable={false} fitView fitViewOptions={{padding:.16,maxZoom:1}} minZoom={.02} maxZoom={2} proOptions={{hideAttribution:true}}><Background gap={24} color="#cbddec"/><Controls showInteractive={false} position="bottom-left"/><GraphTools/></ReactFlow></ReactFlowProvider></div><aside className="lw-surface lw-topic-detail">{topic?<><small>{topic.course}</small><h2>{topic.title}</h2><div className="lw-topic-status" style={{color:colors[status(topic.mastery)[1]]}}>{status(topic.mastery)[0]}</div><dl><div><dt>Освоение</dt><dd>{percent(topic.mastery)}</dd></div><div><dt>Тесты</dt><dd>{percent(topic.test_score)}</dd></div><div><dt>Практика</dt><dd>{percent(topic.practice_score)}</dd></div><div><dt>Оценённых заданий</dt><dd>{topic.practice_tasks_used ?? 0}</dd></div><div><dt>Материалы</dt><dd>{percent(topic.progress)}</dd></div><div><dt>Попытки в расчёте</dt><dd>{topic.attempts_used}</dd></div></dl><Link className="btn btn-outline-primary btn-sm" to={`/courses/${topic.course_id}`}>Открыть дисциплину</Link>{topic.quizzes.map(q=><Link className="lw-test-link" key={q.id} to={`/quizzes/${q.id}`}>{q.title} <ArrowRight size={14}/></Link>)}</>:<p className="text-secondary mb-0">Выберите тему на графе.</p>}</aside></div><small className="text-secondary">Синие линии — внутри дисциплины; голубые пунктирные — между дисциплинами.</small></section>
}
export default function Adaptive({mode}) {
  const [data,setData]=useState(null), [error,setError]=useState(false)
  useEffect(()=>{let active=true;api.get('api/adaptive').then(r=>{if(active)setData(r.data)}).catch(()=>{if(active)setError(true)});return()=>{active=false}},[mode])
  if(error)return <Alert variant="danger">Не удалось загрузить данные.</Alert>
  if(!data)return <Spinner animation="border"/>
  const courses=[...new Map(data.topics.map(t=>[t.course_id,t.course])).entries()].sort((a,b)=>a[1].localeCompare(b[1],'ru'))
  return mode==='knowledge'?<Knowledge data={data} courses={courses}/>:<Recommendations data={data} courses={courses}/>
}
