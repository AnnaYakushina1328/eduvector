const states = {
  completed: { tone: 'done', label: 'Выполнено', icon: 'check' },
  in_progress: { tone: 'working', label: 'В процессе', icon: 'clock' },
  pending: { tone: 'working', label: 'На проверке', icon: 'clock' },
  returned: { tone: 'working', label: 'На доработке', icon: 'clock' },
  failed: { tone: 'todo', label: 'Не выполнено', icon: 'x' },
  not_started: { tone: 'todo', label: 'Не начато', icon: 'circle' },
  empty: { tone: 'neutral', label: 'Нет материалов', icon: 'minus' },
  unavailable: { tone: 'neutral', label: 'Нет вопросов', icon: 'minus' },
}

export function completionState(value) {
  return states[value] || states.not_started
}
