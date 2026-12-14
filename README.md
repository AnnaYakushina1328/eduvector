# EduVector

Система дистанционного обучения с интеллектуальным подбором учебных материалов на основе успеваемости студентов. Проект ВКР по направлению 09.03.01 «Информатика и вычислительная техника».

## Возможности

- Студент: дисциплины, лекции и вложения, тесты, практические задания, журнал, граф знаний, рекомендации, индивидуальный маршрут, календарь и уведомления.
- Преподаватель: управление контентом, банк вопросов, настройка практики и тестов, проверка и возврат работ, аналитика освоения, экспорт CSV.
- Администратор: аккаунты, группы, зачисление, импорт CSV, диагностика сервисов.
- Интеллектуальная часть: TF-IDF, multilingual-e5-small, направленный граф зависимостей, модель освоения по тестам, практике и прогрессу.

## Стек

React / JavaScript / Vite / React Bootstrap / React Flow / Monaco Editor / sql.js; Laravel 12 / PHP / MySQL 8.4 / Sanctum; Python-сервис эмбеддингов E5; Piston для исполнения кода; Docker Compose, Nginx и WireGuard для целевого развёртывания.

## Локальный запуск

1. Установить Docker Desktop с Compose, клонировать репозиторий.
2. Скопировать корневой `.env.example` в `.env`, задать DB_PASSWORD и DB_ROOT_PASSWORD. Не публиковать секреты.
3. Выполнить `docker compose config --quiet`, `docker compose up -d --build`, проверить `docker compose ps` и логи backend/frontend. Дождаться готовности Vite. При первом запуске E5 требуется загрузка модели.
4. Открыть http://localhost:3000. Backend напрямую: http://localhost:8001/up. Миграции выполняются при старте backend; повторно можно выполнить `docker compose exec backend php artisan migrate`.
5. Для пустой локальной демонстрационной БД см. `docs/demo-and-testing.md`. Не запускать demo-сидеры в production.
6. Для исполнения программ см. `docs/piston-local.md` и `docs/production-runner.md`. Локальный привилегированный Piston предназначен только для доверенного кода.

## Проверки

```powershell
docker compose exec -e APP_ENV=testing -e DB_CONNECTION=sqlite -e DB_DATABASE=:memory: -e SESSION_DRIVER=array -e CACHE_STORE=array -e QUEUE_CONNECTION=sync -e PISTON_LOCAL_DEMO=false backend php artisan test
docker compose exec frontend npm run lint
docker compose exec frontend npm run build
```

## Документация

| Документ | Содержание |
|---|---|
| [Архитектура](docs/release-architecture.md) | Компоненты, ER и последовательности |
| [Интеллектуальные алгоритмы](docs/release-algorithms.md) | Формулы, граф, ранжирование, маршрут |
| [Эксперименты](docs/release-experiments.md) | Метрики, результаты, ограничения |
| [Руководство](docs/release-user-guide.md) | Три роли |
| [Проверки релиза](docs/demo-and-testing.md) | Запуск, демонстрация, приёмка |
| [Production](docs/production-deploy.md) | Развёртывание сайта |
| [Удалённый исполнитель](docs/production-runner.md) | Отдельный VPS и WireGuard |

## Статус

Кандидат EduVector 1.0. Локальная функциональность проверялась поэтапно. Реальное развёртывание на VPS, аудит исполнения недоверенного кода и итоговая приёмка релиза ещё не подтверждены. ИИ-чат и внешние LLM не входят в состав проекта. Исследовательские результаты получены на синтетических данных.
