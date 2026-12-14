import Editor, { loader } from '@monaco-editor/react'
import * as monaco from 'monaco-editor'
import EditorWorker from 'monaco-editor/esm/vs/editor/editor.worker?worker'
import TsWorker from 'monaco-editor/esm/vs/language/typescript/ts.worker?worker'
import HtmlWorker from 'monaco-editor/esm/vs/language/html/html.worker?worker'
import CssWorker from 'monaco-editor/esm/vs/language/css/css.worker?worker'
import JsonWorker from 'monaco-editor/esm/vs/language/json/json.worker?worker'

self.MonacoEnvironment = { getWorker(_, label) {
  if (label === 'javascript' || label === 'typescript') return new TsWorker()
  if (['html','handlebars','razor'].includes(label)) return new HtmlWorker()
  if (['css','scss','less'].includes(label)) return new CssWorker()
  if (label === 'json') return new JsonWorker()
  return new EditorWorker()
} }
loader.config({ monaco })
export default function CodeEditor({value, onChange, language='text', label='Редактор кода', height=300}) {
  return <div className="border rounded overflow-hidden my-2"><div className="px-3 py-2 bg-dark text-light small d-flex justify-content-between"><span>{label}</span><span>{language}</span></div><Editor height={height} language={language==='text'?'plaintext':language} theme="vs-dark" value={value} onChange={v=>onChange(v ?? '')} options={{automaticLayout:true, minimap:{enabled:false},fontSize:14,tabSize:4,scrollBeyondLastLine:false,wordWrap:'on',ariaLabel:label,accessibilitySupport:'auto'}}/></div>
}
