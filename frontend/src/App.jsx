import { lazy, Suspense, useContext } from 'react'
import { Navigate, Route, Routes, useLocation } from 'react-router-dom'
import { AuthContext } from './contexts/AuthContext'
import Login from './pages/Login'
import Profile from './pages/Profile'
import PasswordRecovery from './pages/PasswordRecovery'
import Dashboard from './pages/Dashboard'
import TeacherOverview from './pages/TeacherOverview'
import Users from './pages/Users'
import Courses from './pages/Courses'
import CourseDetail from './pages/CourseDetail'
import QuizPage from './pages/QuizPage'
import Grades from './pages/Grades'
import Teaching from './pages/Teaching'
import Shell from './layouts/Shell'
import ReviewQueue from './pages/ReviewQueue'
const LearningWorkflow = lazy(() => import('./pages/LearningWorkflow'))
const LearningRoute = lazy(() => import('./pages/LearningRoute'))
const TeacherAnalytics = lazy(() => import('./pages/TeacherAnalytics'))
const MaterialWorkspace = lazy(() => import('./pages/MaterialWorkspace'))
const TeacherGraph = lazy(() => import('./pages/TeacherGraph'))
const Adaptive = lazy(() => import('./pages/Adaptive'))
export default function App() {
  const { user, loading } = useContext(AuthContext)
  const { pathname } = useLocation()
  if (pathname === '/forgot-password') return <PasswordRecovery key="forgot"/>
  if (pathname === '/reset-password') return <PasswordRecovery key="reset" reset/>
  if (loading) return <div className="p-5">Загрузка…</div>
  if (!user) return <Login/>
  return <Routes><Route element={<Shell/>}><Route index element={user.role === 'teacher' ? <TeacherOverview/> : <Dashboard/>}/><Route path="profile" element={<Profile key={user.id}/>}/><Route path="courses" element={<Courses/>}/><Route path="courses/:id" element={<CourseDetail/>}/><Route path="materials/:id" element={<Suspense fallback={<div className="p-4">Загрузка редактора…</div>}><MaterialWorkspace/></Suspense>}/><Route path="grades" element={<Grades/>}/>{user.role!=='admin'&&<><Route path="notices" element={<Suspense fallback={<p>Загрузка…</p>}><LearningWorkflow key="notices" mode="notices"/></Suspense>}/><Route path="calendar" element={<Suspense fallback={<p>Загрузка…</p>}><LearningWorkflow key="calendar" mode="calendar"/></Suspense>}/></>}{user.role === 'student' && <><Route path="quizzes/:id" element={<QuizPage/>}/><Route path="route" element={<Suspense fallback={<div className="p-4">Загрузка…</div>}><LearningRoute/></Suspense>}/><Route path="recommendations" element={<Suspense fallback={<div className="p-4">Загрузка…</div>}><Adaptive mode="recommendations"/></Suspense>}/><Route path="knowledge" element={<Suspense fallback={<div className="p-4">Загрузка…</div>}><Adaptive mode="knowledge"/></Suspense>}/></>}{user.role === 'teacher' && <><Route path="teaching" element={<Teaching/>}/><Route path="teaching/analytics" element={<Suspense fallback={<div className="p-4">Загрузка…</div>}><TeacherAnalytics/></Suspense>}/><Route path="teaching/graph" element={<Suspense fallback={<div className="p-4">Загрузка…</div>}><TeacherGraph/></Suspense>}/><Route path="reviews" element={<ReviewQueue/>}/></>} {user.role === 'admin' && <Route path="users" element={<Users/>}/>}<Route path="*" element={<Navigate to="/" replace/>}/></Route></Routes>
}
