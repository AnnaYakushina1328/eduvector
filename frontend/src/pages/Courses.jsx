import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import { Alert, Button, Card, Row, Col, Spinner } from 'react-bootstrap'
import { api } from '../api/client'

export default function Courses() {
  const [courses, setCourses] = useState(null)
  const [error, setError] = useState(false)
  const [revision, setRevision] = useState(0)
  useEffect(() => {
    const refresh = () => setRevision(n => n + 1)
    window.addEventListener('focus', refresh)
    return () => window.removeEventListener('focus', refresh)
  }, [])
  useEffect(() => {
    let active = true
    api.get('api/courses').then(({ data }) => { if (active) { setCourses(data); setError(false) } })
      .catch(() => { if (active) setError(true) })
    return () => { active = false }
  }, [revision])
  return <section><div className="d-flex justify-content-between align-items-center mb-4"><h1 className="h3 mb-0">Учебные дисциплины</h1><Button variant="outline-secondary" size="sm" onClick={() => setRevision(n => n + 1)}>Обновить</Button></div>
    {error ? <Alert variant="danger">Не удалось загрузить дисциплины.</Alert> : !courses ? <Spinner animation="border"/> : !courses.length ? <Alert variant="info">Нет доступных дисциплин.</Alert> : <Row className="g-3">{courses.map(course => <Col md={6} xl={4} key={course.id}><Card className="h-100"><Card.Body><Card.Title>{course.title}</Card.Title><Card.Text>{course.description}</Card.Text><p className="text-secondary small">{course.teacher?.name || 'Преподаватель не назначен'} · Модулей: {course.modules_count}</p><Link className="btn btn-outline-primary" to={`/courses/${course.id}`}>Открыть</Link></Card.Body></Card></Col>)}</Row>}
  </section>
}
