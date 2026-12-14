import { useState } from 'react'
import { Alert, Button, Card } from 'react-bootstrap'
import { api } from '../api/client'
const names = {database:'База данных',cache:'Кеш',embeddings:'Семантическая модель E5',piston:'Исполнитель Piston'}
const labels = {ready:'Доступен',cold:'Сервис доступен, модель ещё не загружена',disabled:'Отключён',unavailable:'Недоступен'}
export default function SystemStatus(){
  const [data,setData]=useState(null), [busy,setBusy]=useState(false), [error,setError]=useState('')
  async function check(){setBusy(true);setError('');try{setData((await api.get('api/admin/system-status')).data)}catch{setError('Не удалось получить состояние сервисов.')}finally{setBusy(false)}}
  return <Card><Card.Body><div className="d-flex justify-content-between align-items-center gap-2"><h2 className="h5 mb-0">Состояние сервисов</h2><Button variant="outline-secondary" disabled={busy} onClick={check}>{busy?'Проверка…':'Проверить'}</Button></div>
    {error&&<Alert className="mt-3" variant="danger">{error}</Alert>}
    {data&&<div className="mt-3">{Object.entries(data.checks).map(([key,status])=><div key={key} className="d-flex justify-content-between border-bottom py-2"><span>{names[key]||key}</span><span className={status==='ready'?'text-success':status==='unavailable'?'text-danger':'text-secondary'}>{labels[status]||status}</span></div>)}
      <p className="small text-secondary mt-2">Проверено: {new Date(data.checked_at).toLocaleString('ru-RU')}</p>
      {data.local_demo&&<Alert variant="warning">Piston работает в локальном демонстрационном режиме. Публичный доступ к исполнителю не предусмотрен.</Alert>}
      {data.debug&&<Alert variant="warning">Режим отладки включён. Не публикуйте приложение в таком состоянии.</Alert>}
    </div>}
  </Card.Body></Card>
}
