import { useEffect, useState } from 'react'
import { Alert, Table } from 'react-bootstrap'
import { ShieldCheck } from 'lucide-react'
import { api } from '../api/client'

const roles = { student: 'Студент', teacher: 'Преподаватель', admin: 'Администратор' }

export default function Users() {
  const [users, setUsers] = useState(null)
  const [error, setError] = useState(false)

  useEffect(() => {
    let active = true
    api.get('api/admin/users').then((response) => { if (active) setUsers(response.data) }).catch(() => { if (active) setError(true) })
    return () => { active = false }
  }, [])

  if (error) return <Alert variant="danger">Не удалось загрузить пользователей.</Alert>
  if (!users) return <div className="inline-spinner"><div className="spinner-border" role="status"/></div>

  return (
    <section className="section-stack">
      <div className="page-intro">
        <div className="page-intro-text">
          
          <h1 className="page-title">Пользователи платформы</h1>
          <p className="page-subtitle">Просмотр списка учётных записей, ролей и учебных групп.</p>
        </div>
      </div>
      <article className="section-card">
        <h2 className="section-title"><ShieldCheck size={18}/> Реестр пользователей</h2>
        <Table responsive hover>
          <thead><tr><th>Имя</th><th>Почта</th><th>Роль</th><th>Группа</th></tr></thead>
          <tbody>{users.map((user) => <tr key={user.id}><td>{user.name}</td><td>{user.email}</td><td>{roles[user.role]}</td><td>{user.group?.name || '—'}</td></tr>)}</tbody>
        </Table>
      </article>
    </section>
  )
}
