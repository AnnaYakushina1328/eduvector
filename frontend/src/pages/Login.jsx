import { useContext, useState } from 'react'
import { Link } from 'react-router-dom'
import { Alert, Button, Form } from 'react-bootstrap'
import { GraduationCap } from 'lucide-react'
import { AuthContext } from '../contexts/AuthContext'

export default function Login() {
  const { signIn, error: serverError } = useContext(AuthContext)
  const [email, setEmail] = useState('')
  const [password, setPassword] = useState('')
  const [error, setError] = useState('')
  const [busy, setBusy] = useState(false)

  async function submit(e) {
    e.preventDefault()
    setBusy(true)
    setError('')
    try {
      await signIn(email, password)
    } catch (e) {
      setError(e.response?.data?.errors?.email?.[0] || 'Не удалось войти. Проверьте подключение и данные.')
    } finally {
      setBusy(false)
    }
  }

  return (
    <main className="login-screen">
      <section className="login-brand">
        <GraduationCap size={54} className="mt-4"/>
        <h1>EduVector</h1>
        <p>Система дистанционного обучения</p>
        <p className="brand-note">Личный кабинет, дисциплины, успеваемость, адаптивные рекомендации и инструменты преподавателя в единой системе.</p>
      </section>
      <section className="login-content">
        <Form onSubmit={submit} className="login-form">
          <h2>Вход в систему</h2>
          <p className="text-secondary mb-4">Введите электронную почту и пароль.</p>
          {(error || serverError) && <Alert variant="danger">{error || serverError}</Alert>}
          <Form.Group className="mb-3" controlId="email">
            <Form.Label>Электронная почта</Form.Label>
            <Form.Control type="email" autoComplete="username" required value={email} onChange={(e) => setEmail(e.target.value)}/>
          </Form.Group>
          <Form.Group className="mb-4" controlId="password">
            <Form.Label>Пароль</Form.Label>
            <Form.Control type="password" autoComplete="current-password" required value={password} onChange={(e) => setPassword(e.target.value)}/>
          </Form.Group>
          <Button type="submit" disabled={busy} className="w-100">{busy ? 'Вход…' : 'Войти'}</Button>
          <Link to="/forgot-password" className="d-block text-center mt-3">Забыли пароль?</Link>
        </Form>
      </section>
    </main>
  )
}
