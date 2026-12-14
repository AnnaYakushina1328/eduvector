# Архитектура EduVector 1.0

Логические уровни: представление (React), API и бизнес-логика (Laravel), хранение (MySQL и приватные вложения), вычислительные сервисы (E5 и Piston). Авторизация и проверка прав выполняются на сервере. Автоматический граф вычисляется по доступному контенту; сохранённые ручные зависимости используются для исторических экспериментов.

## Компоненты (целевая production-схема)

```mermaid
flowchart TD
 U[Пользователь] -->|HTTPS| N[Nginx]
 N --> F[React SPA]
 N --> A[Laravel API / PHP-FPM]
 A --> D[(MySQL)]
 A --> S[Приватные вложения]
 A --> E[Python / E5]
 A -->|WireGuard + аутентификация| G[Шлюз отдельного VPS]
 G --> P[Piston / Isolate]
```

## Варианты использования (функциональная схема)

```mermaid
flowchart LR
 S[Студент] --> L[Изучение материалов]
 S --> Q[Тесты и практика]
 S --> R[Рекомендации и маршрут]
 S --> J[Журнал и календарь]
 T[Преподаватель] --> C[Управление контентом]
 T --> V[Проверка работ]
 T --> A[Аналитика и граф]
 M[Администратор] --> U[Пользователи и группы]
 M --> E[Зачисление]
 M --> D[Диагностика]
```

## ER: учебное ядро

Логическая схема связей по миграциям; служебные таблицы Laravel и часть атрибутов опущены. Связи показывают допустимую кратность, а не обязательное наличие дочерних записей.

```mermaid
erDiagram
 GROUPS o|--o{ USERS : group_id
 USERS ||--o{ COURSES : teacher_id
 USERS ||--o{ COURSE_ENROLLMENTS : user_id
 COURSES ||--o{ COURSE_ENROLLMENTS : course_id
 COURSES ||--o{ MODULES : course_id
 MODULES ||--o{ TOPICS : module_id
 TOPICS ||--o{ TOPIC_RELATIONS : topic_id
 TOPICS ||--o{ TOPIC_RELATIONS : prerequisite_id
 TOPICS ||--o{ MATERIALS : topic_id
 TOPICS ||--o{ QUIZZES : topic_id
 MATERIALS ||--o{ MATERIAL_PROGRESS : material_id
 USERS ||--o{ MATERIAL_PROGRESS : user_id
 QUIZZES ||--o{ QUESTIONS : quiz_id
 QUESTIONS ||--o{ QUESTION_OPTIONS : question_id
 QUIZZES ||--o{ QUIZ_ATTEMPTS : quiz_id
 USERS ||--o{ QUIZ_ATTEMPTS : user_id
 QUIZ_ATTEMPTS ||--o{ ATTEMPT_ANSWERS : quiz_attempt_id
 QUESTIONS ||--o{ ATTEMPT_ANSWERS : question_id
 QUESTION_OPTIONS o|--o{ ATTEMPT_ANSWERS : question_option_id
 USERS ||--o{ RECOMMENDATIONS : user_id
 MATERIALS ||--o{ RECOMMENDATIONS : material_id
```

## ER: практические задания и организация обучения

```mermaid
erDiagram
 MATERIALS ||--o{ MATERIAL_ATTACHMENTS : material_id
 MATERIALS ||--o{ MATERIAL_VIEWS : material_id
 USERS ||--o{ MATERIAL_VIEWS : user_id
 MATERIALS ||--o| PRACTICE_TASKS : material_id
 PRACTICE_TASKS ||--o{ PRACTICE_SUBMISSIONS : practice_task_id
 USERS ||--o{ PRACTICE_SUBMISSIONS : user_id
 MATERIALS ||--o{ PRACTICE_DRAFTS : material_id
 USERS ||--o{ PRACTICE_DRAFTS : user_id
 MATERIALS ||--o{ LEARNING_NOTICES : material_id
 USERS ||--o{ LEARNING_NOTICES : user_id
```

Основные атрибуты: users (role, group_id, blocked_at); materials (type, difficulty, content, due_at); quizzes (question_limit); quiz_attempts (score, grade, submitted_at, is_demo); practice_tasks (language, starter, cases, sql_setup); practice_submissions (code, status, score, feedback, test_results). Черновики имеют составной ключ material_id/user_id. Скрытые тестовые данные не должны передаваться студентам. Таблица recommendations существует в схеме, но актуальные рекомендации вычисляются динамически.

## Последовательность проверки практики

```mermaid
sequenceDiagram
 actor S as Студент
 participant A as Laravel
 participant D as MySQL
 participant P as Исполнитель
 S->>A: POST materials/id/submissions
 A->>A: Проверка доступа и условий
 A->>D: Получение настроек задания
 alt Автопроверка доступна
 A->>P: Код и тестовые данные
 P-->>A: Результаты
 A->>D: Сохранение решения и оценки
 else Ручная проверка
 A->>D: Сохранение ожидающего решения
 end
 A-->>S: Статус и разрешённые результаты
```

## Последовательность формирования рекомендаций

```mermaid
sequenceDiagram
 actor S as Студент
 participant A as Laravel API
 participant G as ContentGraph
 participant E as E5
 participant D as MySQL
 S->>A: GET /api/adaptive
 A->>D: Зачисления, оценки, прогресс
 A->>G: Граф доступных дисциплин
 opt Кеш отсутствует или устарел
 G->>E: Векторизация контента
 E-->>G: Эмбеддинги или отказ
 G->>G: Оценка и фильтрация связей
 end
 G-->>A: Направленный граф
 A->>A: Освоение, дефициты, ранжирование
 A-->>S: Темы, связи, рекомендации
```
