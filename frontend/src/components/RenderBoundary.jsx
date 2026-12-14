import {Component} from 'react'

export default class RenderBoundary extends Component {
  state = {error: null}
  static getDerivedStateFromError(error) { return {error} }
  componentDidCatch(error, info) { console.error('EduVector render error', error, info.componentStack) }
  render() {
    if (!this.state.error) return this.props.children
    return <section className="alert alert-danger m-3" role="alert">
      <h2 className="h5">{this.props.title || 'Ошибка интерфейса'}</h2>
      <p>Не удалось отобразить этот раздел. Скопируйте сообщение для диагностики.</p>
      <pre style={{whiteSpace:'pre-wrap',overflowWrap:'anywhere'}}>{String(this.state.error.message || this.state.error)}</pre>
      <button type="button" className="btn btn-outline-danger btn-sm me-2" onClick={()=>this.setState({error:null})}>Повторить</button>
      <a className="btn btn-outline-secondary btn-sm" href="/">На главную</a>
    </section>
  }
}
