import { useContext, useState } from 'react'
import { Alert, Button, Form } from 'react-bootstrap'
import { Camera, ShieldCheck, UserRound } from 'lucide-react'
import { AuthContext } from '../contexts/AuthContext'
import { api } from '../api/client'
import '../styles/profile.css'

const roles = { student: 'Студент', teacher: 'Преподаватель', admin: 'Администратор' }
function errorMessage(error) {
  const fields = error.response?.data?.errors
  return (fields && Object.values(fields).flat()[0]) || error.response?.data?.message || 'Не удалось сохранить изменения. Повторите попытку.'
}

export default function Profile() {
  const { user, updateUser } = useContext(AuthContext)
  const [email, setEmail] = useState(user.email)
  const [emailPassword, setEmailPassword] = useState('')
  const [current, setCurrent] = useState('')
  const [password, setPassword] = useState('')
  const [confirmation, setConfirmation] = useState('')
  const [file, setFile] = useState(null)
  const [fileKey, setFileKey] = useState(0)
  const [busy, setBusy] = useState(false)
  const [notice, setNotice] = useState(null)
  const initials = user.name.split(/\s+/).slice(0, 2).map(p => p[0]).join('').toUpperCase()

  async function perform(task, message) {
    setBusy(true)
    setNotice(null)
    try {
      await task()
      setNotice({ variant: 'success', text: message })
    } catch (error) {
      setNotice({ variant: 'danger', text: errorMessage(error) })
    } finally { setBusy(false) }
  }
  function updateEmail(e) {
    e.preventDefault()
    void perform(async () => {
      const { data } = await api.put('api/profile', { email, current_password: emailPassword })
      updateUser(data)
      setEmail(data.email)
      setEmailPassword('')
    }, 'Электронная почта изменена. Используйте её при следующем входе.')
  }
  function updatePassword(e) {
    e.preventDefault()
    void perform(async () => {
      await api.put('api/profile/password', { current_password: current, password, password_confirmation: confirmation })
      setCurrent(''); setPassword(''); setConfirmation('')
    }, 'Пароль изменён.')
  }
  function upload(e) {
    e.preventDefault()
    if (!file) return
    void perform(async () => {
      const form = new FormData()
      form.append('avatar', file)
      const { data } = await api.post('api/profile/avatar', form)
      updateUser(data); setFile(null); setFileKey(k => k + 1)
    }, 'Фотография обновлена.')
  }
  function remove() {
    void perform(async () => {
      const { data } = await api.delete('api/profile/avatar')
      updateUser(data); setFile(null); setFileKey(k => k + 1)
    }, 'Фотография удалена.')
  }
  return <section className="lw-page profile-page">
    <header className="lw-heading"><h1>Личный кабинет</h1></header>
    <p className="text-secondary">Управляйте фотографией, электронной почтой и паролем своей учётной записи.</p>
    {notice && <Alert variant={notice.variant} role="status">{notice.text}</Alert>}
    <div className="lw-surface profile-hero">
      <div className="profile-photo">{user.avatar_url ? <img src={user.avatar_url} alt="Фотография профиля"/> : <span>{initials}</span>}</div>
      <div className="profile-identity"><h2>{user.name}</h2><p>{roles[user.role]}{user.group ? ` · ${user.group.name}` : ''}</p><small>{user.email}</small></div>
      <Form className="profile-upload" onSubmit={upload}>
        <Form.Group controlId="profile-avatar"><Form.Label><Camera size={17}/> Фотография</Form.Label><Form.Control key={fileKey} type="file" accept="image/jpeg,image/png,image/webp" onChange={e => setFile(e.target.files?.[0] || null)} disabled={busy}/><Form.Text>JPG, PNG или WebP, до 2 МБ.</Form.Text></Form.Group>
        <div className="d-flex gap-2 flex-wrap mt-2"><Button size="sm" type="submit" disabled={busy || !file}>Загрузить</Button>{user.avatar_url && <Button size="sm" variant="outline-secondary" type="button" disabled={busy} onClick={remove}>Удалить</Button>}</div>
      </Form>
    </div>
    <div className="profile-columns">
      <Form onSubmit={updateEmail} className="lw-surface profile-panel">
        <h2><UserRound size={20}/> Персональные данные</h2>
        <Form.Group className="mb-3" controlId="profile-name"><Form.Label>ФИО</Form.Label><Form.Control value={user.name} readOnly/><Form.Text>ФИО и учебную группу изменяет администратор.</Form.Text></Form.Group>
        <Form.Group className="mb-3" controlId="profile-email"><Form.Label>Электронная почта</Form.Label><Form.Control type="email" autoComplete="email" maxLength={255} required value={email} onChange={e => setEmail(e.target.value)}/></Form.Group>
        <Form.Group className="mb-3" controlId="profile-email-password"><Form.Label>Текущий пароль для подтверждения</Form.Label><Form.Control type="password" autoComplete="current-password" required value={emailPassword} onChange={e => setEmailPassword(e.target.value)}/></Form.Group>
        <Button type="submit" disabled={busy || email.trim() === user.email}>Сохранить почту</Button>
      </Form>
      <Form onSubmit={updatePassword} className="lw-surface profile-panel">
        <h2><ShieldCheck size={20}/> Безопасность</h2>
        <Form.Group className="mb-3" controlId="profile-current"><Form.Label>Текущий пароль</Form.Label><Form.Control type="password" autoComplete="current-password" required value={current} onChange={e => setCurrent(e.target.value)}/></Form.Group>
        <Form.Group className="mb-3" controlId="profile-password"><Form.Label>Новый пароль</Form.Label><Form.Control type="password" autoComplete="new-password" required minLength={8} maxLength={72} value={password} onChange={e => setPassword(e.target.value)}/><Form.Text>Не менее 8 символов.</Form.Text></Form.Group>
        <Form.Group className="mb-3" controlId="profile-confirmation"><Form.Label>Подтверждение нового пароля</Form.Label><Form.Control type="password" autoComplete="new-password" required minLength={8} maxLength={72} value={confirmation} onChange={e => setConfirmation(e.target.value)}/></Form.Group>
        <Button type="submit" disabled={busy || !password || password !== confirmation}>Изменить пароль</Button>
      </Form>
    </div>
  </section>
}
