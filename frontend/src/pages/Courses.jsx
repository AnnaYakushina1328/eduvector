import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import { Alert, Button, Form, Spinner } from 'react-bootstrap'
import { ArrowRight, RefreshCw } from 'lucide-react'
import { api } from '../api/client'
import '../styles/learning-workspace.css'

export default function Courses() {
  const [courses, setCourses] = useState(null)
  const [error, setError] = useState(false)
  const [revision, setRevision] = useState(0)
  const [search, setSearch] = useState('')
  useEffect(() => {
    const refresh = () => setRevision(n => n + 1)
    window.addEventListener('focus', refresh)
    return () => window.removeEventListener('focus', refresh)
  }, [])
  useEffect(() => {
    let active = true
    api.get('api/courses').then(({data}) => { if (active) { setCourses(data); setError(false) } }).catch(() => { if (active) setError(true) })
    return () => { active = false }
  }, [revision])
  const filtered = (courses || []).filter(c => c.title.toLowerCase().includes(search.trim().toLowerCase()))
  return <section className="lw-page">
    <header className="lw-heading"><h1>Дисциплины <small>{courses?.length ?? ''}</small></h1><Button variant="outline-secondary" size="sm" onClick={() => setRevision(n => n + 1)} aria-label="Обновить"><RefreshCw size={17}/></Button></header>
    <Form.Control className="lw-search" aria-label="Поиск дисциплины" placeholder="Поиск дисциплины" value={search} onChange={e => setSearch(e.target.value)}/>
    {error ? <Alert variant="danger">Не удалось загрузить дисциплины.</Alert> : !courses ? <Spinner animation="border"/> : <div className="lw-surface">
      <div className="lw-course-row lw-column-head"><span>Название</span><span>Преподаватель</span><span>Модули</span><span/></div>
      {filtered.map(c => <Link className="lw-course-row lw-course-link" key={c.id} to={`/courses/${c.id}`}><strong>{c.title}</strong><span>{c.teacher?.name || '—'}</span><span>{c.modules_count}</span><ArrowRight size={18}/></Link>)}
      {!filtered.length && <div className="lw-empty">Нет дисциплин.</div>}
    </div>}
  </section>
}
