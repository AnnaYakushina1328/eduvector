import { useEffect, useMemo, useState } from 'react'
import { Alert, Button, Form, Spinner } from 'react-bootstrap'
import { ReactFlow, Background, Controls } from '@xyflow/react'
import '@xyflow/react/dist/style.css'
import '../styles/learning-workspace.css'
import { api } from '../api/client'
import { clusterLayout } from '../components/graphLayout'

function makeNode(t) {
  return {id:String(t.id),data:{label:<div style={{color:'#242424'}}><small style={{color:'#626262'}}>{t.module}</small><div style={{fontWeight:600,overflowWrap:'anywhere'}}>{t.title}</div></div>},sourcePosition:'right',targetPosition:'left',style:{width:210,minHeight:80,textAlign:'left',border:'1px solid #c8b58c',borderLeft:'4px solid #b59152',borderRadius:6,background:'#fff',color:'#242424',padding:12,fontSize:13}}
}
export default function TeacherGraph() {
  const [data, setData] = useState(null)
  const [course, setCourse] = useState('')
  const [selected, setSelected] = useState(null)
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')
  const [revision, setRevision] = useState(0)
  useEffect(() => {
    let active = true
    api.get('/api/teaching/graph').then(({ data }) => { if (active) { setData(data); setCourse(String(data.courses[0]?.id ?? '')) } }).catch(() => { if (active) setError('Не удалось загрузить граф.') })
    return () => { active = false }
  }, [])
  const visible = useMemo(() => {
    const all = (data?.topics || []).map(t=>({...t,course:data.courses.find(c=>c.id===t.course_id)?.title || t.module}))
    const core = all.filter(t=>!course || String(t.course_id)===course)
    const ids = new Set(core.map(t=>t.id)), shown = new Set(ids)
    for (const e of data?.edges || []) if(ids.has(e.source)||ids.has(e.target)){shown.add(e.source);shown.add(e.target)}
    return {topics:all.filter(t=>shown.has(t.id)),edges:(data?.edges || []).filter(e=>shown.has(e.source)&&shown.has(e.target))}
  }, [data, course])
  const {nodes,edges} = useMemo(()=>clusterLayout(visible.topics,visible.edges,makeNode),[visible])
  const title = id => data?.topics.find(t => t.id === id)?.title
  async function refresh() {
    setBusy(true); setError('')
    try { const r = await api.get('/api/teaching/graph'); setData(r.data); setRevision(n => n + 1); setSelected(null) }
    catch { setError('Не удалось обновить граф.') } finally { setBusy(false) }
  }
  return <section className="lw-page">
    <header className="lw-heading"><h1>Интеллектуальный граф знаний</h1><Button variant="outline-secondary" size="sm" disabled={busy} onClick={refresh}>Обновить</Button></header>
    {error && <Alert variant="danger">{error}</Alert>}
    {!data ? (!error && <Spinner size="sm"/>) : <>
      <div className="lw-graph-filter"><Form.Select aria-label="Дисциплина" value={course} onChange={e => { setCourse(e.target.value); setSelected(null) }}><option value="">Все дисциплины</option>{data.courses.map(c => <option key={c.id} value={c.id}>{c.title}</option>)}</Form.Select><span>{visible.topics.length} тем · {visible.edges.length} связей · {visible.topics.reduce((n,t) => n+t.materials_count,0)} материалов · {data.method === 'hybrid-e5-v1' ? 'TF-IDF + E5' : 'TF-IDF'}</span></div>
      <small className="text-secondary">Золотые линии — внутри дисциплины; голубые пунктирные — между дисциплинами.</small>
      <div className="lw-graph-grid">
        <div className="lw-surface lw-graph">{nodes.length ? <ReactFlow key={`${course}-${revision}`} nodes={nodes} edges={edges} fitView fitViewOptions={{ padding: .2, maxZoom: 1 }} minZoom={.02} maxZoom={1.5} nodesDraggable={false} nodesConnectable={false} deleteKeyCode={null} onNodeClick={(_,n) => !n.id.startsWith('cluster-') && setSelected(Number(n.id))} onEdgeClick={(_,e) => setSelected(Number(e.target))}><Background gap={20} color="#a49e90"/><Controls showInteractive={false}/></ReactFlow> : <div className="lw-empty">Нет учебных тем.</div>}</div>
        <aside className="lw-surface lw-topic-detail"><h2>{selected ? title(selected) : 'Обнаруженные связи'}</h2>{visible.edges.filter(e => !selected || e.target === selected || e.source === selected).map(e => <div key={`${e.source}-${e.target}`} className="border-bottom py-3"><strong className="small">{title(e.source)} → {title(e.target)}</strong><div className="small mt-1">Оценка связи: {Math.round(e.score*100)}/100</div><div className="small text-secondary">{e.reason}</div><div className="small mt-1">Термины: {e.terms.join(', ')}{e.evidence && <div className="mt-2">«{e.evidence}»</div>}{e.semantic_similarity != null && <div className="mt-1">Семантическое сходство: {Math.round(e.semantic_similarity*100)}/100</div>}</div></div>)}{!visible.edges.some(e => !selected || e.target === selected || e.source === selected) && <p className="small">Недостаточно текстовых признаков зависимости.</p>}{selected && <Button size="sm" variant="outline-secondary" className="mt-2" onClick={() => setSelected(null)}>Все связи</Button>}</aside>
      </div>
    </>}
  </section>
}
