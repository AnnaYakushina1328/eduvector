import { Table } from 'react-bootstrap'
export default function TestResults({value, teacher=false}) {
  let rows=value
  if(typeof value==='string'){try{rows=JSON.parse(value)}catch{rows=[]}}
  if(!Array.isArray(rows)||!rows.length)return null
  return <Table responsive size="sm" className="mt-3 align-middle"><thead><tr><th>Тест</th><th>Результат</th><th>Время</th><th>Подробнее</th></tr></thead><tbody>{rows.map(r=><tr key={r.number}><td>{r.number} · {r.hidden?'скрытый':'открытый'}</td><td className={r.passed?'text-success':'text-danger'}>{r.status}</td><td>{r.time_ms==null?'—':`${r.time_ms} мс`}</td><td>{(!r.hidden||teacher)&&Object.hasOwn(r,'expected')?<details><summary>Вход и вывод</summary><pre className="small mt-2 mb-0" style={{whiteSpace:'pre-wrap',overflowWrap:'anywhere'}}>{`Вход: ${r.input??'—'}\nОжидалось: ${r.expected??''}\nВывод: ${r.stdout??''}${r.stderr?'\nОшибка: '+r.stderr:''}${r.memory==null?'':'\nПамять: '+(r.memory/1000000).toFixed(2)+' МБ'}`}</pre></details>:'—'}</td></tr>)}</tbody></Table>
}
