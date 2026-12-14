import { useEffect, useRef, useState } from 'react'
import { Alert, Button, Table } from 'react-bootstrap'
import { defaultSqlSetup } from './sqlSetup'
import SqlWorker from '../workers/sql.worker?worker'

const policy = "default-src 'none'; script-src 'unsafe-inline'; style-src 'unsafe-inline'; img-src data: blob:; font-src data:; connect-src 'none'; form-action 'none'; base-uri 'none'; object-src 'none'; frame-src 'none'"
export default function PracticePreview({ language, code, setup }) {
  const [result,setResult]=useState(null), [busy,setBusy]=useState(false), [html,setHtml]=useState(null)
  const worker=useRef(null), timer=useRef(null)
  const [schema,setSchema]=useState(null)
  useEffect(()=>{
    if(language!=='sql')return
    const w=new SqlWorker()
    const timeout=setTimeout(()=>{w.terminate();setSchema({error:'Не удалось загрузить структуру за 5 с.'})},5000)
    w.onmessage=e=>{clearTimeout(timeout);w.terminate();setSchema(e.data)}
    w.onerror=()=>{clearTimeout(timeout);w.terminate();setSchema({error:'Не удалось загрузить структуру.'})}
    w.postMessage({setup:setup??defaultSqlSetup,inspect:true,code:''})
    return()=>{clearTimeout(timeout);w.terminate()}
  },[language,setup])
  useEffect(()=>()=>{worker.current?.terminate();clearTimeout(timer.current)},[])
  function runSql(inspect = false) {
    worker.current?.terminate(); clearTimeout(timer.current)
    setBusy(true);setResult(null)
    const w=new SqlWorker();worker.current=w
    const finish=value=>{clearTimeout(timer.current);w.terminate();worker.current=null;setResult(value);if(value.tables)setSchema({tables:value.tables});setBusy(false)}
    w.onmessage=e=>finish(e.data)
    w.onerror=()=>finish({error:'Не удалось загрузить SQL-песочницу.'})
    timer.current=setTimeout(()=>finish({error:'Превышено время выполнения (5 с).'}),5000)
    w.postMessage({ code, setup: setup ?? defaultSqlSetup, inspect })
  }
  if(language==='html')return <section className="border rounded p-3 mt-3"><h3 className="h6">Предпросмотр HTML / CSS / JS</h3><Button type="button" size="sm" variant="outline-primary" disabled={!code.trim()} onClick={()=>setHtml({source:`<!doctype html><meta http-equiv="Content-Security-Policy" content="${policy}">${code}`})}>Обновить предпросмотр</Button>{html&&<iframe key={html.source} title="Предпросмотр страницы" sandbox="allow-scripts" referrerPolicy="no-referrer" srcDoc={html.source} className="w-100 border rounded mt-2 bg-white" style={{height:320}}/>}</section>
  if(language!=='sql')return null
  return <section className="border rounded p-3 mt-3"><h3 className="h6">Учебная база данных</h3><Button type="button" size="sm" variant="outline-primary" disabled={busy||!code.trim()} onClick={()=>runSql()}>{busy?'Выполняется…':'Выполнить SQL'}</Button> <Button type="button" size="sm" variant="outline-secondary" disabled={busy} onClick={()=>runSql(true)}>Обновить таблицы</Button>{schema?.tables?.map(t=><details key={t.name} open className="mt-3 border rounded p-2"><summary><strong>{t.name}</strong> · {t.columns.length} полей</summary><p className="small text-secondary">{t.columns.map((c,i)=>`${c} (${t.types[i]||'без типа'})`).join(' · ')}</p><Table responsive size="sm" striped><thead><tr>{t.columns.map((c,i)=><th key={i}>{c}</th>)}</tr></thead><tbody>{t.rows.map((row,i)=><tr key={i}>{row.map((v,j)=><td key={j}>{v===null?'NULL':String(v)}</td>)}</tr>)}</tbody></Table><small>Первые 20 строк исходной таблицы.</small></details>)}{schema?.error&&<Alert variant="warning" className="mt-2">{schema.error}</Alert>}{schema?.tables?.length===0&&<p>В исходной базе нет таблиц.</p>}{result?.error&&<Alert variant="danger" className="mt-2">{result.error}</Alert>}{result?.results?.map((r,i)=><div key={i} className="mt-3"><small>Запрос {i+1}</small>{r.columns.length?<Table responsive size="sm" striped><thead><tr>{r.columns.map((c,j)=><th key={j}>{c}</th>)}</tr></thead><tbody>{r.rows.map((row,j)=><tr key={j}>{row.map((v,k)=><td key={k}>{v===null?'NULL':String(v)}</td>)}</tr>)}</tbody></Table>:<p>Запрос выполнен.</p>}{r.truncated&&<small>Показано не более 100 строк.</small>}</div>)}</section>
}
