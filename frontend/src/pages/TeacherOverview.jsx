import { useEffect, useState } from 'react'
import { Alert, Button, Table } from 'react-bootstrap'
import { Link } from 'react-router-dom'
import { api } from '../api/client'

const grade = score => score >= 90 ? 5 : score >= 75 ? 4 : score >= 60 ? 3 : 2
// MySQL query builder returns UTC timestamps without an offset; Eloquent returns ISO dates.
const dateOf = value => new Date(typeof value === 'string' && /^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}(\.\d+)?$/.test(value) ? `${value.replace(' ', 'T')}Z` : value)

export default function TeacherOverview() {
  const [data, setData] = useState(null)
  const [error, setError] = useState('')
  const [refresh, setRefresh] = useState(0)

  useEffect(() => {
    let active = true
    let pending = false
    const controller = new AbortController()
    async function load() {
      if (pending) return
      pending = true
      try {
        const options = { signal: controller.signal, params: { _t: Date.now() } }
        const [dashboard, attempts, practice] = await Promise.all([
          api.get('api/dashboard', options),
          api.get('api/attempts', options),
          api.get('api/practice-results', options),
        ])
        if (!active) return
        setData({ dashboard: dashboard.data, attempts: attempts.data, practice: practice.data, updated: new Date() })
        setError('')
      } catch {
        if (active) setError('Не удалось обновить результаты. Нажмите «Обновить».')
      } finally {
        pending = false
      }
    }
    function onFocus() { if (document.visibilityState === 'visible') load() }
    load()
    const timer = setInterval(onFocus, 15000)
    window.addEventListener('focus', onFocus)
    document.addEventListener('visibilitychange', onFocus)
    return () => {
      active = false
      controller.abort()
      clearInterval(timer)
      window.removeEventListener('focus', onFocus)
      document.removeEventListener('visibilitychange', onFocus)
    }
  }, [refresh])

  const practice = data?.practice || []
  const attempts = data?.attempts || []
  const recent = [
    ...attempts.map(a => ({ key: `q${a.id}`, student: a.user?.name, course: a.quiz?.topic?.module?.course?.title, title: a.quiz?.title, type: a.is_demo?'Тест (демо)':'Тест', score: a.score, grade: a.grade, date: dateOf(a.submitted_at), status: 'graded' })),
    ...practice.map(a => ({ key: `p${a.id}`, student: a.student, course: a.course, title: a.material, type: 'Практика', score: a.score, grade: a.status === 'graded' && a.score != null ? grade(Number(a.score)) : null, date: dateOf(a.updated_at || a.created_at), status: a.status, material: a.material_id })),
  ].sort((a,b) => b.date.getTime() - a.date.getTime()).slice(0,12)
  const stats = data?.dashboard?.stats || {}

  return <section className="section-stack">
    <div className="page-intro">
      <div><h1 className="page-title">Обзор обучения</h1>{data && <small className="text-secondary">Обновлено: {data.updated.toLocaleTimeString('ru-RU')}</small>}</div>
      <Button variant="outline-secondary" onClick={() => setRefresh(x => x + 1)}>Обновить</Button>
    </div>
    {error && <Alert variant="warning">{error}</Alert>}
    {!data ? <p>{error ? 'Результаты недоступны.' : 'Загрузка…'}</p> : <>
      <div className="metrics-grid">
        {Object.entries(stats).map(([label, value]) => <article className="metric-card" key={label}><span>{label}</span><strong>{value}</strong></article>)}
        <article className="metric-card"><span>Практические работы</span><strong>{practice.length}</strong></article>
        <article className="metric-card"><span>На проверке</span><strong>{practice.filter(a => a.status === 'pending').length}</strong></article>
      </div>
      <article className="section-card">
        <div className="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3"><h2 className="section-title mb-0">Последние результаты студентов</h2><Link to="/grades">Весь журнал</Link></div>
        {!recent.length ? <p className="text-secondary">Работ пока нет.</p> : <Table responsive hover>
          <thead><tr><th>Студент</th><th>Дисциплина</th><th>Работа</th><th>Результат</th><th>Оценка</th><th>Обновлено</th></tr></thead>
          <tbody>{recent.map(a => <tr key={a.key}><td>{a.student || '—'}</td><td>{a.course || '—'}</td><td>{a.title || '—'}<small className="d-block text-secondary">{a.type}{a.material && <> · <Link to={`/materials/${a.material}`}>Открыть</Link></>}</small></td><td>{a.grade != null ? `${a.score}%` : a.status === 'processing' ? 'Выполняется' : a.status==='returned'?'На доработке':'На проверке'}</td><td>{a.grade ?? '—'}</td><td>{Number.isNaN(a.date.getTime()) ? '—' : a.date.toLocaleString('ru-RU')}</td></tr>)}</tbody>
        </Table>}
      </article>
    </>}
  </section>
}
