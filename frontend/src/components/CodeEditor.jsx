import { lazy, Suspense } from 'react'
const MonacoCodeEditor = lazy(() => import('./MonacoCodeEditor.jsx'))
export default function CodeEditor(props){
  return <Suspense fallback={<div className="border rounded p-3 my-2 text-secondary" style={{minHeight:props.height||300}}>Загрузка редактора…</div>}><MonacoCodeEditor {...props}/></Suspense>
}
