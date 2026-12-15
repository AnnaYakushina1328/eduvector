import { useEffect, useState } from 'react'
import { AuthContext } from './AuthContext'
import { api, login } from '../api/client'
export default function AuthProvider({ children }) {
  const [user, setUser] = useState(null)
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')
  useEffect(() => {
    let active = true
    api.get('api/user').then(({ data }) => { if (active) setUser(data) }).catch(e => {
      if (active && e.response?.status !== 401) setError('Не удалось подключиться к серверу.')
    }).finally(() => { if (active) setLoading(false) })
    return () => { active = false }
  }, [])
  async function signIn(email, password) { setUser(await login(email, password)); setError('') }
  async function signOut() { await api.post('api/logout'); setUser(null) }
  return <AuthContext.Provider value={{ user, loading, error, signIn, signOut, updateUser: setUser }}>{children}</AuthContext.Provider>
}
