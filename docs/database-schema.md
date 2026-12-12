# Структура базы данных

Учебный контент: courses → modules → topics → materials / quizzes. Запись на курс: course_enrollments. Связи предварительных знаний: topic_relations (topic_id требует prerequisite_id). Оценивание: quizzes → questions → question_options; quiz_attempts → attempt_answers. Рекомендации: recommendations, история изучения: material_progress.

Роли пользователей: student, teacher, admin. Роль не разрешена для массового присваивания. В дальнейшем контроллеры обязаны проверять принадлежность пользователя к курсу, роль, соответствие вариантов ответов вопросам, диапазон сложности 1–3 и отсутствие циклов в графе. Балл score хранится в процентах 0–100; priority — предполагаемый нормированный приоритет 0–1. Эти диапазоны пока не обеспечены ограничениями БД. Демонстрационные данные синтетические.

Запуск: `php artisan migrate`, `php artisan db:seed --class=EduVectorDemoSeeder`. Сидер только для local/testing. Пароли демонстрационные, не для публичного сервера. Проверка: `php artisan test` (тесты должны использовать отдельную SQLite in-memory БД).

