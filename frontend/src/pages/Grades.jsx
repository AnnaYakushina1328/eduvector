import { useContext, useEffect, useState } from 'react'
import { Alert, Card, Spinner, Table, Form, Row, Col } from 'react-bootstrap'
import { AuthContext } from '../contexts/AuthContext'
import { api } from '../api/client'

export default function Grades() {
  const { user } = useContext(AuthContext)
  const [rows, setRows] = useState(null)
  const [error, setError] = useState(false)
  useEffect(() => {
    let active = true
    api.get('api/attempts').then(({ data }) => { if (active) setRows(data) }).catch(() => { if (active) setError(true) })
    return () => { active = false }
  }, [])
  const [course, setCourse] = useState('')
  const [person, setPerson] = useState('')
  const [quiz, setQuiz] = useState('')
  const filtered = (rows || []).filter(a => (!course || String(a.quiz.topic.module.course.id) === course) && (!person || String(a.user.id) === person) && (!quiz || String(a.quiz.id) === quiz))
  const choices = (fn) => [...new Map((rows || []).map(a => { const x = fn(a); return [x.id, x] })).values()]
  const student = user.role === 'student'
  return <section><h1 className="h3">{student ? 'Успеваемость' : 'Электронный журнал'}</h1>{error ? <Alert variant="danger">Не удалось загрузить результаты.</Alert> : !rows ? <Spinner animation="border"/> : <><Row className="mb-3 g-2">{[[course,setCourse,choices(a=>a.quiz.topic.module.course),'Все дисциплины'],[quiz,setQuiz,choices(a=>a.quiz),'Все тесты'],...(!student?[[person,setPerson,choices(a=>a.user),'Все студенты']]:[])].map(([value,set,items,label])=><Col key={label}><Form.Select aria-label={label} value={value} onChange={e=>set(e.target.value)}><option value="">{label}</option>{items.map(x=><option key={x.id} value={x.id}>{x.title || x.name}</option>)}</Form.Select></Col>)}</Row><Card className="mb-3"><Card.Body>Попыток: {filtered.length} · Средняя оценка по попыткам: {filtered.length ? (filtered.reduce((s, a) => s + a.grade, 0) / filtered.length).toFixed(2) : '—'}</Card.Body></Card><Card><Card.Body><Table responsive hover><thead><tr>{!student && <th>Студент</th>}<th>Дисциплина</th><th>Тест</th><th>Результат</th><th>Оценка</th><th>Дата</th></tr></thead><tbody>{filtered.map(a => <tr key={a.id}>{!student && <td>{a.user.name}</td>}<td>{a.quiz.topic.module.course.title}</td><td>{a.quiz.title}</td><td>{a.score}% ({a.correct_count}/{a.question_count})</td><td>{a.grade}</td><td>{new Date(a.submitted_at).toLocaleString('ru-RU')}</td></tr>)}</tbody></Table>{!filtered.length && <p className="text-secondary">Пока нет завершённых попыток.</p>}</Card.Body></Card></>}</section>
}
