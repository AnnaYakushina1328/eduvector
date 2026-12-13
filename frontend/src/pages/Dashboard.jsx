import { useEffect, useState } from 'react'
import { Alert, Spinner, Table } from 'react-bootstrap'
import { api } from '../api/client'
export default function Dashboard() {
  const [data, setData] = useState(null)
  const [error, setError] = useState('')
  useEffect(() => { let active = true; api.get('api/dashboard').then(r => { if (active) setData(r.data) }).catch(() => { if (active) setError('Не удалось загрузить данные.') }); return () => { active = false } }, [])
  if (error) return <Alert variant="danger">{error}</Alert>
  if (!data) return <Spinner animation="border" role="status"/>
  return <><h1>Обзор обучения</h1><p className="text-secondary">Сведения об образовательном процессе</p><div className="stats-grid">{Object.entries(data.stats).map(([label, value]) => <section className="stat" key={label}><span>{label}</span><strong>{value}</strong></section>)}</div><section className="panel"><h2>Дисциплины</h2><Table responsive hover><thead><tr><th>Название</th><th>Преподаватель</th><th>Модули</th></tr></thead><tbody>{data.courses.map(c => <tr key={c.id}><td>{c.title}<small className="d-block text-secondary">{c.description}</small></td><td>{c.teacher?.name || '—'}</td><td>{c.modules_count}</td></tr>)}</tbody></Table>{!data.courses.length && <p className="text-secondary">Дисциплины пока не назначены.</p>}</section></>
}
