# EduVector — модуль 10: визуальное оформление «Графит и золото»

## Что изменено

В модуле 10 обновлён пользовательский интерфейс фронтенда в стиле **«Графит и золото»**:

- новая цветовая палитра для всей платформы;
- обновлённый экран входа;
- новый стиль бокового меню и верхней панели;
- переработанный дашборд студента;
- единый стиль карточек, таблиц, аккордеонов и форм;
- обновлены страницы дисциплин, карточки курса, журнала и пользователей.

## Изменённые файлы

- `frontend/src/styles/app.css`
- `frontend/src/layouts/Shell.jsx`
- `frontend/src/pages/Login.jsx`
- `frontend/src/pages/Dashboard.jsx`
- `frontend/src/pages/Courses.jsx`
- `frontend/src/pages/CourseDetail.jsx`
- `frontend/src/pages/Grades.jsx`
- `frontend/src/pages/Users.jsx`

## Как применить

1. Распаковать архив в корень проекта с заменой файлов.
2. Очистить кэш backend:

```powershell
docker compose exec backend php artisan optimize:clear
```

3. Перезапустить frontend:

```powershell
docker compose exec frontend rm -rf node_modules/.vite
docker compose restart frontend
```

4. При необходимости проверить сборку:

```powershell
docker compose exec frontend npm run lint
docker compose exec frontend npm run build
```
