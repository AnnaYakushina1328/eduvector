import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import { Alert, Button, ProgressBar } from 'react-bootstrap'
import { ArrowRight } from 'lucide-react'
import { api } from '../api/client'
import LearningStatus from './LearningStatus'

import { studyUrl } from './studyUrl'

// Reload after saved assessment, on focus, and on return from a teacher review.
export default function StudyNext({ base, revision, enabled = true, busy = false }) {
  const [snapshot, setSnapshot] = useState(null)
  const [refresh, setRefresh] = useState(0)
  useEffect(() => {
    if (!enabled) return
    const reload = () => setRefresh(n => n + 1)
    window.addEventListener('focus', reload)
    const timer = setInterval(reload, 15000)
    return () => { window.removeEventListener('focus', reload); clearInterval(timer) }
  }, [enabled])
  useEffect(() => {
    if (!enabled) return
    let active = true
    api.get(`${base}/navigation`).then(({data}) => { if (active) setSnapshot({base, revision, data}) }).catch(() => { if (active) setSnapshot({base, revision, error: true}) })
    return () => { active = false }
  }, [base, revision, refresh, enabled])
  if (!enabled) return null
  if (!snapshot || snapshot.base !== base || snapshot.revision !== revision || busy) return <p className="text-secondary small">Обновление прогресса…</p>
  if (snapshot.error) return <Alert variant="warning">Не удалось получить актуальный прогресс. <Button variant="link" onClick={() => setRefresh(n => n + 1)}>Обновить</Button> <Link to="/courses">Дисциплины</Link></Alert>
  const {current, next, course_id, progress} = snapshot.data
  return <section className="ev-study-next">
    <div className="d-flex flex-wrap justify-content-between align-items-center gap-2"><LearningStatus value={current.learning_status}/><small>Выполнено {progress.completed} из {progress.total}</small></div>
    <ProgressBar now={progress.percent} aria-label="Прогресс дисциплины"/>
    {current.learning_status === 'completed' ? <div className="d-flex flex-wrap gap-2 align-items-center">
      {next ? <Link className="btn btn-primary" to={studyUrl(next)}>Далее: {next.title} <ArrowRight size={16}/></Link> : <span className="text-secondary">{progress.completed === progress.total ? 'Дисциплина завершена.' : 'Нет доступного следующего действия. Проверьте незавершённые работы.'}</span>}
      <Link className="btn btn-outline-primary" to="/route">Продолжить по моему маршруту</Link>
    </div> : <div className="text-secondary small">{current.learning_status === 'pending' ? 'Дождитесь оценки преподавателя.' : 'Завершите это действие, чтобы перейти дальше.'}</div>}
    <Link to={`/courses/${course_id}`}>К дисциплине</Link>
  </section>
}
