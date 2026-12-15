import { useContext, useMemo, useState } from 'react'
import { NavLink, Outlet } from 'react-router-dom'
import { GraduationCap, LayoutDashboard, Users, LogOut, BookOpen, ClipboardList, BrainCircuit, GitBranch, Settings, Bell, CalendarDays, UserRound } from 'lucide-react'
import { Alert, Button } from 'react-bootstrap'
import { AuthContext } from '../contexts/AuthContext'

const roles = { student: 'Студент', teacher: 'Преподаватель', admin: 'Администратор' }

export default function Shell() {
  const { user, signOut } = useContext(AuthContext)
  const [error, setError] = useState(false)
  const initials = useMemo(() => user?.name?.split(/\s+/).slice(0, 2).map((part) => part[0]).join('').toUpperCase() || 'EV', [user])

  return (
    <div className="workspace">
      <aside className="sidebar">
        <div className="logo"><GraduationCap size={24}/> EduVector</div>
        <nav>
          <NavLink to="/" end><LayoutDashboard size={18}/> Обзор</NavLink>
          <NavLink to="/courses"><BookOpen size={18}/> Дисциплины</NavLink>
          <NavLink to="/grades"><ClipboardList size={18}/> {user.role === 'student' ? 'Успеваемость' : 'Журнал'}</NavLink>
          {user.role === 'student' && <><NavLink to="/recommendations"><BrainCircuit size={18}/> Рекомендации</NavLink><NavLink to="/route"><GitBranch size={18}/> Мой маршрут</NavLink><NavLink to="/knowledge"><GitBranch size={18}/> Граф знаний</NavLink></>}
          {user.role === 'teacher' && <><NavLink to="/teaching" end><Settings size={18}/> Управление обучением</NavLink><NavLink to="/teaching/graph"><GitBranch size={18}/> Интеллектуальный граф</NavLink><NavLink to="/teaching/analytics"><LayoutDashboard size={18}/> Аналитика</NavLink><NavLink to="/reviews"><ClipboardList size={18}/> Проверка работ</NavLink></>}
          {user.role !== 'admin' && <><NavLink to="/calendar"><CalendarDays size={18}/> Календарь</NavLink><NavLink to="/notices"><Bell size={18}/> Уведомления</NavLink></>}
          {user.role === 'admin'  && <NavLink to="/users"><Users size={18}/> Администрирование</NavLink>}
          <NavLink to="/profile"><UserRound size={18}/> Личный кабинет</NavLink>
        </nav>
        <div className="sidebar-footer"><small >Учебная платформа</small></div>
      </aside>
      <div className="workspace-main">
        <header className="topbar">
          <div>
            <strong>{user.name}</strong>
            <small>{roles[user.role]}{user.group ? ` · ${user.group.name}` : ''}</small>
          </div>
          <div className="topbar-meta">
            <NavLink to="/profile" className="avatar-pill" aria-label="Личный кабинет">{user.avatar_url ? <img src={user.avatar_url} alt=""/> : initials}</NavLink>
            <Button
              variant="outline-secondary"
              size="sm"
              onClick={async () => {
                try {
                  await signOut()
                } catch {
                  setError(true)
                }
              }}
            >
              <LogOut size={16}/> Выйти
            </Button>
          </div>
        </header>
        <main className="content">
          {error && <Alert variant="danger">Не удалось завершить сеанс.</Alert>}
          <Outlet/>
        </main>
      </div>
    </div>
  )
}
