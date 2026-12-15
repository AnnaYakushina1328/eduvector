import { useContext, useEffect, useState } from 'react'
import { Link, useParams } from 'react-router-dom'
import { Accordion, Alert, Button, ProgressBar } from 'react-bootstrap'
import { ArrowLeft, ArrowRight, BookOpen, Lock, RefreshCw } from 'lucide-react'
import { AuthContext } from '../contexts/AuthContext'
import { api } from '../api/client'
import LearningStatus, { StatusLegend } from '../components/LearningStatus'
import { completionState } from '../components/completionState'

function ActionRow({ item, type, student }) {
  const quiz = type === 'quiz'
  const url = quiz ? `/quizzes/${item.id}` : `/materials/${item.id}`
  const status = item.learning_status
  const tone = completionState(status).tone
  const description = quiz ? 'Тест' : type === 'theory' ? 'Теория' : 'Практика'
  const title = <><strong>{item.title}</strong><small>{description}{quiz && student && item.best_score != null ? ` · лучший результат ${item.best_score}%` : ''}</small></>
  if (!student) {
    return quiz ? <div className="ev-learning-row ev-learning-neutral"><div className="ev-learning-title">{title}</div></div> : <Link className="ev-learning-row ev-learning-neutral" to={url}><div className="ev-learning-title">{title}</div><ArrowRight size={17}/></Link>
  }
  if (item.locked) return <div className={`ev-learning-row ev-learning-${tone} ev-locked`} aria-disabled="true">
    <span className="ev-learning-icon"><LearningStatus value={status}/></span><div className="ev-learning-title">{title}<small>{item.blocked_by ? `Сначала завершите: ${item.blocked_by.title}` : 'Пока недоступно'}</small></div><Lock size={17}/>
  </div>
  return <Link className={`ev-learning-row ev-learning-${tone}`} to={url}>
    <span className="ev-learning-icon"><LearningStatus value={status}/></span>
    <div className="ev-learning-title">{title}</div>
    <ArrowRight size={17} className="ev-learning-arrow" aria-hidden="true"/>
  </Link>
}

export default function CourseDetail() {
  const { id } = useParams()
  const { user } = useContext(AuthContext)
  const [result, setResult] = useState(null)
  const [revision, setRevision] = useState(0)

  useEffect(() => {
    const refresh = () => setRevision(n => n + 1)
    window.addEventListener('focus', refresh)
    const timer = user.role === 'student' ? setInterval(refresh, 15000) : null
    return () => { window.removeEventListener('focus', refresh); clearInterval(timer) }
  }, [user.role])

  useEffect(() => {
    let active = true
    api.get(`api/courses/${id}`)
      .then(({ data }) => { if (active) setResult({ id, data }) })
      .catch(() => { if (active) setResult({ id, error: true }) })
    return () => { active = false }
  }, [id, revision])

  if (!result || result.id !== id) return <div className="inline-spinner"><div className="spinner-border" role="status"/></div>
  if (result.error) return <Alert variant="danger">Дисциплина недоступна. <Button variant="link" onClick={() => setRevision(n => n + 1)}>Повторить</Button> <Link to="/courses">Назад</Link></Alert>

  const student = user.role === 'student'
  const course = result.data
  const progress = course.learning_progress
  const next = course.modules.flatMap(m => m.topics).filter(t => !t.locked).flatMap(t => [...t.materials.filter(m=>m.type==='theory'), ...t.materials.filter(m=>m.type==='practice'), ...(t.quizzes||[]).map(q=>({...q,type:'quiz'}))]).find(a => !a.locked && !['completed','pending','unavailable'].includes(a.learning_status))
  const initialModule = course.modules.find(module => module.topics.some(topic => topic.learning_status !== 'completed' && topic.learning_status !== 'empty')) || course.modules[0]

  return <section className="section-stack ev-course-detail">
    <div className="page-intro">
      <div className="page-intro-text">
        <Link className="link-back" to="/courses"><ArrowLeft size={16}/> Все дисциплины</Link>
        <h1 className="page-title">{course.title}</h1>
        <p className="page-subtitle">{course.description}</p>
      </div>
      <Button variant="outline-secondary" onClick={() => setRevision(n => n + 1)}><RefreshCw size={16}/> Обновить</Button>
    </div>
    {student && progress && <article className="section-card ev-course-progress">
      <div className="section-title"><BookOpen size={18}/> Прогресс по дисциплине</div>
      <div className="ev-course-progress-top"><strong>{progress.percent}%</strong><span>Выполнено {progress.completed} из {progress.total} учебных действий</span></div>
      <ProgressBar now={progress.percent} aria-label="Выполнено учебных действий"/>
      <div className="text-secondary small mt-2">Завершено тем: {progress.completed_topics} из {progress.total_topics}. Тест засчитывается от 60 %.</div>
      <StatusLegend/>
      {next && <Link className="btn btn-primary mt-3" to={`/${next.type==='quiz'?'quizzes':'materials'}/${next.id}`}>Продолжить: {next.title} <ArrowRight size={16}/></Link>}
      <div className="small text-secondary mt-2">Следующая тема открывается после завершения всех действий предыдущих тем.</div>
    </article>}
    {student && !progress && <Alert variant="warning">Сведения о выполнении недоступны. Обновите серверную часть и повторите запрос.</Alert>}
    <Accordion key={id} alwaysOpen defaultActiveKey={initialModule ? [String(initialModule.id)] : []}>
      {course.modules.map(module => <Accordion.Item eventKey={String(module.id)} key={module.id}>
        <Accordion.Header>{module.title}</Accordion.Header>
        <Accordion.Body>
          {module.topics.map(topic => <section key={topic.id} className="ev-learning-topic">
            <div className="ev-learning-topic-head"><h2 className="h5 mb-0">{topic.title}</h2>{student && progress && <><span className="text-secondary small">{topic.learning_progress.completed}/{topic.learning_progress.total}</span><LearningStatus value={topic.learning_status}/>{topic.locked && <span className="ev-lock-note"><Lock size={15}/> Закрыто до завершения темы «{topic.blocked_by?.title}»</span>}</>}</div>
            <div className="ev-learning-list">
              {topic.materials.map(material => <ActionRow key={`m${material.id}`} item={material} type={material.type} student={student && !!progress}/>)}
              {topic.quizzes?.map(quiz => <ActionRow key={`q${quiz.id}`} item={quiz} type="quiz" student={student && !!progress}/>)}
              {!topic.materials.length && !topic.quizzes?.length && <p className="text-secondary small mb-0">Материалы ещё не добавлены.</p>}
            </div>
          </section>)}
          {!module.topics.length && <p className="text-secondary">Темы ещё не добавлены.</p>}
        </Accordion.Body>
      </Accordion.Item>)}
    </Accordion>
    {!course.modules.length && <div className="section-card text-secondary">В дисциплине пока нет модулей.</div>}
  </section>
}
