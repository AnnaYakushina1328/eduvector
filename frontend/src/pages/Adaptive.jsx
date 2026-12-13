import { useEffect, useState, useId } from 'react'
import { Link } from 'react-router-dom'
import { Alert, Badge, Card, ProgressBar, Spinner, Table } from 'react-bootstrap'
import { api } from '../api/client'

function status(k) {
  return k === null ? ['Не проверено', 'secondary'] : k >= 80 ? ['Освоено', 'success'] : k >= 60 ? ['Закрепить', 'warning'] : ['Повторить', 'danger']
}
function KnowledgeGraph({ topics, edges }) {
  const marker = useId()
  const positions = new Map(topics.map((t, i) => [t.id, { x: 170, y: 22 + i * 112 }]))
  const height = Math.max(130, topics.length * 112 + 20)
  return <div style={{ overflow: 'auto', maxHeight: 620 }}><svg role="img" aria-label="Граф предшествующих тем" viewBox={`0 0 760 ${height}`} style={{ width: '100%', minWidth: 560, maxWidth: 900 }}>
    <defs><marker id={marker} markerWidth="8" markerHeight="8" refX="7" refY="4" orient="auto"><path d="M0 0 L8 4 L0 8Z" fill="#64748b"/></marker></defs>
    {edges.map((e, i) => { const a = positions.get(e.source), b = positions.get(e.target); if (!a || !b) return null; const lane = 565 + (i % 7) * 24; return <path key={`${e.source}-${e.target}`} d={`M${a.x + 370} ${a.y + 38} H${lane} V${b.y + 38} H${b.x + 370}`} stroke="#64748b" strokeWidth="1.7" fill="none" markerEnd={`url(#${marker})`}/> })}
    {topics.map(t => { const p = positions.get(t.id); const color = { secondary: '#64748b', success: '#198754', warning: '#a16207', danger: '#dc3545' }[status(t.mastery)[1]]; return <g key={t.id}><rect x={p.x} y={p.y} width="370" height="76" rx="9" fill="white" stroke={color} strokeWidth="2"/><text x={p.x + 15} y={p.y + 25} fontSize="15" fontWeight="600" fill="#1e293b">{t.title.length > 39 ? `${t.title.slice(0, 38)}…` : t.title}</text><text x={p.x + 15} y={p.y + 48} fontSize="13" fill={color}>{t.mastery === null ? 'Нет результатов тестирования' : `${t.mastery}% · ${status(t.mastery)[0]}`}</text><title>{t.title} — {t.course}</title></g> })}
  </svg></div>
}
export default function Adaptive({ mode }) {
  const [data, setData] = useState(null)
  const [error, setError] = useState(false)
  useEffect(() => {
    let active = true
    api.get('api/adaptive').then(r => { if (active) setData(r.data) }).catch(() => { if (active) setError(true) })
    return () => { active = false }
  }, [mode])
  if (error) return <Alert variant="danger">Не удалось получить данные адаптивного обучения.</Alert>
  if (!data) return <Spinner animation="border"/>
  const known = data.topics.filter(t => t.mastery !== null)
  return <section><h1>{mode === 'knowledge' ? 'Граф знаний' : 'Персональные рекомендации'}</h1><p className="text-secondary">На основе результатов тестирования, изученных материалов и связей между темами.</p>
    <div className="stats-grid"><div className="stat"><span>Темы с результатами</span><strong>{known.length} / {data.topics.length}</strong></div><div className="stat"><span>Темы для повторения</span><strong>{known.filter(t => t.mastery < 80).length}</strong></div><div className="stat"><span>Рекомендации</span><strong>{data.recommendations.length}</strong></div></div>
    {mode === 'knowledge' ? <><Card className="mb-3"><Card.Body><h2 className="h5">Зависимости учебных тем</h2><p className="small text-secondary">Стрелка направлена от предшествующей темы к зависимой.</p><KnowledgeGraph topics={data.topics} edges={data.edges}/></Card.Body></Card><Card><Card.Body><Table responsive className="mb-0"><thead><tr><th>Тема</th><th>Тесты</th><th>Материалы</th><th>Освоение</th></tr></thead><tbody>{data.topics.map(t => <tr key={t.id}><td><Link to={`/courses/${t.course_id}`}>{t.title}</Link><div className="small text-secondary">{t.course}</div></td><td>{t.test_score === null ? 'Нет данных' : `${t.test_score}%`}<div className="small text-secondary">Попыток: {t.attempts_used}</div></td><td>{t.progress === null ? 'Нет материалов' : `${t.progress}%`}</td><td><Badge bg={status(t.mastery)[1]}>{status(t.mastery)[0]}</Badge>{t.mastery !== null && <ProgressBar className="mt-2" now={t.mastery} label={`${t.mastery}%`} variant={status(t.mastery)[1]}/>}</td></tr>)}</tbody></Table></Card.Body></Card></> : <><Link to="/knowledge" className="btn btn-outline-primary mb-3">Посмотреть граф знаний</Link>{data.recommendations.length === 0 && <Alert variant="info">Нет материалов для повторения или первичной проверки.</Alert>}{data.recommendations.map((r, i) => <Card className="mb-3" key={`${r.kind}-${r.id}`}><Card.Body><div className="d-flex justify-content-between gap-2 flex-wrap"><h2 className="h5">{i + 1}. {r.title}</h2><Badge bg="secondary">Приоритет: {(100 * r.priority).toFixed(0)}</Badge></div><p className="small text-secondary">{r.topic} · {r.type === 'quiz' ? 'Тестирование' : r.type === 'theory' ? 'Теория' : 'Практика'}</p><p>{r.reason}</p><Link className="btn btn-outline-primary btn-sm" to={r.kind === 'quiz' ? `/quizzes/${r.id}` : `/courses/${r.course_id}`}>{r.kind === 'quiz' ? 'Пройти тест' : 'Открыть дисциплину'}</Link></Card.Body></Card>)}</>}
  </section>
}
