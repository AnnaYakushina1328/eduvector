import { useEffect, useState } from 'react'
import { Link, useParams } from 'react-router-dom'
import { Accordion, Alert, Card, Spinner } from 'react-bootstrap'
import { api } from '../api/client'

export default function CourseDetail() {
  const { id } = useParams()
  const [result, setResult] = useState(null)
  useEffect(() => {
    let active = true
    api.get(`api/courses/${id}`).then(({ data }) => { if (active) setResult({ id, data }) })
      .catch(() => { if (active) setResult({ id, error: true }) })
    return () => { active = false }
  }, [id])
  if (!result || result.id !== id) return <Spinner animation="border"/>
  if (result.error) return <Alert variant="danger">Дисциплина недоступна. <Link to="/courses">Назад</Link></Alert>
  const course = result.data
  return <section><Link to="/courses">Все дисциплины</Link><h1 className="h3 mt-3">{course.title}</h1><p>{course.description}</p>
    <Accordion>{course.modules.map(module => <Accordion.Item eventKey={String(module.id)} key={module.id}><Accordion.Header>{module.title}</Accordion.Header><Accordion.Body>{module.topics.map(topic => <section key={topic.id} className="mb-4"><h2 className="h5">{topic.title}</h2>{topic.materials.map(material => <Card key={material.id} className="mb-2"><Card.Body><Card.Title className="h6">{material.title}</Card.Title><Card.Subtitle className="small text-secondary mb-2">{material.type === 'theory' ? 'Теория' : 'Практика'} · Сложность: {material.difficulty}</Card.Subtitle><Card.Text style={{ whiteSpace: 'pre-wrap' }}>{material.content}</Card.Text></Card.Body></Card>)}</section>)}</Accordion.Body></Accordion.Item>)}</Accordion>
  </section>
}
