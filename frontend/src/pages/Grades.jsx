import { useContext, useEffect, useState } from 'react'
import { Alert, Card, Spinner, Table } from 'react-bootstrap'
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
  const student = user.role === 'student'
  return <section><h1 className="h3">{student ? 'Успеваемость' : 'Электронный журнал'}</h1>{error ? <Alert variant="danger">Не удалось загрузить результаты.</Alert> : !rows ? <Spinner animation="border"/> : <><Card className="mb-3"><Card.Body>Попыток: {rows.length} · Средняя оценка по попыткам: {rows.length ? (rows.reduce((s, a) => s + a.grade, 0) / rows.length).toFixed(2) : '—'}</Card.Body></Card><Card><Card.Body><Table responsive hover><thead><tr>{!student && <th>Студент</th>}<th>Дисциплина</th><th>Тест</th><th>Результат</th><th>Оценка</th><th>Дата</th></tr></thead><tbody>{rows.map(a => <tr key={a.id}>{!student && <td>{a.user.name}</td>}<td>{a.quiz.topic.module.course.title}</td><td>{a.quiz.title}</td><td>{a.score}% ({a.correct_count}/{a.question_count})</td><td>{a.grade}</td><td>{new Date(a.submitted_at).toLocaleString('ru-RU')}</td></tr>)}</tbody></Table>{!rows.length && <p className="text-secondary">Пока нет завершённых попыток.</p>}</Card.Body></Card></>}</section>
}
