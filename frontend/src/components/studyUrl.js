export const studyUrl = item => `/${item.kind === 'quiz' ? 'quizzes' : 'materials'}/${item.id}`
