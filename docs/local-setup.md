# EduVector: локальная среда разработки

Эти файлы дополняют уже созданные frontend (Vite React JS) и backend (Laravel 12). Не заменяют исходные шаблоны. Vite config заменяется для настройки прокси; если использован другой React-плагин, замените импорт на фактический из package.json.

1. Скопируйте `.env.example` в `.env` в корне, задайте локальные пароли до первого запуска. Не публикуйте `.env`.
2. Выполните `docker compose config --quiet`, затем `docker compose up -d --build`.
3. Проверьте `docker compose ps`, `docker compose logs --tail=80 backend frontend`.
4. Проверьте `docker compose exec backend php -v`, `docker compose exec backend php artisan migrate:status`, `docker compose exec backend php artisan test`.
5. Откройте http://localhost:3000 и http://localhost:3000/up (проверка прокси к Laravel). http://localhost:8000/up проверяет Laravel напрямую.
6. Остановка: `docker compose down` (данные сохраняются). Не используйте `down -v`, если нужны данные.

PHP-образ фиксируется по digest Composer, использованного при создании composer.lock, чтобы не получить несовместимость PHP с уже разрешёнными зависимостями. Фактическая версия PHP проверяется командой php -v. MySQL 8.4 и Node 24 используются как локальные контейнеры; это не production-конфигурация. База не публикуется на хосте. APP_DEBUG включён только для локального запуска. При первом старте Laravel создаёт ключ и применяет стандартные миграции. Система авторизации, учебные таблицы и рекомендательный алгоритм пока не реализованы.
