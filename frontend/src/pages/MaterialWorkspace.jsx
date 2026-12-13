import { useContext, useEffect, useState } from 'react'
import { Link, useParams } from 'react-router-dom'
import { Alert, Button, Form, Card, Spinner } from 'react-bootstrap'
import { AuthContext } from '../contexts/AuthContext'
import { api } from '../api/client'

function TestResults({ value }) {
  let rows = value
  if (typeof value === 'string') {
    try { rows = JSON.parse(value) } catch { rows = [] }
  }
  if (!Array.isArray(rows) || !rows.length) return null
  return <div className="mt-3">{rows.map(r=><div key={r.number} className="border rounded p-2 mb-2"><strong className={r.passed?'text-success':'text-danger'}>Тест {r.number} · {r.hidden?'скрытый':'открытый'} · {r.status}</strong>{!r.hidden&&<pre className="small mb-0 mt-2" style={{whiteSpace:'pre-wrap'}}>{`Ожидалось: ${r.expected ?? ''}\nВывод: ${r.stdout ?? ''}${r.stderr?'\nОшибка: '+r.stderr:''}`}</pre>}</div>)}</div>
}
function RunnerPanel({base, code, teacher=false}) {
  const [stdin,setStdin]=useState(''), [reference,setReference]=useState(''), [result,setResult]=useState(null), [busy,setBusy]=useState(false), [error,setError]=useState('')
  async function execute(mode) {
    setBusy(true);setError('');setResult(null)
    try { const r=await api.post(`${base}/${mode}`,{code:teacher?reference:code,...(mode==='run'?{stdin}:{})});setResult(r.data) }
    catch(e){setError(e.response?.data?.message || 'Исполнитель недоступен.')}finally{setBusy(false)}
  }
  return <div className="border rounded p-3 mt-3"><h3 className="h6">{teacher?'Проверка эталонного решения':'Консоль запуска'}</h3>{teacher&&<><p className="small text-secondary">Сначала сохраните настройки и тесты. Эталон не сохраняется и не влияет на оценки.</p><Form.Control as="textarea" rows={6} value={reference} onChange={e=>setReference(e.target.value)} className="font-monospace" aria-label="Эталонное решение"/></>}<Form.Label className="mt-2">Входные данные (stdin)</Form.Label><Form.Control as="textarea" rows={2} value={stdin} onChange={e=>setStdin(e.target.value)} aria-label="Входные данные"/><div className="d-flex gap-2 mt-2"><Button size="sm" variant="outline-primary" disabled={busy||!(teacher?reference:code).trim()} onClick={()=>execute('run')}>Запустить</Button>{teacher&&<Button size="sm" disabled={busy||!reference.trim()} onClick={()=>execute('reference')}>Проверить все тесты</Button>}</div>{busy&&<p className="small mt-2">Выполняется…</p>}{error&&<Alert className="mt-2" variant="danger">{error}</Alert>}{result&&<div className="mt-2">{typeof result.score==='number'?<><strong>{result.score}/100 · {result.feedback}</strong><TestResults value={result.results}/></>:<><strong>{result.ok?'Выполнено':'Ошибка выполнения'}</strong><pre className="bg-dark text-light p-2 mt-2" style={{whiteSpace:'pre-wrap'}}>{result.stdout || 'Нет вывода'}{result.stderr?'\n'+result.stderr:''}</pre>{result.truncated&&<p>Вывод сокращён.</p>}<small>{result.time_ms ?? '—'} мс</small></>}</div>}</div>
}
function Notebook({ text }) {
  let cells
  try { cells = JSON.parse(text).cells } catch { cells = null }
  if (!Array.isArray(cells)) return <Alert variant="warning">Не удалось прочитать блокнот.</Alert>
    const lines = x => Array.isArray(x) ? x.join('') : typeof x === 'string' ? x : ''
    return <div>{cells.slice(0,200).map((cell,i)=><section key={i} className="border rounded p-3 mb-2"><small className="text-secondary">{cell.cell_type === 'code' ? `In [${cell.execution_count ?? ' '}]` : cell.cell_type}</small><pre className="mb-1" style={{whiteSpace:'pre-wrap'}}>{lines(cell.source)}</pre>{(cell.outputs || []).map((o,j)=><pre key={j} className="bg-light p-2" style={{whiteSpace:'pre-wrap'}}>{lines(o.text || o.data?.['text/plain'] || o.traceback)}</pre>)}</section>)}</div>
}
function TaskEditor({ task, onSave, busy }) {
  const [language,setLanguage]=useState(task?.language || 'javascript')
  const [starter,setStarter]=useState(task?.starter || '')
  const [cases,setCases]=useState(task?.cases || [])
  return <Form onSubmit={e=>{e.preventDefault();onSave({language,starter,cases})}}><Form.Label>Язык</Form.Label><Form.Select value={language} onChange={e=>setLanguage(e.target.value)}>{['javascript','python','php','sql','html','text'].map(l=><option key={l}>{l}</option>)}</Form.Select><Form.Label className="mt-3">Стартовый код</Form.Label><Form.Control as="textarea" rows={5} value={starter} onChange={e=>setStarter(e.target.value)} className="font-monospace"/><h3 className="h6 mt-3">Тестовые случаи</h3><p className="small text-secondary">Программа читает вход из stdin и печатает ответ в stdout. Один тест — один запуск. Скрытые входы и ответы студенту не показываются. SQL, HTML и текст проверяет преподаватель.</p>{cases.map((c,i)=><div key={i} className="border rounded p-2 mb-2"><Form.Control aria-label="Вход" as="textarea" placeholder="Входные данные" value={c.input ?? ''} onChange={e=>setCases(a=>a.map((x,j)=>j===i?{...x,input:e.target.value}:x))}/><Form.Control aria-label="Ожидаемый вывод" as="textarea" placeholder="Ожидаемый вывод" value={c.expected ?? ''} onChange={e=>setCases(a=>a.map((x,j)=>j===i?{...x,expected:e.target.value}:x))}/><Form.Check label="Скрытый тест" checked={c.hidden} onChange={e=>setCases(a=>a.map((x,j)=>j===i?{...x,hidden:e.target.checked}:x))}/><Button size="sm" variant="outline-danger" onClick={()=>setCases(a=>a.filter((_,j)=>j!==i))}>Удалить</Button></div>)}<Button variant="outline-secondary" disabled={cases.length>=10} onClick={()=>setCases(a=>[...a,{input:'',expected:'',hidden:false}])}>Добавить тест</Button> <Button type="submit" disabled={busy}>Сохранить настройки</Button></Form>
}
function Review({ item, save, busy }) {
  const [score,setScore]=useState(item.score ?? 0)
  const [feedback,setFeedback]=useState(item.feedback || '')
  return <Form onSubmit={e=>{e.preventDefault();save(item.id,{score,feedback})}}><Form.Label>Баллы (0–100)</Form.Label><Form.Control type="number" min={0} max={100} required value={score} onChange={e=>setScore(Number(e.target.value))}/><Form.Label>Комментарий</Form.Label><Form.Control as="textarea" value={feedback} onChange={e=>setFeedback(e.target.value)}/><Button className="mt-2" size="sm" type="submit" disabled={busy}>Оценить</Button></Form>
}
export default function MaterialWorkspace(){const {id}=useParams();return <Workspace key={id} id={id}/>}
function Workspace({id}) {
  const {user}=useContext(AuthContext)
  const teacher=user.role==='teacher', student=user.role==='student'
  const [data,setData]=useState(null), [error,setError]=useState(''), [busy,setBusy]=useState(false), [notice,setNotice]=useState(''), [code,setCode]=useState(''), [file,setFile]=useState(null), [preview,setPreview]=useState(null)
  const base=`api/materials/${id}`
  useEffect(()=>{let active=true;api.get(`${base}/workspace`).then(r=>{if(active){setData(r.data);setCode(r.data.task?.starter || '')}}).catch(()=>{if(active)setError('Материал недоступен.')});return()=>{active=false}},[base])
  async function mutate(fn,message){setBusy(true);setError('');setNotice('');try{await fn();setData((await api.get(`${base}/workspace`)).data);setNotice(message)}catch(e){setError(e.response?.data?.message || 'Не удалось выполнить операцию.')}finally{setBusy(false)}}
  async function openPreview(a){setError('');try{const r=await api.get(`${base}/attachments/${a.id}/preview`);setPreview({...a,text:r.data.text})}catch(e){setError(e.response?.data?.message || 'Предпросмотр недоступен.')}}
  if(!data)return error?<Alert variant="danger">{error}</Alert>:<Spinner animation="border"/>
  const {material,task,attachments,submissions}=data, practice=material.type==='practice'
  return <section className="section-stack"><Link to={teacher?'/teaching':'/courses'}>← {teacher?'Управление обучением':'Дисциплины'}</Link><h1>{material.title}</h1>{error&&<Alert variant="danger">{error}</Alert>}{notice&&<Alert variant="success">{notice}</Alert>}<Card><Card.Body><div style={{whiteSpace:'pre-wrap'}}>{material.content}</div></Card.Body></Card>
  <Card><Card.Body><h2 className="h5">Файлы</h2>{attachments.map(a=><div key={a.id} className="d-flex gap-2 align-items-center flex-wrap border-bottom py-2"><span className="me-auto">{a.name}</span>{['ipynb','js','py','php','sql','html','css','txt','md','json','csv'].includes(a.extension)&&<Button size="sm" variant="outline-secondary" onClick={()=>openPreview(a)}>Просмотр</Button>}<a className="btn btn-outline-primary btn-sm" href={`/${base}/attachments/${a.id}`}>Скачать</a>{teacher&&<Button size="sm" variant="outline-danger" disabled={busy} onClick={()=>mutate(()=>api.delete(`${base}/attachments/${a.id}`),'Файл удалён')}>Удалить</Button>}</div>)}{!attachments.length&&<p className="text-secondary">Нет вложений.</p>}{teacher&&<Form className="mt-3" onSubmit={e=>{e.preventDefault();const form=new FormData();form.append('file',file);mutate(()=>api.post(`${base}/attachments`,form),'Файл добавлен')}}><Form.Control type="file" onChange={e=>setFile(e.target.files[0])}/><Button className="mt-2" type="submit" disabled={!file||busy}>Загрузить</Button></Form>}{preview&&<div className="mt-3"><Button size="sm" variant="outline-secondary" onClick={()=>setPreview(null)}>Закрыть просмотр</Button>{preview.extension==='ipynb'?<Notebook text={preview.text}/>:<pre className="bg-light p-3 mt-2" style={{whiteSpace:'pre-wrap'}}>{preview.text}</pre>}</div>}</Card.Body></Card>
  {!practice&&student&&<div><Button disabled={busy} onClick={()=>mutate(()=>api.post(`${base}/complete`),'Теория отмечена прочитанной')}>Завершить чтение</Button></div>}
  {practice&&teacher&&<Card><Card.Body><h2 className="h5">Настройки практики</h2>{submissions.length?<p>Настройки защищены: имеются решения.</p>:<TaskEditor task={task} busy={busy} onSave={v=>mutate(()=>api.put(`${base}/task`,v),'Настройки сохранены')}/>}{data.piston_enabled && ['javascript','python','php'].includes(task?.language)&&<RunnerPanel base={base} teacher/>}</Card.Body></Card>}
  {practice&&student&&<Card><Card.Body><h2 className="h5">Решение · {task?.language || 'текст'}</h2><p className="small text-secondary">{data.judge_enabled && ['javascript','python','php'].includes(task?.language) && task?.case_count?'Автоматическая проверка при доступном исполнителе.':'Решение проверяет преподаватель.'}</p>{task?.cases?.map((c,i)=><pre key={i} className="bg-light p-2">{`Вход: ${c.input || '—'}\nВывод: ${c.expected || '—'}`}</pre>)}<Form onSubmit={e=>{e.preventDefault();mutate(()=>api.post(`${base}/submissions`,{code}),'Решение отправлено.')}}><Form.Control as="textarea" aria-label="Решение" required rows={12} value={code} onChange={e=>setCode(e.target.value)} className="font-monospace" spellCheck={false}/>{data.piston_enabled && ['javascript','python','php'].includes(task?.language)&&<RunnerPanel base={base} code={code}/>}<Button type="submit" className="mt-3" disabled={busy||!code.trim()}>{busy?'Проверка…':'Отправить решение'}</Button></Form></Card.Body></Card>}
  {practice&&<Card><Card.Body><h2 className="h5">История решений</h2>{submissions.map(s=><details key={s.id} className="border-bottom py-2"><summary>{teacher?`${s.name} · `:''}{s.score===null?'На проверке':`${s.score}/100`} · {s.created_at}</summary><pre style={{whiteSpace:'pre-wrap'}}>{s.code}</pre><p>{s.feedback}</p><TestResults value={s.test_results}/>{teacher&&<Review item={s} busy={busy} save={(sid,v)=>mutate(()=>api.put(`${base}/submissions/${sid}`,v),'Оценка сохранена')}/>}</details>)}{!submissions.length&&<p className="text-secondary">Решений пока нет.</p>}</Card.Body></Card>}</section>
}
