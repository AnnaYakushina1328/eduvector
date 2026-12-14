import { useContext, useEffect, useMemo, useState } from 'react'
import { Alert, Button, Table } from 'react-bootstrap'
import { ArrowRight } from 'lucide-react'
import { Link } from 'react-router-dom'
import { AuthContext } from '../contexts/AuthContext'
import { api } from '../api/client'

function InlineLoader() {
  return <div className="inline-spinner"><div className="spinner-border" role="status"/></div>
}

function MetricCard({ label, value, note }) {
  return <article className="metric-card"><span>{label}</span><strong>{value}</strong>{note && <small className="metric-caption">{note}</small>}</article>
}

function AttemptsChart({ attempts }) {
  if (!attempts.length) return <p className="text-secondary">Нет попыток</p>
  return <div className="ev-bars">{attempts.map((a, i) => <div key={a.id} className="ev-bar-item" title={`${a.quiz?.title || 'Тест'}: ${a.score}%`}><strong>{a.score}%</strong><div className="ev-bar-track"><div style={{height: `${Math.max(0, Math.min(100, a.score))}%`}}/></div><small>{i + 1}</small></div>)}</div>
}

function topicState(topic) {
  return topic.mastery === null ? 'unknown' : topic.mastery >= 80 ? 'good' : topic.mastery >= 60 ? 'medium' : 'weak'
}

export default function Dashboard() {
  const { user } = useContext(AuthContext)
  const [state, setState] = useState({ loading: true, error: '', dashboard: null, attempts: [], adaptive: null, practice: [] })
  const [refresh, setRefresh] = useState(0)

  useEffect(() => {
    let active = true, seq = 0

    async function load() {
      const n = ++seq
      try {
        const requests = [api.get('api/dashboard')]
        if (user.role === 'student' || user.role === 'teacher') requests.push(api.get('api/attempts'))
        if (user.role === 'student') requests.push(api.get('api/adaptive'))
        if (user.role === 'teacher') requests.push(api.get('api/practice-results'))
        const responses = await Promise.all(requests)
        if (!active || n !== seq) return
        const [dashboardRes, attemptsRes, adaptiveRes] = responses
        setState({
          loading: false,
          error: '',
          dashboard: dashboardRes.data,
          attempts: attemptsRes?.data || [],
          adaptive: user.role === 'student' ? adaptiveRes?.data || null : null,
          practice: user.role === 'teacher' ? adaptiveRes?.data || [] : [],
        })
      } catch {
        if (active && n === seq) setState((prev) => ({ ...prev, loading: false, error: 'Не удалось загрузить данные дашборда.' }))
      }
    }

    load()
    const onFocus = () => { if (document.visibilityState === 'visible') load() }
    const timer = user.role === 'teacher' ? setInterval(onFocus, 15000) : null
    if (user.role === 'teacher') { window.addEventListener('focus', onFocus); document.addEventListener('visibilitychange', onFocus) }
    return () => { active = false; clearInterval(timer); window.removeEventListener('focus', onFocus); document.removeEventListener('visibilitychange', onFocus) }
  }, [user.role, refresh])

  const prepared = useMemo(() => {
    if (!state.dashboard) return null
    const courses = state.dashboard.courses || []
    const attempts = [...(state.attempts || [])].sort((a, b) => new Date(a.submitted_at) - new Date(b.submitted_at))
    const lastAttempts = attempts.slice(-5)
    const avgGrade = attempts.length ? (attempts.reduce((sum, item) => sum + item.grade, 0) / attempts.length).toFixed(1).replace('.', ',') : '—'
    const avgScore = attempts.length ? Math.round(attempts.reduce((sum, item) => sum + item.score, 0) / attempts.length) : null
    const adaptiveTopics = state.adaptive?.topics || []
    const progressValues = adaptiveTopics.map((item) => item.progress).filter((value) => value !== null)
    const overallProgress = progressValues.length ? Math.round(progressValues.reduce((sum, value) => sum + value, 0) / progressValues.length) : 0
    const mastered = adaptiveTopics.filter((item) => item.mastery !== null && item.mastery >= 80).length
    const recommendations = (state.adaptive?.recommendations || []).slice(0, 3)

    return { courses, attempts, lastAttempts, avgGrade, avgScore, overallProgress, mastered, recommendations }
  }, [state])

  if (state.loading) return <InlineLoader/>
  if (state.error) return <Alert variant="danger">{state.error}</Alert>

  if (user.role === 'student') {
    const { courses, lastAttempts, avgGrade, overallProgress, recommendations, mastered } = prepared
    const topics = state.adaptive?.topics || []
    const checked = topics.filter(t => t.mastery !== null).length
    return <section className="ev-overview">
      <header className="ev-heading"><h1>Обзор обучения</h1><Link to="/courses">Все дисциплины <ArrowRight size={16}/></Link></header>
      <div className="ev-summary">
        <div className="ev-progress"><svg viewBox="0 0 90 90" role="img" aria-label={`Средний прогресс по темам ${overallProgress}%`}><circle cx="45" cy="45" r="37" fill="none" stroke="#e9e3d8" strokeWidth="7"/><circle cx="45" cy="45" r="37" fill="none" stroke="#ad894a" strokeWidth="7" strokeDasharray={`${overallProgress * 2 * Math.PI * 37 / 100} ${2 * Math.PI * 37}`} transform="rotate(-90 45 45)"/><text x="45" y="50" textAnchor="middle" fontSize="20" fontWeight="600" fill="#292929">{overallProgress}%</text></svg><span>Прогресс<br/><small>по темам</small></span></div>
        <div><strong>{courses.length}</strong><span>Дисциплины</span></div><div><strong>{avgGrade}</strong><span>Средний балл</span></div><div><strong>{mastered}/{topics.length}</strong><span>Освоено тем</span></div>
      </div>
      <div className="ev-main-grid">
        <article className="ev-sheet"><header><h2>Карта освоения</h2><Link to="/knowledge">Граф знаний <ArrowRight size={14}/></Link></header>
          <div className="ev-legend"><span><i className="good"/>Освоено</span><span><i className="medium"/>Закрепить</span><span><i className="weak"/>Повторить</span><span><i className="unknown"/>Не проверено</span></div>
          <div className="ev-course-map">{courses.map(c => {const list = topics.filter(t => String(t.course_id) === String(c.id)); return <Link key={c.id} to={`/courses/${c.id}`} className="ev-map-row"><span>{c.title}</span><div className="ev-topic-cells">{list.map(t => <span key={t.id} className={topicState(t)} title={`${t.title}: ${t.mastery === null ? 'Не проверено' : `${t.mastery}%`}`} aria-label={`${t.title}: ${t.mastery === null ? 'Не проверено' : `${t.mastery}%`}`}/>)}</div><small>{list.filter(t => t.mastery !== null && t.mastery >= 80).length}/{list.length}</small></Link>})}</div>
          <footer className="ev-muted">Проверено тем: {checked} из {topics.length}</footer>
        </article>
        <div className="ev-side"><article className="ev-sheet"><header><h2>Продолжить обучение</h2></header>{recommendations.length ? recommendations.map(r => <Link className="ev-next" key={`${r.kind}-${r.id}`} to={r.kind === 'quiz' ? `/quizzes/${r.id}` : `/courses/${r.course_id}`} title={r.reason}><span><small>{r.kind === 'quiz' ? 'Тест' : r.type === 'practice' ? 'Практика' : 'Теория'}</small><strong>{r.title}</strong></span><ArrowRight size={16}/></Link>) : <p className="text-secondary">Нет рекомендаций</p>}<Link className="ev-all" to="/recommendations">Все рекомендации <ArrowRight size={14}/></Link></article>
        <article className="ev-sheet"><header><h2>Последние тесты</h2><Link to="/grades">Журнал <ArrowRight size={14}/></Link></header><AttemptsChart attempts={lastAttempts}/><footer className="ev-muted">Всего попыток: {state.attempts.length}</footer></article></div>
      </div>
    </section>
  }

  if (user.role === 'teacher') {
    const grade = score => score >= 90 ? 5 : score >= 75 ? 4 : score >= 60 ? 3 : 2
    const recent = [...state.attempts.map(a => ({key:`q${a.id}`, student:a.user.name, course:a.quiz.topic.module.course.title, title:a.quiz.title, type:'Тест', score:a.score, grade:a.grade, date:a.submitted_at})), ...state.practice.map(a => ({key:`p${a.id}`, student:a.student, course:a.course, title:a.material, type:'Практика', score:a.score, grade:a.status==='graded' && a.score!==null ? grade(Number(a.score)) : null, date:a.updated_at || a.created_at, status:a.status}))].sort((a,b)=>new Date(b.date)-new Date(a.date)).slice(0,8)
    return (
      <section className="section-stack">
        <div className="hero-panel">
          
          <h1 className="hero-title">Обзор обучения</h1><Button variant="outline-secondary" size="sm" onClick={()=>setRefresh(x=>x+1)}>Обновить</Button>
          
        </div>
        <div className="metrics-grid">
          {Object.entries(state.dashboard.stats).map(([label, value]) => <MetricCard key={label} label={label} value={value}/>) }
        </div>
        <article className="section-card">
          <h2 className="section-title">Последние результаты студентов</h2>
          {!recent.length ? <div className="empty-state">Работ пока нет.</div> : (
            <Table responsive hover>
              <thead><tr><th>Студент</th><th>Дисциплина</th><th>Работа</th><th>Результат</th><th>Оценка</th><th>Дата</th></tr></thead>
              <tbody>{recent.map(a => <tr key={a.key}><td>{a.student}</td><td>{a.course}</td><td>{a.title}<small className="d-block text-secondary">{a.type}</small></td><td>{a.grade!=null?`${a.score}%`:a.status==='processing'?'Выполняется':'На проверке'}</td><td>{a.grade??'—'}</td><td>{new Date(a.date).toLocaleString('ru-RU')}</td></tr>)}</tbody>
            </Table>
          )}
        </article>
      </section>
    )
  }

  return (
    <section className="section-stack">
      <div className="hero-panel">
        
        <h1 className="hero-title">Обзор платформы</h1>
        
      </div>
      <div className="metrics-grid">
        {Object.entries(state.dashboard.stats).map(([label, value]) => <MetricCard key={label} label={label} value={value}/>) }
      </div>
      <article className="section-card">
        <h2 className="section-title">Каталог дисциплин</h2>
        {!state.dashboard.courses.length ? <div className="empty-state">Дисциплины отсутствуют.</div> : (
          <Table responsive hover>
            <thead><tr><th>Название</th><th>Преподаватель</th><th>Модули</th></tr></thead>
            <tbody>{state.dashboard.courses.map((course) => <tr key={course.id}><td>{course.title}<small className="d-block text-secondary mt-1">{course.description}</small></td><td>{course.teacher?.name || '—'}</td><td>{course.modules_count}</td></tr>)}</tbody>
          </Table>
        )}
      </article>
    </section>
  )
}
