import {useRef,useState} from 'react'
import {Button,Form} from 'react-bootstrap'
function inline(text) {
 return text.split(/(\*\*[^*]+\*\*|`[^`]+`|\*[^*]+\*)/g).map((part,i)=>part.startsWith('**')&&part.endsWith('**')?<strong key={i}>{part.slice(2,-2)}</strong>:part.startsWith('`')&&part.endsWith('`')?<code key={i}>{part.slice(1,-1)}</code>:part.startsWith('*')&&part.endsWith('*')&&part.length>1?<em key={i}>{part.slice(1,-1)}</em>:part)
}
export function LectureText({value=''}){
 const lines=String(value??'').split('\n'), blocks=[];let code=null,list=null
 function flushList(){if(list){blocks.push(<ul key={`l${blocks.length}`}>{list.map((line,i)=><li key={i}>{inline(line)}</li>)}</ul>);list=null}}
 for(const line of lines){if(line.trim().startsWith('```')){flushList();if(code===null)code=[];else{blocks.push(<pre className="bg-light p-2 rounded" key={`c${blocks.length}`}><code>{code.join('\n')}</code></pre>);code=null}continue}if(code!==null){code.push(line);continue}if(/^[-*] /.test(line)){(list??=[]).push(line.slice(2));continue}flushList();const heading=line.match(/^(#{1,3}) (.+)$/);if(heading){const Tag=`h${heading[1].length+1}`;blocks.push(<Tag className="mt-3" key={blocks.length}>{inline(heading[2])}</Tag>)}else if(line.trim())blocks.push(<div style={{whiteSpace:'pre-wrap',overflowWrap:'anywhere'}} key={blocks.length}>{inline(line)}</div>);else blocks.push(<div key={blocks.length} className="mb-2"/>)}
 flushList();if(code!==null)blocks.push(<pre key="unclosed">{code.join('\n')}</pre>);return <div>{blocks}</div>
}
export default function LectureEditor({value,onChange}){
 const ref=useRef(null),[preview,setPreview]=useState(false)
 function insert(before,after=''){const el=ref.current,start=el?.selectionStart??value.length,end=el?.selectionEnd??start;onChange(value.slice(0,start)+before+value.slice(start,end)+after+value.slice(end));requestAnimationFrame(()=>{el?.focus();el?.setSelectionRange(start+before.length,end+before.length)})}
 return <><div className="d-flex flex-wrap gap-1 mb-2">{[['Заголовок','## ',''],['Жирный','**','**'],['Курсив','*','*'],['Список','- ',''],['Код','\n```\n','\n```\n']].map(([label,b,a])=><Button type="button" key={label} size="sm" variant="outline-secondary" onClick={()=>insert(b,a)}>{label}</Button>)}<Button type="button" size="sm" variant="outline-primary" onClick={()=>setPreview(v=>!v)}>{preview?'Скрыть просмотр':'Предпросмотр'}</Button></div><Form.Control ref={ref} as="textarea" rows={10} required value={value} onChange={e=>onChange(e.target.value)}/>{preview&&<div className="border rounded p-3 mt-2"><LectureText value={value}/></div>}</>
}
