export const types=['INTEGER','REAL','TEXT','BLOB']
const identifier=s=>/^[A-Za-z_][A-Za-z0-9_]*$/.test(s)
const quote=s=>`"${s}"`
export function buildTable(name,columns,rows){
 if(!identifier(name)||!columns.length||columns.some(c=>!identifier(c.name)||!types.includes(c.type))||new Set(columns.map(c=>c.name.toLowerCase())).size!==columns.length)throw Error('Введите уникальные имена таблицы и полей: латиница, цифры и подчёркивание.')
 if(columns.filter(c=>c.pk).length>1)throw Error('Выберите только один первичный ключ.')
 const fields=columns.map(c=>`${quote(c.name)} ${c.type}${c.pk?' PRIMARY KEY':''}`)
 const literal=(value,c)=>{if(value==='NULL')return 'NULL';if(c.type==='TEXT')return `'${value.replaceAll("'","''")}'`;if(c.type==='BLOB'){if(!/^(?:[0-9A-Fa-f]{2})*$/.test(value))throw Error('BLOB: введите hex-строку или NULL');return `X'${value}'`}if(value==='')return 'NULL';if(!(c.type==='INTEGER'?/^[+-]?\d+$/:/^[+-]?(?:\d+(?:\.\d*)?|\.\d+)(?:[eE][+-]?\d+)?$/).test(value)||!Number.isFinite(Number(value)))throw Error(`Поле ${c.name}: введите число или NULL`);return value}
 const sql=`CREATE TABLE ${quote(name)} (\n  ${fields.join(',\n  ')}\n);`;
 return sql+(rows.length?`\nINSERT INTO ${quote(name)} (${columns.map(c=>quote(c.name)).join(', ')}) VALUES\n${rows.map(r=>`  (${columns.map((c,i)=>literal(r[i]??'',c)).join(', ')})`).join(',\n')};`:'')
}
