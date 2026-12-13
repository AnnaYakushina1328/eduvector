import axios from 'axios'
export const api = axios.create({ baseURL: '/', withCredentials: true, withXSRFToken: true, headers: { Accept: 'application/json' } })
export async function login(email, password) {
  await api.get('sanctum/csrf-cookie')
  return (await api.post('api/login', { email, password })).data
}
