export function utcDate(value) {
  return new Date(typeof value === 'string' && /^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/.test(value) ? value.replace(' ','T')+'Z' : value)
}
export function csvDownload(name, rows) {
  const escape = value => { let s=String(value??''); if (/^[\s\uFEFF]*[=+\-@\t\r]/.test(s)) s="'"+s; return '"'+s.replaceAll('"','""')+'"' }
  const url=URL.createObjectURL(new Blob(['\uFEFF'+rows.map(row=>row.map(escape).join(';')).join('\r\n')],{type:'text/csv;charset=utf-8'}))
  const a=document.createElement('a');a.href=url;a.download=name;a.click();setTimeout(()=>URL.revokeObjectURL(url),1000)
}
export function parseStudents(text) {
  const lines=text.replace(/^\uFEFF/,'').trim().split(/\r?\n/);if(lines.shift()?.replaceAll('"','').trim()!=='name;email;group')throw Error('Первая строка: name;email;group')
  return lines.filter(line=>line.trim()).map((line,i)=>{const a=line.split(';').map(x=>x.trim().replace(/^"|"$/g,'').replaceAll('""','"'));if(a.length!==3||!a[0]||!a[1])throw Error(`Строка ${i+2}: нужны имя, email и группа`);return {name:a[0],email:a[1],group:a[2]||null}})
}
