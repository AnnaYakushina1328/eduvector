import { useEffect, useState } from 'react'
import { Alert, Spinner } from 'react-bootstrap'
import { api } from '../api/client'
export default function BinaryPreview({base, attachment}) {
  const [url,setUrl]=useState(''), [error,setError]=useState(false)
  useEffect(()=>{
    let active=true, objectUrl=''
    const controller=new AbortController()
    api.get(`${base}/attachments/${attachment.id}/preview`,{responseType:'blob',signal:controller.signal}).then(r=>{
      if(!active)return
      objectUrl=URL.createObjectURL(r.data);setUrl(objectUrl)
    }).catch(()=>{if(active)setError(true)})
    return ()=>{active=false;controller.abort();if(objectUrl)URL.revokeObjectURL(objectUrl)}
  },[base,attachment.id])
  if(error)return <Alert variant="warning" className="mt-2">Предпросмотр недоступен. Скачайте файл.</Alert>
  if(!url)return <Spinner animation="border" size="sm"/>
  return <div className="mt-2">{attachment.extension==='pdf'?<><iframe title={attachment.name} sandbox="" src={url} className="w-100 border rounded" style={{height:650}}/><p className="small text-secondary">Если браузер не показывает PDF, скачайте файл.</p></>:<img src={url} alt={attachment.name} style={{maxWidth:'100%',maxHeight:650,objectFit:'contain'}}/>}</div>
}
