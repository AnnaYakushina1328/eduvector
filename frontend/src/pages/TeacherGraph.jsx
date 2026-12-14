import { useEffect, useMemo, useState } from 'react'
import { Alert, Button, Form, Spinner } from 'react-bootstrap'
import { ReactFlow, Background, Controls, MarkerType } from '@xyflow/react'
import '@xyflow/react/dist/style.css'
import '../styles/learning-workspace.css'
import { api } from '../api/client'

function layout(topics, edges) {
  const depths = new Map(topics.map(t => [t.id, 0]))
  for (let i = 0; i < topics.length; i++) {
    for (const e of edges) depths.set(e.target, Math.max(depths.get(e.target), depths.get(e.source) + 1))
  }
  const rows = new Map()
  const isolated = new Set(topics.filter(t => !edges.some(e => e.source === t.id || e.target === t.id)).map(t => t.id))
  let isolatedIndex = 0
  const connectedRows = Math.max(0, ...Array.from(depths.values()).map(d => topics.filter(t => depths.get(t.id) === d && !isolated.has(t.id)).length))
  return topics.map(t => {
    const col = depths.get(t.id), row = rows.get(col) || 0
    rows.set(col, row + 1)
    return { id: String(t.id), data: { label: <div style={{ color: '#242424' }}><small style={{ color: '#626262' }}>{t.module}</small><div style={{ color: '#242424', fontWeight: 600, overflowWrap: 'anywhere' }}>{t.title}</div></div> }, position: isolated.has(t.id) ? { x: (isolatedIndex % 4) * 260, y: (connectedRows + 1 + Math.floor(isolatedIndex++ / 4)) * 120 } : { x: col * 260, y: (row - topics.slice(0,topics.indexOf(t)).filter(p => depths.get(p.id) === col && isolated.has(p.id)).length) * 120 }, sourcePosition: 'right', targetPosition: 'left', style: { width: 210, minHeight: 80, textAlign: 'left', border: '1px solid #c8b58c', borderLeft: '4px solid #b59152', borderRadius: 6, background: '#fff', color: '#242424', padding: 12, fontSize: 13 } }
  })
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
    const topics = (data?.topics || []).filter(t => !course || String(t.course_id) === course)
    const ids = new Set(topics.map(t => t.id))
    return { topics, edges: (data?.edges || []).filter(e => ids.has(e.source) && ids.has(e.target)) }
  }, [data, course])
  const nodes = useMemo(() => layout(visible.topics, visible.edges), [visible])
  const edges = useMemo(() => visible.edges.map(e => ({ id: `${e.source}-${e.target}`, source: String(e.source), target: String(e.target), markerEnd: { type: MarkerType.ArrowClosed, color: '#b59152' }, style: { stroke: '#b59152', strokeWidth: 2 } })), [visible])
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
      <div className="lw-graph-grid">
        <div className="lw-surface lw-graph">{nodes.length ? <ReactFlow key={`${course}-${revision}`} nodes={nodes} edges={edges} fitView fitViewOptions={{ padding: .2, maxZoom: 1 }} minZoom={.05} maxZoom={1.5} nodesDraggable={false} nodesConnectable={false} deleteKeyCode={null} onNodeClick={(_,n) => setSelected(Number(n.id))} onEdgeClick={(_,e) => setSelected(Number(e.target))}><Background gap={20} color="#a49e90"/><Controls showInteractive={false}/></ReactFlow> : <div className="lw-empty">Нет учебных тем.</div>}</div>
        <aside className="lw-surface lw-topic-detail"><h2>{selected ? title(selected) : 'Обнаруженные связи'}</h2>{visible.edges.filter(e => !selected || e.target === selected || e.source === selected).map(e => <div key={`${e.source}-${e.target}`} className="border-bottom py-3"><strong className="small">{title(e.source)} → {title(e.target)}</strong><div className="small mt-1">Оценка связи: {Math.round(e.score*100)}/100</div><div className="small text-secondary">{e.reason}</div><div className="small mt-1">Термины: {e.terms.join(', ')}{e.evidence && <div className="mt-2">«{e.evidence}»</div>}{e.semantic_similarity != null && <div className="mt-1">Семантическое сходство: {Math.round(e.semantic_similarity*100)}/100</div>}</div></div>)}{!visible.edges.some(e => !selected || e.target === selected || e.source === selected) && <p className="small">Недостаточно текстовых признаков зависимости.</p>}{selected && <Button size="sm" variant="outline-secondary" className="mt-2" onClick={() => setSelected(null)}>Все связи</Button>}</aside>
      </div>
    </>}
  </section>
}
