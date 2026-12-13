import { useEffect, useState } from 'react'
import { Alert, Table, Spinner } from 'react-bootstrap'
import { api } from '../api/client'
const roles = { student: 'Студент', teacher: 'Преподаватель', admin: 'Администратор' }
export default function Users() {
  const [users, setUsers] = useState(null)
  const [error, setError] = useState(false)
  useEffect(() => { let active = true; api.get('api/admin/users').then(r => { if (active) setUsers(r.data) }).catch(() => { if (active) setError(true) }); return () => { active = false } }, [])
  if (error) return <Alert variant="danger">Не удалось загрузить пользователей.</Alert>
  if (!users) return <Spinner animation="border" role="status"/>
  return <><h1>Пользователи</h1><section className="panel"><Table responsive hover><thead><tr><th>Имя</th><th>Почта</th><th>Роль</th><th>Группа</th></tr></thead><tbody>{users.map(u => <tr key={u.id}><td>{u.name}</td><td>{u.email}</td><td>{roles[u.role]}</td><td>{u.group?.name || '—'}</td></tr>)}</tbody></Table></section></>
}
