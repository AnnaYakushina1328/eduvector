import StudyNext from '../components/StudyNext'
import { useEffect, useState } from 'react'
import { Link, useParams } from 'react-router-dom'
import { Alert, Button, Card, Form, Spinner } from 'react-bootstrap'
import { api } from '../api/client'

export default function QuizPage() {
  const { id } = useParams()
  return <QuizForm key={id} id={id}/>
}
function QuizForm({ id }) {
  const [quiz, setQuiz] = useState(null)
  const [answers, setAnswers] = useState({})
  const [result, setResult] = useState(null)
  const [error, setError] = useState('')
  const [busy, setBusy] = useState(false)
  useEffect(() => {
    let active = true
    api.get(`api/quizzes/${id}`).then(({ data }) => { if (active) setQuiz(data) }).catch(e => { if (active) setError(e.response?.data?.message || 'Тест недоступен.') })
    return () => { active = false }
  }, [id])
  async function submit(e) {
    e.preventDefault(); setBusy(true); setError('')
    try {
      const { data } = await api.post(`api/quizzes/${id}/submit`, { selection_token: quiz.selection_token, answers: quiz.questions.map(q => ({ question_id: q.id, option_id: answers[q.id] })) })
      setResult(data)
    } catch (e) { setError(e.response?.data?.message || 'Не удалось отправить ответы. Проверьте заполнение теста.') }
    finally { setBusy(false) }
  }
  return <section><Link to="/courses">Все дисциплины</Link>{error && <Alert variant="danger" className="mt-3">{error}</Alert>}{!quiz ? (!error && <Spinner animation="border"/>) : <><h1 className="h3 mt-3">{quiz.title}</h1>{result ? <Card><Card.Body><h2 className="h4">Результат: {result.score}%</h2><p>Правильных ответов: {result.correct_count} из {result.question_count}. Оценка: {result.grade}</p><Link className="btn btn-primary me-2" to="/grades">Успеваемость</Link><Link className="btn btn-outline-primary me-2" to="/recommendations">Рекомендации</Link><Button variant="outline-secondary" onClick={async () => { setBusy(true); try { setQuiz((await api.get(`api/quizzes/${id}`)).data); setResult(null); setAnswers({}); setError('') } catch { setError('Не удалось получить новый набор вопросов.') } finally { setBusy(false) } }} disabled={busy}>Пройти ещё раз</Button></Card.Body></Card> : <Form onSubmit={submit}>{quiz.questions.map((q, i) => <Card className="mb-3" key={q.id}><Card.Body><h2 className="h6">{i + 1}. {q.text}</h2>{q.options.map(o => <Form.Check key={o.id} type="radio" name={`q${q.id}`} id={`o${o.id}`} label={o.text} checked={answers[q.id] === o.id} onChange={() => setAnswers(a => ({ ...a, [q.id]: o.id }))}/>)}</Card.Body></Card>)}<Button type="submit" disabled={busy || !quiz.questions.length || Object.keys(answers).length !== quiz.questions.length}>Завершить тест</Button></Form>}<StudyNext base={`api/quizzes/${id}`} revision={result || quiz} busy={busy}/></>}</section>
}
