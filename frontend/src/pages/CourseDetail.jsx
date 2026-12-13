import { useContext, useEffect, useState } from 'react'
import { Link, useParams } from 'react-router-dom'
import { Accordion, Alert, Button, Card, ProgressBar, Spinner } from 'react-bootstrap'
import { AuthContext } from '../contexts/AuthContext'
import { api } from '../api/client'

function MaterialCard({ material, student, onComplete }) {
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState(false)
  const done = material.progress?.some(p => p.completed_at)
  async function complete() {
    setBusy(true); setError(false)
    try { await api.post(`api/materials/${material.id}/complete`); onComplete(material.id) }
    catch { setError(true) } finally { setBusy(false) }
  }
  return <Card className="mb-2"><Card.Body>
    <Card.Title className="h6">{material.title}</Card.Title>
    <Card.Subtitle className="small text-secondary mb-2">{material.type === 'theory' ? 'Теория' : 'Практика'} · Сложность: {material.difficulty}</Card.Subtitle>
    <Card.Text style={{ whiteSpace: 'pre-wrap' }}>{material.content}</Card.Text>
    {student && <Button size="sm" variant={done ? 'success' : 'outline-primary'} disabled={busy || done} onClick={complete}>{done ? 'Изучено' : 'Отметить изученным'}</Button>}
    {error && <Alert variant="danger" className="mt-2">Не удалось сохранить прогресс.</Alert>}
  </Card.Body></Card>
}
export default function CourseDetail() {
  const { id } = useParams()
  const { user } = useContext(AuthContext)
  const [result, setResult] = useState(null)
  const [revision, setRevision] = useState(0)
  useEffect(() => {
    const refresh = () => setRevision(n => n + 1)
    window.addEventListener('focus', refresh)
    return () => window.removeEventListener('focus', refresh)
  }, [])
  useEffect(() => {
    let active = true
    api.get(`api/courses/${id}`).then(({ data }) => { if (active) setResult({ id, data }) })
      .catch(() => { if (active) setResult({ id, error: true }) })
    return () => { active = false }
  }, [id, revision])
  if (!result || result.id !== id) return <Spinner animation="border"/>
  if (result.error) return <Alert variant="danger">Дисциплина недоступна. <Button variant="link" onClick={() => setRevision(n => n + 1)}>Повторить</Button> <Link to="/courses">Назад</Link></Alert>
  const course = result.data
  const student = user.role === 'student'
  const materials = course.modules.flatMap(m => m.topics.flatMap(t => t.materials))
  const completed = materials.filter(m => m.progress?.some(p => p.completed_at)).length
  function onComplete(mid) {
    setResult(prev => ({ ...prev, data: { ...prev.data, modules: prev.data.modules.map(m => ({ ...m, topics: m.topics.map(t => ({ ...t, materials: t.materials.map(a => a.id === mid ? { ...a, progress: [{ completed_at: new Date().toISOString() }] } : a) })) })) } }))
  }
  return <section><div className="d-flex justify-content-between align-items-center"><Link to="/courses">Все дисциплины</Link><Button variant="outline-secondary" size="sm" onClick={() => setRevision(n => n + 1)}>Обновить</Button></div><h1 className="h3 mt-3">{course.title}</h1><p>{course.description}</p>
    {student && <Card className="mb-3"><Card.Body>Изучено материалов: {completed} / {materials.length}<ProgressBar className="mt-2" now={materials.length ? 100 * completed / materials.length : 0}/></Card.Body></Card>}
    <Accordion>{course.modules.map(module => <Accordion.Item eventKey={String(module.id)} key={module.id}><Accordion.Header>{module.title}</Accordion.Header><Accordion.Body>{module.topics.map(topic => <section key={topic.id} className="mb-4"><h2 className="h5">{topic.title}</h2>{topic.materials.map(material => <MaterialCard key={material.id} material={material} student={student} onComplete={onComplete}/>)}{topic.quizzes?.map(quiz => student ? <Link key={quiz.id} className="btn btn-primary btn-sm mt-2 me-2" to={`/quizzes/${quiz.id}`}>{quiz.title}</Link> : <div key={quiz.id}>{quiz.title}</div>)}</section>)}</Accordion.Body></Accordion.Item>)}</Accordion>
  </section>
}
