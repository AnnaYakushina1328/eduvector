import { useContext, useEffect, useMemo, useState } from 'react'
import { Alert, Form, Table } from 'react-bootstrap'
import { ClipboardList, Filter } from 'lucide-react'
import { AuthContext } from '../contexts/AuthContext'
import { api } from '../api/client'

export default function Grades() {
  const { user } = useContext(AuthContext)
  const [rows, setRows] = useState(null)
  const [error, setError] = useState(false)
  const [course, setCourse] = useState('')
  const [person, setPerson] = useState('')
  const [quiz, setQuiz] = useState('')

  useEffect(() => {
    let active = true
    api.get('api/attempts')
      .then(({ data }) => { if (active) setRows(data) })
      .catch(() => { if (active) setError(true) })
    return () => { active = false }
  }, [])

  const choices = (fn) => [...new Map((rows || []).map((attempt) => { const value = fn(attempt); return [value.id, value] })).values()]
  const student = user.role === 'student'
  const filtered = useMemo(() => (rows || []).filter((attempt) => (!course || String(attempt.quiz.topic.module.course.id) === course) && (!person || String(attempt.user.id) === person) && (!quiz || String(attempt.quiz.id) === quiz)), [rows, course, person, quiz])
  const average = filtered.length ? (filtered.reduce((sum, attempt) => sum + attempt.grade, 0) / filtered.length).toFixed(2) : '—'

  return (
    <section className="section-stack">
      <div className="page-intro">
        <div className="page-intro-text">
          
          <h1 className="page-title">{student ? 'Успеваемость' : 'Электронный журнал'}</h1>
          <p className="page-subtitle">Просмотр завершённых попыток, фильтрация по дисциплинам и тестам, анализ текущих результатов.</p>
        </div>
      </div>
      {error ? <Alert variant="danger">Не удалось загрузить результаты.</Alert> : !rows ? <div className="inline-spinner"><div className="spinner-border" role="status"/></div> : (
        <>
          <article className="section-card">
            <div className="section-title"><Filter size={18}/> Фильтры</div>
            <div className="filter-row">
              <Form.Select aria-label="Все дисциплины" value={course} onChange={(e) => setCourse(e.target.value)}>
                <option value="">Все дисциплины</option>
                {choices((item) => item.quiz.topic.module.course).map((item) => <option key={item.id} value={item.id}>{item.title}</option>)}
              </Form.Select>
              <Form.Select aria-label="Все тесты" value={quiz} onChange={(e) => setQuiz(e.target.value)}>
                <option value="">Все тесты</option>
                {choices((item) => item.quiz).map((item) => <option key={item.id} value={item.id}>{item.title}</option>)}
              </Form.Select>
              {!student && <Form.Select aria-label="Все студенты" value={person} onChange={(e) => setPerson(e.target.value)}>
                <option value="">Все студенты</option>
                {choices((item) => item.user).map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}
              </Form.Select>}
            </div>
          </article>
          <article className="metrics-grid">
            <div className="metric-card"><strong>{filtered.length}</strong><span>Попыток</span></div>
            <div className="metric-card"><strong>{average}</strong><span>Средняя оценка</span></div>
          </article>
          <article className="section-card">
            <h2 className="section-title"><ClipboardList size={18}/> История результатов</h2>
            {!filtered.length ? <div className="empty-state">Пока нет завершённых попыток.</div> : (
              <Table responsive hover>
                <thead>
                  <tr>{!student && <th>Студент</th>}<th>Дисциплина</th><th>Тест</th><th>Результат</th><th>Оценка</th><th>Дата</th></tr>
                </thead>
                <tbody>
                  {filtered.map((attempt) => (
                    <tr key={attempt.id}>
                      {!student && <td>{attempt.user.name}</td>}
                      <td>{attempt.quiz.topic.module.course.title}</td>
                      <td>{attempt.quiz.title}</td>
                      <td>{attempt.score}% ({attempt.correct_count}/{attempt.question_count})</td>
                      <td>{attempt.grade}</td>
                      <td>{new Date(attempt.submitted_at).toLocaleString('ru-RU')}</td>
                    </tr>
                  ))}
                </tbody>
              </Table>
            )}
          </article>
        </>
      )}
    </section>
  )
}
