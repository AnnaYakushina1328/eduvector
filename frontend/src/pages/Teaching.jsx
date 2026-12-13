import { useEffect, useState } from 'react'
import { Accordion, Alert, Button, Card, Form, Modal, Spinner, Stack } from 'react-bootstrap'
import { Link } from 'react-router-dom'
import { api } from '../api/client'

const specs = {
  courses: ['Дисциплина', { title: '', description: '' }],
  modules: ['Модуль', { title: '', position: 0 }],
  topics: ['Тема', { title: '', position: 0 }],
  materials: ['Материал', { title: '', type: 'theory', difficulty: 1, content: '' }],
  quizzes: ['Тест', { title: '' }],
  questions: ['Вопрос', { text: '', position: 0, options: ['', '', ''], correct: 0 }],
}
const labels = { title: 'Название', description: 'Описание', position: 'Порядок', type: 'Вид материала', difficulty: 'Сложность (1–5)', content: 'Содержание', text: 'Текст вопроса' }
const numeric = ['position', 'difficulty']

function ContentEditor({ editor, busy, error, onClose, onSave }) {
  const [values, setValues] = useState(() => {
    const { kind, item } = editor
    const next = Object.fromEntries(Object.entries(specs[kind][1]).map(([k, v]) => [k, item?.[k] ?? v]))
    if (kind === 'questions' && item) {
      next.options = item.options.map(o => o.text)
      next.correct = Math.max(0, item.options.findIndex(o => o.is_correct))
    }
    return next
  })
  function save(e) { e.preventDefault(); if (!busy) onSave(values) }
  return <Modal show onHide={() => !busy && onClose()} size="lg"><Form onSubmit={save}><Modal.Header closeButton><Modal.Title>{editor && specs[editor.kind][0]}</Modal.Title></Modal.Header><Modal.Body>{error && <Alert variant="danger">{error}</Alert>}{editor && Object.keys(specs[editor.kind][1]).filter(k => !['options','correct'].includes(k)).map(k => <Form.Group key={k} className="mb-3"><Form.Label>{labels[k]}</Form.Label>{k === 'type' ? <Form.Select value={values[k]} onChange={e => setValues(v => ({...v,[k]:e.target.value}))}><option value="theory">Теория</option><option value="practice">Практика</option></Form.Select> : <Form.Control as={['description','content','text'].includes(k) ? 'textarea' : 'input'} rows={k === 'content' ? 8 : 3} type={numeric.includes(k) ? 'number' : 'text'} required={k !== 'description'} value={values[k]} onChange={e => setValues(v => ({...v,[k]:numeric.includes(k) ? Number(e.target.value) : e.target.value}))}/>}</Form.Group>)}
    {editor?.kind === 'questions' && <><Form.Label>Варианты ответа (выберите правильный)</Form.Label>{values.options.map((o,i) => <Stack key={i} direction="horizontal" gap={2} className="mb-2"><Form.Check type="radio" name="correct" checked={values.correct === i} onChange={() => setValues(v => ({...v,correct:i}))}/><Form.Control required value={o} onChange={e => setValues(v => ({...v,options:v.options.map((x,j)=>j===i?e.target.value:x)}))}/><Button variant="outline-danger" disabled={values.options.length<=2} onClick={() => setValues(v => ({...v,options:v.options.filter((_,j)=>j!==i),correct:v.correct===i?0:v.correct>i?v.correct-1:v.correct}))}>×</Button></Stack>)}<Button variant="outline-secondary" disabled={values.options.length>=8} onClick={() => setValues(v => ({...v,options:[...v.options,'']}))}>Добавить вариант</Button></>}
    </Modal.Body><Modal.Footer><Button variant="secondary" disabled={busy} onClick={() => onClose()}>Отмена</Button><Button type="submit" disabled={busy}>Сохранить</Button></Modal.Footer></Form></Modal>
}

export default function Teaching() {
  const [data, setData] = useState(null)
  const [error, setError] = useState('')
  const [notice, setNotice] = useState('')
  const [busy, setBusy] = useState(false)
  const [editor, setEditor] = useState(null)
  const [filter, setFilter] = useState('')
  useEffect(() => {
    let active = true
    api.get('api/teaching').then(r => { if (active) setData(r.data) }).catch(() => { if (active) setError('Не удалось загрузить конструктор.') })
    return () => { active = false }
  }, [])
  async function mutate(method, url, body) {
    setBusy(true); setError(''); setNotice('')
    try {
      await api.request({ method, url, data: body })
      setEditor(null)
      setNotice('Изменения сохранены.')
      try { setData((await api.get('api/teaching')).data) }
      catch { setError('Изменения сохранены, но не удалось обновить список. Обновите страницу.') }
    }
    catch (e) { setError(e.response?.data?.message || 'Не удалось сохранить изменения.') }
    finally { setBusy(false) }
  }
  function edit(kind, item = null, parent = null) {
    setError(''); setNotice(''); setEditor({ kind, item, parent })
  }
  function save(values) {
    const { kind, item, parent } = editor
    const base = kind === 'questions' ? `api/teaching/quizzes/${parent}/questions` : `api/teaching/content/${kind}`
    const fk = { modules: 'course_id', topics: 'module_id', materials: 'topic_id', quizzes: 'topic_id' }[kind]
    mutate(item ? 'put' : 'post', `${base}${item ? `/${item.id}` : ''}`, { ...values, ...(!item && fk ? { [fk]: parent } : {}) })
  }
  function remove(kind, item, parent) {
    if (!window.confirm(`Удалить «${item.title || item.text}»? Вложенные данные также могут быть удалены.`)) return
    const base = kind === 'questions' ? `api/teaching/quizzes/${parent}/questions` : `api/teaching/content/${kind}`
    mutate('delete', `${base}/${item.id}`)
  }
  function actions(kind, item, parent, locked = false) {
    return <Stack direction="horizontal" gap={2} className="flex-wrap"><Button size="sm" variant="outline-primary" disabled={busy || locked} onClick={() => edit(kind, item, parent)}>Изменить</Button><Button size="sm" variant="outline-danger" disabled={busy || locked} onClick={() => remove(kind, item, parent)}>Удалить</Button></Stack>
  }
  function add(kind, parent) { return <Button size="sm" variant="outline-primary" disabled={busy} onClick={() => edit(kind, null, parent)}>+ {specs[kind][0]}</Button> }
  const topics = data?.courses.flatMap(c => c.modules.flatMap(m => m.topics.map(t => ({ ...t, course: c.title })))) || []
  return <section><h1 className="h3">Управление обучением</h1><p className="text-secondary">Конструктор дисциплин, материалов, тестов и связей между темами</p>
    {notice && <Alert variant="success" dismissible onClose={() => setNotice('')}>{notice}</Alert>}
    {error && !editor && <Alert variant="danger" dismissible onClose={() => setError('')}>{error}</Alert>}
    <Stack direction="horizontal" gap={2} className="mb-3">{add('courses')}<Form.Control placeholder="Поиск дисциплины" value={filter} onChange={e => setFilter(e.target.value)}/></Stack>
    {!data ? (!error && <Spinner animation="border"/>) : <Accordion alwaysOpen>{data.courses.filter(c => c.title.toLowerCase().includes(filter.toLowerCase())).map(c => <Accordion.Item key={c.id} eventKey={String(c.id)}><Accordion.Header>{c.title}</Accordion.Header><Accordion.Collapse eventKey={String(c.id)} mountOnEnter unmountOnExit><div className="accordion-body">
      <p>{c.description}</p>{actions('courses', c)}
      <Card className="my-3"><Card.Body><h2 className="h6">Запись студентов ({c.students.length})</h2><p className="small text-secondary">Новая дисциплина видна только записанным студентам. Отметьте нужных студентов; запись сохраняется сразу.</p>{data.students.map(s => <Form.Check key={s.id} disabled={busy} label={`${s.name} (${s.email})`} checked={c.students.some(x => x.id === s.id)} onChange={e => mutate('put', `api/teaching/courses/${c.id}/enrollment`, { student_id: s.id, enrolled: e.target.checked })}/>)}</Card.Body></Card>
      {add('modules', c.id)}{[...c.modules].sort((a,b) => a.position-b.position).map(m => <Card key={m.id} className="mt-3"><Card.Body><h2 className="h5">{m.title}</h2>{actions('modules', m)}<div className="my-2">{add('topics', m.id)}</div>
      <Accordion alwaysOpen>{[...m.topics].sort((a,b) => a.position-b.position).map(t => <Accordion.Item key={t.id} eventKey={String(t.id)}><Accordion.Header>{t.title}</Accordion.Header><Accordion.Collapse eventKey={String(t.id)} mountOnEnter unmountOnExit><div className="accordion-body">{actions('topics', t)}
        <details className="my-3"><summary>Предшествующие темы</summary>{topics.filter(p => p.id !== t.id).map(p => <Form.Check key={p.id} disabled={busy} label={`${p.course} / ${p.title}`} checked={t.prerequisites.some(x => x.id === p.id)} onChange={e => mutate('put', `api/teaching/topics/${t.id}/prerequisite`, { prerequisite_id: p.id, linked: e.target.checked })}/>)}</details>
        <h3 className="h6">Материалы</h3>{add('materials', t.id)}{t.materials.map(a => <Card key={a.id} className="my-2"><Card.Body><strong>{a.title}</strong><p className="small text-secondary">{a.type === 'theory' ? 'Теория' : 'Практика'} · {a.difficulty}</p><p style={{whiteSpace:'pre-wrap'}}>{a.content}</p>{actions('materials', a)}<Link className="btn btn-outline-primary btn-sm mt-2" to={`/materials/${a.id}`}>Файлы и задания</Link></Card.Body></Card>)}
        <h3 className="h6 mt-3">Тесты</h3>{add('quizzes', t.id)}{t.quizzes.map(q => <Card key={q.id} className="my-2"><Card.Body><strong>{q.title}</strong>{actions('quizzes', q, null, q.locked)}{q.locked ? <p className="small text-secondary mt-2">Есть попытки: вопросы защищены от изменений.</p> : <div className="my-2">{add('questions', q.id)}</div>}{q.questions.map(x => <details key={x.id} className="my-2"><summary>{x.text}</summary><ul>{x.options.map(o => <li key={o.id}>{o.text}{o.is_correct ? ' ✓' : ''}</li>)}</ul>{actions('questions', x, q.id, q.locked)}</details>)}</Card.Body></Card>)}
      </div></Accordion.Collapse></Accordion.Item>)}</Accordion></Card.Body></Card>)}
    </div></Accordion.Collapse></Accordion.Item>)}</Accordion>}
    {editor && <ContentEditor editor={editor} busy={busy} error={error} onClose={() => setEditor(null)} onSave={save}/>}

  </section>
}
