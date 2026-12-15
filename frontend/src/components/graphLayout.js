import { MarkerType } from '@xyflow/react'

export function clusterLayout(topics, edges, makeNode) {
  const groups = new Map()
  for (const t of topics) {
    if (!groups.has(t.course_id)) groups.set(t.course_id, [])
    groups.get(t.course_id).push(t)
  }
  const nodes = [], byId = new Map(topics.map(t => [t.id, t]))
  const palettes = ['#0078d4','#4c8ebf','#3371a6','#699fc5','#507fa8','#81afce']
  const columns = groups.size === 1 ? 1 : Math.ceil(Math.sqrt(groups.size))
  const clusterWidth = 540
  let rowY = 0, rowHeight = 0, index = 0
  for (const [id, items] of groups) {
    const col = index % columns
    if (index && !col) { rowY += rowHeight + 40; rowHeight = 0 }
    const x = col * (clusterWidth + 40), y = rowY
    const height = 66 + Math.ceil(items.length / 2) * 145
    rowHeight = Math.max(rowHeight, height)
    const color = palettes[index % palettes.length]
    nodes.push({id:`cluster-${id}`, data:{label:items[0].course}, position:{x,y}, draggable:false, selectable:false, connectable:false, focusable:false, zIndex:-1, style:{width:clusterWidth,height,background:`${color}13`,border:`1px solid ${color}`,borderRadius:10,color,textAlign:'left',padding:'13px 20px',fontWeight:600,pointerEvents:'none'}})
    items.forEach((t,i) => nodes.push({...makeNode(t), position:{x:x+22+(i%2)*265,y:y+52+Math.floor(i/2)*145}}))
    index++
  }
  return {nodes,edges:edges.filter(e=>byId.has(e.source)&&byId.has(e.target)).map(e=>{
    const cross=byId.get(e.source).course_id!==byId.get(e.target).course_id
    const color=cross?'#568fbd':'#0078d4'
    return {id:`${e.source}-${e.target}`,source:String(e.source),target:String(e.target),type:'smoothstep',zIndex:2,markerEnd:{type:MarkerType.ArrowClosed,color},style:{stroke:color,strokeWidth:2,strokeDasharray:cross?'7 5':undefined}}
  })}
}
