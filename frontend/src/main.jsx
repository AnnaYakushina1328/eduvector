import { StrictMode } from 'react'
import { createRoot } from 'react-dom/client'
import { BrowserRouter } from 'react-router-dom'
import 'bootstrap/dist/css/bootstrap.min.css'
import './styles/app.css'
import AuthProvider from './contexts/AuthProvider'
import App from './App'
import RenderBoundary from './components/RenderBoundary'
createRoot(document.getElementById('root')).render(<StrictMode><BrowserRouter><AuthProvider><RenderBoundary><App/></RenderBoundary></AuthProvider></BrowserRouter></StrictMode>)
