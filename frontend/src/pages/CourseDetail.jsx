import { useContext, useEffect, useMemo, useState } from 'react'
import { Link, useParams } from 'react-router-dom'
import { Accordion, Alert, Button, ProgressBar } from 'react-bootstrap'
import { ArrowLeft, BookOpen, CheckCircle2, RefreshCw } from 'lucide-react'
import { AuthContext } from '../contexts/AuthContext'
import { api } from '../api/client'

function MaterialCard({ material }) {
  const done = material.progress?.some(p => p.completed_at)
  return <Link className="list-group-item list-group-item-action d-flex justify-content-between align-items-center py-3" to={`/materials/${material.id}`}><span>{material.title}<small className="d-block text-secondary">{material.type === 'theory' ? 'Теория' : 'Практика'}</small></span><span>{done ? <CheckCircle2 size={18}/> : '→'}</span></Link>
}

export default function CourseDetail() {
  const { id } = useParams()
  const { user } = useContext(AuthContext)
  const [result, setResult] = useState(null)
  const [revision, setRevision] = useState(0)

  useEffect(() => {
    const refresh = () => setRevision((n) => n + 1)
    window.addEventListener('focus', refresh)
    return () => window.removeEventListener('focus', refresh)
  }, [])

  useEffect(() => {
    let active = true
    api.get(`api/courses/${id}`)
      .then(({ data }) => { if (active) setResult({ id, data }) })
      .catch(() => { if (active) setResult({ id, error: true }) })
    return () => { active = false }
  }, [id, revision])

  const student = user.role === 'student'
  const course = result?.data
  const materials = useMemo(() => course ? course.modules.flatMap((module) => module.topics.flatMap((topic) => topic.materials)) : [], [course])
  const completed = materials.filter((material) => material.progress?.some((progress) => progress.completed_at)).length

  if (!result || result.id !== id) return <div className="inline-spinner"><div className="spinner-border" role="status"/></div>
  if (result.error) return <Alert variant="danger">Дисциплина недоступна. <Button variant="link" onClick={() => setRevision((n) => n + 1)}>Повторить</Button> <Link to="/courses">Назад</Link></Alert>

  return (
    <section className="section-stack">
      <div className="page-intro">
        <div className="page-intro-text">
          <Link className="link-back" to="/courses"><ArrowLeft size={16}/> Все дисциплины</Link>
          
          <h1 className="page-title">{course.title}</h1>
          <p className="page-subtitle">{course.description}</p>
        </div>
        <Button variant="outline-secondary" onClick={() => setRevision((n) => n + 1)}><RefreshCw size={16}/> Обновить</Button>
      </div>

      {student && (
        <article className="section-card">
          <div className="section-title"><BookOpen size={18}/> Прогресс по дисциплине</div>
          <div className="progress-label-row"><span>Изучено материалов</span><span className="progress-value">{completed} / {materials.length}</span></div>
          <ProgressBar now={materials.length ? (100 * completed) / materials.length : 0}/>
        </article>
      )}

      <Accordion alwaysOpen>
        {course.modules.map((module) => (
          <Accordion.Item eventKey={String(module.id)} key={module.id}>
            <Accordion.Header>{module.title}</Accordion.Header>
            <Accordion.Body>
              {module.topics.map((topic) => (
                <section key={topic.id} className="mb-4">
                  <h2 className="h5 mb-3">{topic.title}</h2>
                  {topic.materials.map((material) => <MaterialCard key={material.id} material={material}/>) }
                  {topic.quizzes?.length > 0 && (
                    <div className="card-actions">
                      {topic.quizzes.map((quiz) => student ? <Link key={quiz.id} className="btn btn-primary btn-sm" to={`/quizzes/${quiz.id}`}>{quiz.title}</Link> : <div key={quiz.id} className="badge-soft">{quiz.title}</div>)}
                    </div>
                  )}
                </section>
              ))}
            </Accordion.Body>
          </Accordion.Item>
        ))}
      </Accordion>
    </section>
  )
}
