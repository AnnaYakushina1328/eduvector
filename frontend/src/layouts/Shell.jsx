import { useContext, useState } from 'react'
import { NavLink, Outlet } from 'react-router-dom'
import { GraduationCap, LayoutDashboard, Users, LogOut, BookOpen, ClipboardList, BrainCircuit, GitBranch, Settings } from 'lucide-react'
import { Alert, Button } from 'react-bootstrap'
import { AuthContext } from '../contexts/AuthContext'
const roles = { student: 'Студент', teacher: 'Преподаватель', admin: 'Администратор' }
export default function Shell() {
  const { user, signOut } = useContext(AuthContext)
  const [error, setError] = useState(false)
  return <div className="workspace"><aside className="sidebar"><div className="logo"><GraduationCap/> EduVector</div><nav><NavLink to="/" end><LayoutDashboard size={18}/> Обзор</NavLink><NavLink to="/courses"><BookOpen size={18}/> Дисциплины</NavLink><NavLink to="/grades"><ClipboardList size={18}/> {user.role === 'student' ? 'Успеваемость' : 'Журнал'}</NavLink>{user.role === 'student' && <><NavLink to="/recommendations"><BrainCircuit size={18}/> Рекомендации</NavLink><NavLink to="/knowledge"><GitBranch size={18}/> Граф знаний</NavLink></>}{user.role === 'teacher' && <NavLink to="/teaching"><Settings size={18}/> Управление обучением</NavLink>}{user.role === 'admin' && <NavLink to="/users"><Users size={18}/> Пользователи</NavLink>}</nav><div className="sidebar-footer"><small>Учебная платформа</small></div></aside><div className="workspace-main"><header className="topbar"><div><strong>{user.name}</strong><small>{roles[user.role]}{user.group ? ` · ${user.group.name}` : ''}</small></div><Button variant="outline-secondary" size="sm" onClick={async () => { try { await signOut() } catch { setError(true) } }}><LogOut size={16}/> Выйти</Button></header><main className="content">{error && <Alert variant="danger">Не удалось завершить сеанс.</Alert>}<Outlet/></main></div></div>
}
