import { useState } from 'react'
import { Link, useLocation, useNavigate } from 'react-router-dom'
import { Alert, Button, Form } from 'react-bootstrap'
import { GraduationCap, ShieldCheck } from 'lucide-react'
import { api } from '../api/client'

export default function PasswordRecovery({ reset = false }) {
  const location = useLocation()
  const navigate = useNavigate()
  const params = new URLSearchParams(location.hash.slice(1) || location.search)
  const token = reset ? params.get('token') || '' : ''
  const [email, setEmail] = useState(reset ? params.get('email') || '' : '')
  const [password, setPassword] = useState('')
  const [confirmation, setConfirmation] = useState('')
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')
  const [success, setSuccess] = useState('')
  async function submit(e) {
    e.preventDefault()
    setBusy(true); setError(''); setSuccess('')
    try {
      await api.get('sanctum/csrf-cookie')
      const { data } = await api.post(reset ? 'api/reset-password' : 'api/forgot-password', reset ? { email, token, password, password_confirmation: confirmation } : { email })
      setSuccess(data.message); setPassword(''); setConfirmation('')
      if (reset) navigate('/reset-password', { replace: true })
    } catch (err) {
      const fields = err.response?.data?.errors
      setError((fields && Object.values(fields).flat()[0]) || err.response?.data?.message || 'Не удалось выполнить запрос. Попробуйте позже.')
    } finally { setBusy(false) }
  }
  return <main className="login-screen">
    <section className="login-brand"><GraduationCap size={54} className="mt-4"/><h1>EduVector</h1><p>Система дистанционного обучения</p><p className="brand-note">Безопасное восстановление доступа к вашей учётной записи.</p></section>
    <section className="login-content">
      <Form className="login-form" onSubmit={submit}>
        <ShieldCheck size={28} className="text-primary mb-3"/>
        <h2>{reset ? 'Новый пароль' : 'Восстановление пароля'}</h2>
        <p className="text-secondary mb-4">{reset ? 'Установите новый пароль для вашей учётной записи.' : 'Введите почту, которую используете для входа в EduVector.'}</p>
        {error && <Alert variant="danger">{error}</Alert>}
        {success && <Alert variant="success">{success}</Alert>}
        {reset && !token && !success && <Alert variant="warning">Ссылка неполная. <Link to="/forgot-password">Запросите новую ссылку.</Link></Alert>}
        {!(reset && success) && <>
          <Form.Group className="mb-3" controlId="recovery-email"><Form.Label>Электронная почта</Form.Label><Form.Control type="email" autoComplete="email" required maxLength={255} value={email} onChange={e => setEmail(e.target.value)}/></Form.Group>
          {reset && <>
            <Form.Group className="mb-3" controlId="recovery-password"><Form.Label>Новый пароль</Form.Label><Form.Control type="password" autoComplete="new-password" required minLength={8} maxLength={72} value={password} onChange={e => setPassword(e.target.value)}/></Form.Group>
            <Form.Group className="mb-3" controlId="recovery-confirmation"><Form.Label>Подтвердите пароль</Form.Label><Form.Control type="password" autoComplete="new-password" required minLength={8} maxLength={72} value={confirmation} onChange={e => setConfirmation(e.target.value)}/></Form.Group>
          </>}
          <Button className="w-100" type="submit" disabled={busy || (reset && (!token || password !== confirmation))}>{busy ? 'Выполняется…' : reset ? 'Установить пароль' : 'Отправить ссылку'}</Button>
        </>}
        <a href="/" className="d-block text-center mt-3">Вернуться ко входу</a>
      </Form>
    </section>
  </main>
}
