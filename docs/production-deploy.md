> **Обновление 1.0: удалённый Piston.** Эта инструкция описывает базовый контур. После него выполните `docs/production-runner.md`, чтобы включить Python, JavaScript, PHP, SQL-автопроверку и выполнение Jupyter через отдельную VM. Упоминания отключённого Piston ниже относятся к базовой конфигурации до включения удалённого режима. Локальный dev-контур не меняется.

# EduVector 1.0 — развёртывание на Linux VPS

## Что входит в релизный контур

Отдельный Compose-проект `eduvector-prod`, Nginx со статической сборкой React, PHP-FPM вместо `artisan serve`, MySQL, E5 и отдельные тома. Vite dev-server, MySQL, FPM и embeddings не публикуют порты. Только Nginx публикует 80/443. HTTPS и cookie Sanctum используют один домен. `APP_DEBUG=false`, API-ключ Laravel и пароли генерируются один раз. Файлы конфигурации с секретами, исходники backend/storage и node_modules исключены из контекста сборки. Обычный локальный `docker-compose.yml` не изменяется.

**Это кандидат на релиз, не сертификат безопасности.** До публичного запуска проверьте сборку и восстановление резервной копии на отдельном VPS. PHP/Python/JavaScript и серверная автопроверка SQL, запуск Jupyter на сервере отключены: Piston требует отдельного изолированного исполнителя и не должен быть открыт в интернет. Сдача решений и ручное оценивание сохраняются; браузерная SQL-песочница, просмотр HTML и статическая HTML-автопроверка остаются. E5 и TF-IDF работают без внешнего LLM API; первоначальное скачивание модели требует интернета. Подключать Piston через выставленный наружу порт 2000 нельзя. Для публичного допуска недоверенного кода требуется отдельная задача с ресурсными лимитами, сетевой изоляцией, аутентификацией очереди, тестированием sandbox и планом реагирования. Не считайте отсутствие внешних портов доказательством безопасности загрузок и парсеров.

## 1. Подготовка VPS

Рекомендуемый старт для небольшого пилота (не измеренная ёмкость): 4 vCPU, 8 GB RAM, 40–60 GB SSD, Linux x86_64, Ubuntu LTS, Docker Engine и Docker Compose v2, Git, OpenSSL, curl, Certbot. Устанавливать Docker по официальной инструкции https://docs.docker.com/engine/install/ubuntu/ . Домен с A-записью на VPS; AAAA только если настроен IPv6. SSH ограничить ключом и по возможности административным IP; открыть 80 и 443 после проверки или временно ограничить доступ своей сетью. Docker-порты могут обходить обычные правила UFW: используйте firewall провайдера и не публикуйте порты внутренних сервисов. Не добавляйте недоверенных пользователей в docker group (эквивалент root). При работе с sudo выполняйте команды в одной и той же директории и от одного оператора.

На сервере:

```bash
git clone https://github.com/AnnaYakushina1328/eduvector.git
cd eduvector
# Подставить свой домен, без https:// и без пути.
bash scripts/init-production.sh edu.example.com
bash scripts/prod.sh config --quiet
```

Если репозиторий приватный, используйте read-only deploy key; не вставляйте токен в URL. `.env.production` должен оставаться с правами 600 и никогда не попадать в Git. Генератор не перезаписывает существующий файл. Не меняйте APP_KEY между обновлениями. Для смены пароля MySQL недостаточно изменить env: нужно отдельно изменить пароль пользователя БД.

## 2. Сборка и запуск внутренних сервисов

```bash
bash scripts/prod.sh build
bash scripts/prod.sh up -d db
bash scripts/prod.sh up -d backend embeddings
bash scripts/prod.sh ps
bash scripts/prod.sh exec -u www-data backend php artisan migrate --force
```

Если db ещё не healthy, дождитесь результата `ps`. Выполняйте миграции при остановленном web. Не запускайте `migrate:fresh`, `db:wipe`, `down -v` на рабочей системе. Конфигурация не запускает миграции и сидеры автоматически.

### Вариант А: чистый сервер

```bash
bash scripts/prod.sh exec -u www-data backend php artisan eduvector:create-admin
```

Ввести имя, рабочую почту и уникальный пароль из 16+ символов (не демонстрационный). Ввод пароля скрыт. Затем через UI создать преподавателя, группы, студентов и дисциплины. **Не запускать DemoSeeder и DemoLearningResultsSeeder на реальном сервере.**

### Вариант Б: перенос текущих демонстрационных курсов и результатов

Выполнять вместо варианта А, до открытия web. Это отдельная копия демонстрационной базы, не изменение локальных данных. На Windows в `C:\Projects\eduvector`:

```powershell
powershell -ExecutionPolicy Bypass -File scripts/backup-mysql.ps1
docker compose exec backend tar -C /app/storage/app/private -czf /tmp/eduvector-private.tar.gz .
docker compose cp backend:/tmp/eduvector-private.tar.gz "$HOME\EduVectorBackups\eduvector-private.tar.gz"
docker compose exec backend rm -f /tmp/eduvector-private.tar.gz
```

Перед копированием прекратить изменения в локальной СДО. SQL-дамп и архив приватных вложений передать через SCP/SFTP в закрытый каталог на VPS (не в web-root, не на GitHub). Если в исходных данных используются зашифрованные Laravel значения, сохранить исходный APP_KEY в .env.production вручную через защищённый канал **до запуска backend**. Не публиковать ключ. В любом случае старые сессии будут удалены. Импортируйте только доверенный дамп и только в новую, пустую production-базу. Если миграции уже создали таблицы, проверьте что дамп содержит DROP TABLE для замены или начните с пустой БД до migrate. Не применяйте дамп к действующей БД. Пример (замените пути):

```bash
bash scripts/prod.sh exec -T db sh -ec 'MYSQL_PWD="$MYSQL_PASSWORD" mysql -u "$MYSQL_USER" "$MYSQL_DATABASE"' < /secure/database.sql
bash scripts/prod.sh exec -T backend tar -C /app/storage/app/private -xzf - < /secure/eduvector-private.tar.gz
bash scripts/prod.sh exec backend chown -R www-data:www-data /app/storage/app/private
bash scripts/prod.sh exec -u www-data backend php artisan migrate --force
```

Для публичной копии демонстрационной базы заблокировать все старые аккаунты, включая старого администратора (сохранится история), удалить старые токены и сессии **до запуска web**:

```bash
bash scripts/prod.sh exec -T db sh -ec 'MYSQL_PWD="$MYSQL_PASSWORD" mysql -u "$MYSQL_USER" "$MYSQL_DATABASE"' <<'SQL'
START TRANSACTION;
UPDATE users SET blocked_at=NOW(), remember_token=NULL;
DELETE FROM sessions;
DELETE FROM personal_access_tokens;
DELETE FROM password_reset_tokens;
COMMIT;
SQL
bash scripts/prod.sh exec -u www-data backend php artisan eduvector:create-admin
```

Это именно режим переноса демонстрационной базы. Для реальной базы с действующими пользователями нужен согласованный план миграции/смены паролей. Создайте нового преподавателя и назначьте ему дисциплины в админке. Реальные учебные записи допускается переносить только при наличии соответствующих прав и оснований. Синтетические оценки остаются демонстрационными. Не разблокируйте старые демонстрационные аккаунты с известными паролями. Если нужно сохранить студенческий демо-сценарий, назначьте отдельные новые пароли и ограничьте доступ к пилоту.

## 3. HTTPS

Certbot на хосте, Nginx в контейнере. До первого запуска web домен должен резолвиться, порт 80 свободен и доступен проверке Let's Encrypt. Установите Certbot согласно инструкции https://certbot.eff.org/ . Для Ubuntu пакетный вариант: `sudo apt install certbot`. Выпустите сертификат (укажите реальный домен):

```bash
sudo certbot certonly --standalone -d edu.example.com
bash scripts/prod.sh up -d web
bash scripts/prod.sh exec web nginx -t
bash scripts/prod.sh ps
bash scripts/smoke-production.sh
```

Открыть `https://edu.example.com`. Переход по http перенаправляется на https. SPA-страницы `/route`, `/knowledge`, `/teaching/analytics` обслуживаются статическим index.html; `/api`, `/sanctum` и `/up` — через Laravel FPM. Cookie Secure, HttpOnly для сессии, SameSite=Lax. Не меняйте `SESSION_SECURE_COOKIE` на false ради исправления логина. При 419 проверить домен в APP_URL, SANCTUM_STATEFUL_DOMAINS, Origin/Referer и cookie XSRF-TOKEN. HSTS установлен на сутки; не включать preload до окончательного тестирования.

### Продление сертификата

Так как используется standalone Certbot, ему нужен свободный порт 80. Настройте хуки перед первым автоматическим продлением. Пример (замените `/opt/eduvector` на **фактический абсолютный путь** к проекту; оператор Certbot должен иметь доступ к Docker):

```bash
sudo certbot renew --dry-run \
  --pre-hook 'bash /opt/eduvector/scripts/prod.sh stop web' \
  --post-hook 'bash /opt/eduvector/scripts/prod.sh up -d web'
```

Для регулярной работы установите эквивалентные исполняемые скрипты в `/etc/letsencrypt/renewal-hooks/pre/` и `post/`. У standalone при продлении краткая недоступность web; для сервера с требованием непрерывности примените webroot/DNS challenge отдельным изменением. Проверьте `systemctl list-timers` и журнал Certbot. Нельзя копировать сертификат в Git или отключать проверку TLS. Если каталог проекта содержит пробелы, заключите абсолютный путь в кавычки внутри хука.

## 4. E5

```bash
bash scripts/prod.sh exec embeddings python -c 'import urllib.request,json; req=urllib.request.Request("http://127.0.0.1:8080/embed",data=json.dumps({"texts":["SQL SELECT"]}).encode(),headers={"Content-Type":"application/json"}); print(len(json.load(urllib.request.urlopen(req,timeout=900))["vectors"][0]))'
```

Ожидается 384. `/health` отличает загруженную модель от холодной. В админке БД, кеш и E5 должны быть доступны; Piston отключён ожидаемо. После успешной загрузки можно выставить `HF_HUB_OFFLINE=1` в .env.production и пересоздать embeddings, чтобы отключить обращения к Hugging Face на уровне библиотеки (это не сетевой firewall). Веса сохраняются в volume. Не публикуйте 8080. При недоступности модели система использует TF-IDF. Для реального запуска нужно оценить обработку недоверенных вложений, объёмы памяти, CPU и таймауты под нагрузкой.

## 5. Проверка приёмки

`bash scripts/smoke-production.sh` проверяет только публичные HTTP маршруты, валидность TLS, запрет гостевого доступа и отсутствие выдачи .env. Отдельно под каждой ролью проверить: вход/выход, отказ чужим ролям, изоляцию дисциплин, граф и пересчёт рекомендаций после оценки, маршруты, журнал, CSV, черновики, вложения, календарь, статическую HTML-автопроверку, браузерный SQL. Убедиться, что Python/Jupyter не запускают серверный код, а отправленные работы передаются преподавателю. Убедиться, что скрытые тесты не приходят в API студента. Проверить ссылки после обновления страницы, 401 для гостя и 403 для чужой роли. Проверить `docker compose` порты: публичны только 80/443. Проверить backup/restore на отдельной машине, а не поверх основной базы. Провести нагрузочный тест и проверку уязвимостей зависимостей перед расширением пилота.

## 6. Резервное копирование и обновление

Остановить web, чтобы исключить новые записи, затем выполнить:

```bash
bash scripts/prod.sh stop web
bash scripts/backup-production.sh
bash scripts/prod.sh up -d web
```

Если backup завершился ошибкой, вручную запустите web обратно. Скрипт сохраняет дамп, приватные вложения, env с APP_KEY и контрольные суммы в приватной папке. Не хранить единственную копию на VPS, шифровать архив перед передачей. Восстановление — на чистой отдельной копии проекта, используя сохранённый env и дамп/вложения, затем `migrate --force` и smoke. Если восстанавливаете production, не блокируйте пользователей как в демонстрационном варианте; отзыв сессий согласуйте отдельно. Веса E5 можно скачать заново; при автономном восстановлении отдельно сохранить volume embeddings_models. Сертификат восстанавливается отдельно/перевыпускается.

Обновление (после успешной резервной копии и проверки новой версии на staging):

```bash
bash scripts/prod.sh stop web
git pull --ff-only
bash scripts/prod.sh build
bash scripts/prod.sh up -d backend embeddings
bash scripts/prod.sh exec -u www-data backend php artisan migrate --force
bash scripts/prod.sh exec -u www-data backend php artisan optimize:clear
bash scripts/prod.sh up -d --force-recreate web
bash scripts/smoke-production.sh
```

Пересоздание Nginx после backend обновляет IP upstream. Не запускайте `git pull` при незакоммиченных изменениях. Откат приложения к прошлому коммиту возможен только при совместимой схеме БД; иначе восстановить согласованный backup на отдельной копии и переключить трафик. Не использовать `down -v`.

## Ограничения проверки

Конфигурация составлена на основании сохранённых исходников EduVector до 12.20. Локальные пользовательские правки могли отличаться. В среде подготовки доступен PHP, Nginx и анализ YAML, но нет Docker Engine, поэтому сборка контейнеров, получение реального сертификата, MySQL restore и сквозное тестирование на VPS требуют фактической проверки. Это не готовый публичный сайт, а конфигурация для развёртывания. Теги базовых образов не зафиксированы по digest; для воспроизводимого публичного релиза после успешной сборки следует зафиксировать проверенные digest и регулярно обновлять образы.
