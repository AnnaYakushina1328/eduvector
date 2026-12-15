import { CheckCircle2, Circle, Clock, XCircle, MinusCircle } from 'lucide-react'
import { completionState } from './completionState'

const icons = { check: CheckCircle2, circle: Circle, clock: Clock, x: XCircle, minus: MinusCircle }

export function StatusLegend() {
  return <div className="ev-status-legend" aria-label="Статусы выполнения">
    {['completed', 'in_progress', 'not_started'].map(value => {
      const { tone, icon, label } = completionState(value)
      const Icon = icons[icon]
      return <span className={`ev-status-label ev-tone-${tone}`} key={value}><Icon size={16}/> {value === 'not_started' ? 'Не выполнено' : label}</span>
    })}
  </div>
}

export default function LearningStatus({ value }) {
  const { tone, icon, label } = completionState(value)
  const Icon = icons[icon]
  return <span className={`ev-status-label ev-tone-${tone}`}><Icon size={18} aria-hidden="true"/> <span>{label}</span></span>
}
