# EduVector 1.0 — отдельный production-исполнитель Piston

Эта надстройка дополняет `docs/production-deploy.md`. На VPS 1 остаются Laravel, React, MySQL, приватные вложения и E5; VPS 2 используется **только** для выполнения кода. Удалённый режим включается явно, локальная конфигурация Windows не меняется. Функции выполнения Python 3.12.0, JavaScript 20.11.1, PHP 8.2.3, SQL через Python/SQLite и Jupyter используют существующий адаптер; HTML проверяется отдельно. При ошибке удалённого сервиса текущая логика сдачи сохраняет решение для ручной проверки, повторная проверка не заменяет прежнюю оценку при ошибке. UI не требует нового API для исполнения.

## Важные ограничения и условия допуска

Это **кандидат для закрытого пилота**, а не подтверждённо безопасный публичный сервис. Piston запускается privileged на отдельной расходной VM, без доступа к томам приложения, Docker socket, секретам Laravel и MySQL. Его привилегии означают, что при выходе из sandbox возможна компрометация всей VM. Отдельная VM, VPN, ограничения и внешний firewall снижают риск для основной платформы, но не гарантируют безопасность. Не храните на ней исходные БД или резервные копии, ключи для GitHub с правом записи, секреты LMS, cloud credentials и не назначайте ей IAM-роли. Блокируйте cloud metadata и доступ к остальным частным сетям на уровне провайдера, где это возможно. Не размещайте на ней другие приложения. Публичный неограниченный запуск недоверенного кода требует отдельного аудита актуальных уязвимостей, sandbox и сетевой изоляции, нагрузочных проверок, механизма очередей, мониторинга и реагирования. Этот патч не реализует асинхронную Laravel-очередь: проверка остаётся синхронной, шлюз ограничивает 2 одновременных запроса и отвечает 429 при перегрузке. Не обещайте SLA. Старые версии языков сохранены для совместимости; перед широким запуском обновите образ и runtime с повторной проверкой.

## 1. Два сервера

- VPS 1: Ubuntu LTS x86_64, 4 vCPU, 8 GB RAM, диск 40–60 GB (ориентир), домен и HTTPS как в основной инструкции.
- VPS 2: отдельная Ubuntu LTS VM x86_64 с cgroup v2 и поддержкой Isolate/privileged Docker, 2 vCPU, 4 GB RAM, диск 20–30 GB (ориентир). Домен не нужен. Выберите провайдера с внешним stateful firewall и управлением egress, согласуйте разрешённость исполнения кода.
- Используется Docker Engine с Compose v2 и стандартным **iptables** firewall backend на обоих хостах. `DOCKER-USER` должен существовать; для Docker nftables backend эти скрипты не предназначены. Не отключайте управление iptables в Docker. Проверьте отсутствие конфликтов адресов 10.77.0.1 и 10.77.0.2 со своими сетями и Docker. Если адреса заняты, нужна согласованная правка VPN, Compose, firewall и REMOTE_URL.

На обоих серверах установите Docker по https://docs.docker.com/engine/install/ubuntu/ и выполните (команды Linux, не PowerShell):

```bash
sudo apt update
sudo apt install -y wireguard iptables curl openssl git
sudo docker version
sudo docker compose version
stat -fc %T /sys/fs/cgroup
sudo iptables -S DOCKER-USER
```

На VPS 2 должно быть `cgroup2fs`. При несовместимом ядре не ослабляйте изоляцию и не переносите privileged контейнер на VPS 1. Подберите другую VM. Клонируйте репозиторий (на исполнителе предпочтительно передать только `compose.runner*.yml`, `docker/runner/`, `scripts/runner*.sh` или использовать read-only deploy key и удалить его после загрузки). Ниже пример пути `/opt/eduvector`; команды из корня проекта.

### Внешний firewall провайдера

VPS 1: SSH только с административного IP, 80/443 для пользователей (до тестов только доступ пилота). MySQL, E5, FPM и Piston не открывать. WireGuard-клиент инициирует UDP к VPS 2:51820; разрешить ответы.

VPS 2: SSH только с административного IP, UDP 51820 только с публичного IPv4 VPS 1. Не открывать TCP 8081, TCP 2000 и остальные порты наружу. Во время установки разрешить нужный исходящий HTTPS/DNS для Docker и пакетов, затем запретить **новые** исходящие интернет-соединения и соединения к VPC/metadata, оставив stateful ответы по разрешённым входящим соединениям. Не перекрывайте ответы SSH и WireGuard. Проверьте поведение у конкретного провайдера, включая IPv6. Внешний firewall обязателен: правила на хосте не защищают от скомпрометированного root. Не ограничивайтесь UFW, поскольку опубликованные Docker-порты могут обходить его.

## 2. Настройка WireGuard

На каждом VPS создать **свои** ключи (повторно не запускать, существующие не перезаписывать):

```bash
sudo install -d -m 700 /etc/wireguard
sudo sh -ec 'umask 077; set -C; wg genkey > /etc/wireguard/edu.key; wg pubkey < /etc/wireguard/edu.key > /etc/wireguard/edu.pub'
sudo cat /etc/wireguard/edu.pub
```

Обменяйтесь только публичными ключами. Скопируйте подходящий шаблон, установите права 600, отредактируйте локально как root. На VPS 1: `docker/runner/wg-main.conf.example`, на VPS 2: `docker/runner/wg-worker.conf.example`. В каждом шаблоне подставьте **свой** приватный ключ из `/etc/wireguard/edu.key`, публичный ключ другого сервера, на VPS 1 — публичный IP VPS 2. Приватные ключи не пересылать, не выводить в логи и не хранить в Git.

```bash
# На каждом хосте после заполнения /etc/wireguard/wg-edu.conf:
sudo chmod 600 /etc/wireguard/wg-edu.conf
sudo systemctl enable --now wg-quick@wg-edu
sudo wg show wg-edu
ip -4 addr show wg-edu
```

На VPS 1 ожидается 10.77.0.1/32, на VPS 2 — 10.77.0.2/32. AllowedIPs ограничены адресом другого пира, не используйте `0.0.0.0/0`. Не включайте пересылку WG-трафика в другие сети. После установки firewall ping может блокироваться, это ожидаемо; проверяйте handshake и HTTP через приватный адрес.

## 3. Настройка аутентификации и исполнителя (VPS 2)

Сгенерируйте на доверенной машине случайный секрет: `openssl rand -hex 32`. Это 64 шестнадцатеричных символа. Храните в менеджере паролей; этот же секрет потребуется на VPS 1. Не вставляйте секреты в чат, Git, аргументы команд или общий скриншот.

```bash
sudo apt install -y apache2-utils
sudo install -d -m 700 /etc/eduvector-runner
# Только при создании файла: интерактивно ввести и подтвердить 64-символьный секрет.
sudo htpasswd -cB /etc/eduvector-runner/htpasswd eduvector
sudo chmod 644 /etc/eduvector-runner/htpasswd
sudo bash scripts/runner-worker-firewall.sh
sudo bash scripts/runner.sh pull
sudo bash scripts/runner-install-runtimes.sh
```

Файл htpasswd читается nginx (UID 101) через отдельный mount, а каталог на хосте доступен только root. Для ротации используйте `htpasswd -B` **без** `-c`, остановив шлюз и обновив пароль на VPS 1. Установщик ставит Python, node (язык `javascript` в execute API) и PHP с фиксированными версиями через локальный package API внутри контейнера; на время установки шлюз остановлен и добавляется сеть для скачивания. При ошибке контейнер останавливается; не запускайте шлюз до успешного окончания. Веса пакетов в volume `packages` сохраняются. Если загрузка зависла, проверьте доступность GitHub на VPS 2; не обходите проверку TLS и не открывайте порт API. Установщик использует образ с digest, который ранее применялся в локальном проекте; наличие образа, совместимость ядра и доступность пакетов на VPS ещё предстоит проверить.

После установки закройте временный egress на уровне провайдера. Проверьте `sudo bash scripts/runner.sh ps` и `sudo docker inspect $(sudo bash scripts/runner.sh ps -q piston)` (не публикуйте полный вывод). Piston должен иметь только внутреннюю сеть `runner_private`, не иметь опубликованных портов и не быть связан с `packages_download`. Затем запускайте:

```bash
sudo bash scripts/runner.sh up -d gateway
sudo bash scripts/runner.sh exec gateway nginx -t
sudo bash scripts/runner.sh ps
```

Единственный опубликованный порт этой Compose-системы: 10.77.0.2:8081. API Piston 2000 не опубликован. Шлюз Nginx разрешает только GET `/api/v2/runtimes` и POST `/api/v2/execute`, требует Basic Auth поверх зашифрованного WireGuard. Package API и WebSocket API не проксируются. Не менять привязку на `0.0.0.0`. После пересоздания Piston пересоздайте gateway, чтобы обновить IP upstream. В контейнере Piston включён запрет сети заданий, 2 одновременных задания, лимит времени 2 с, памяти 256 MiB на запуск, ограничения процессов, файлов и вывода (проверить на закреплённой версии образа). Не увеличивать лимиты без нагрузочной проверки.

## 4. Настройка Laravel (VPS 1)

Сначала выполните основные шаги `docs/production-deploy.md` в закрытом режиме (инициализация env, сборка, MySQL, миграции, HTTPS). Если web уже работает, временно остановите его и backend:

```bash
bash scripts/prod.sh stop web backend
sudo bash scripts/runner-main-firewall.sh
```

Проверьте шлюз с хоста VPS 1. Команда с `-u eduvector` спрашивает пароль интерактивно:

```bash
curl --max-time 10 -sS -o /dev/null -w '%{http_code}\n' http://10.77.0.2:8081/api/v2/runtimes
# 401
curl --max-time 10 --fail -u eduvector http://10.77.0.2:8081/api/v2/runtimes
# 3.12.0, 20.11.1, 8.2.3
curl --max-time 10 -sS -o /dev/null -w '%{http_code}\n' http://10.77.0.2:8081/api/v2/packages
# 404
```

Затем отредактируйте `.env.production` на VPS 1 локально, сохранив APP_KEY и пароли БД. Добавьте ровно по одной строке (подставьте фактический секрет):

```dotenv
PISTON_REMOTE_ENABLED=true
PISTON_REMOTE_PASSWORD=REPLACE_WITH_64_LOWERCASE_HEX_CHARACTERS
```

Режим включается только при точной строке `PISTON_REMOTE_ENABLED=true` без кавычек, пробелов и CRLF. `scripts/prod.sh` подключает дополнительный Compose-файл; PHP-адаптер требует фиксированный приватный endpoint, корректный секрет и не разрешает включать локальный демо-режим при APP_ENV=production. Не устанавливать `PISTON_LOCAL_DEMO=true` в production. Никогда не публикуйте вывод `docker compose config`, поскольку он содержит секреты; используйте `config --quiet`.

```bash
bash scripts/prod.sh config --quiet
bash scripts/prod.sh build backend
bash scripts/prod.sh up -d --no-deps --force-recreate backend
bash scripts/prod.sh exec -u www-data backend php artisan optimize:clear
bash scripts/prod.sh exec -u www-data backend php artisan eduvector:check-runner
```

Ожидаются строки `python: OK`, `javascript: OK`, `php: OK`, `SQL (SQLite via Python): OK`, `Remote mode: OK`. Проверка выполняет безвредные примеры, не читает данные реальных студентов. Если команда упала, оставьте web закрытым и устраните причину (сеть, пароли, версии, cgroup, лимиты). После успеха:

```bash
bash scripts/prod.sh up -d --force-recreate web
bash scripts/smoke-production.sh
```

Администратор → «Пользователи» → «Состояние сервисов»: Piston доступен, флаг локального режима false. API ключ не отправляется в браузер. Сервис E5 и работа графа не меняются.

## 5. Перезагрузка хостов

Шаблоны systemd: `docker/runner/eduvector-main-firewall.service.example` и `eduvector-runner.service.example`. Проверьте абсолютный путь к проекту (`WorkingDirectory`) и скопируйте соответствующий шаблон в `/etc/systemd/system/` без `.example` на нужном сервере. На VPS 1 включить `eduvector-main-firewall.service`, на VPS 2 — `eduvector-runner.service`. `sudo systemctl daemon-reload`, затем `sudo systemctl enable --now ИМЯ.service`. Они запускаются после Docker и WireGuard, повторно применяют правила и поднимают сервисы. Удалённый backend и gateway имеют `restart: no`, чтобы Docker не запускал их раньше защитных правил; автоматический перезапуск после падения процесса не реализован. Проверяйте доступность и перезапускайте через systemd. Установите эти units после успешного ручного запуска, до теста перезагрузки. После любого изменения firewall, рестарта Docker и перезагрузки убедитесь, что правила стоят **перед** общими разрешающими правилами, шлюз доступен только по WG, на VPS 1 разрешён только 10.77.0.2:8081 через `ev-judge`. Не считайте автостарт проверенным до реального теста перезагрузки. Перед удалением/изменением VPN остановите backend/web и gateway. Не запускайте production backend до установки host firewall. Если система автоматически поднялась после рестарта раньше правила, оставляйте внешний firewall активным и не открывайте пилот до проверки.

## 6. Приёмка перед открытием доступа

1. С посторонней машины убедиться, что оба публичных адреса не принимают TCP 2000/8081/3306/9000/8080. Проверять только свои серверы. Проверить внешний firewall и отсутствие другого входа к сети runner. С VPS 2 убедиться, что новые подключения к приватным портам VPS 1 не проходят. Проверить, что контейнер backend не может открыть соединение в произвольный внешний интернет через `ev-judge`; что Piston не может подключаться к интернету/metadata. Проверять на собственных адресах, без передачи секретов.
2. С VPS 1 проверить 401 без пароля, 404 на `/api/v2/packages`, запрет неверного HTTP-метода и отсутствие проксирования других URI. Проверить `docker compose` порты и правила `iptables -S DOCKER-USER` на обоих хостах.
3. Выполнить `eduvector:check-runner`. Проверить Python, JS, PHP с правильным и неправильным решением, таймаут на безвредном бесконечном цикле и ограничение вывода. Проверить, что пользователь не видит скрытые тесты. Проверить SQL с тремя наборами данных, Jupyter с двумя зависимыми ячейками, браузерный HTML и SQL. Не запускать тесты побега из песочницы на живой платформе. Сетевые тесты sandbox проводить в отдельной тестовой среде.
4. Выставить оценку и проверить журнал, граф и маршрут. Остановить gateway на VPS 2 во время закрытого теста: отправленное решение должно сохраниться со статусом ожидания ручной проверки. Возобновить gateway и перепроверить от преподавателя. При аварийном завершении FPM остаётся риск зависшего статуса processing: проверить записи, не переоценивать их автоматически, согласовать ручное восстановление. Не запускать массовую перепроверку без проверки нагрузки.
5. Проверить резервное копирование и восстановление на отдельной копии. Провести аудит актуальных уязвимостей образа и runtime, независимый аудит изоляции и тест ограниченной параллельной нагрузки. Только после этого принимать решение о доступе недоверенных пользователей. На данном этапе рекомендован закрытый пилот с доверенными пользователями.

## 7. Отключение удалённого исполнителя (аварийный режим)

Если настроен systemd, сначала `sudo systemctl disable --now eduvector-main-firewall.service` на VPS 1. Остановите web и backend на VPS 1, выставьте в `.env.production` точную строку `PISTON_REMOTE_ENABLED=false` (не меняйте остальные секреты), затем `bash scripts/prod.sh up -d --no-deps --force-recreate backend` и `bash scripts/prod.sh up -d --force-recreate web`. Убедитесь, что адаптер выключен и решения сохраняются для ручной проверки. На VPS 2 остановите gateway и Piston, выключите systemd unit при необходимости, отзовите ключ WireGuard/пароль при подозрении на компрометацию. Не удаляйте MySQL, `packages` или другие volumes. Локальная версия не меняется.

## Источники и проверка

- Piston API: https://github.com/engineer-man/piston/blob/master/docs/api-v2.md
- Настройки лимитов: https://github.com/engineer-man/piston/blob/master/docs/configuration.md
- WireGuard: https://www.wireguard.com/quickstart/
- Docker firewall: https://docs.docker.com/engine/network/packet-filtering-firewalls/

Проверены синтаксис PHP/Bash/JS, структура YAML и конфигурация Nginx (с заменой имени upstream для локального теста). В среде подготовки отсутствует Docker Engine и две VM, поэтому реальные cgroups, загрузка runtime, правила firewall, WireGuard, end-to-end автопроверка и автозапуск пока не подтверждены. Добавлен Laravel-тест режима удалённого Piston с подменённым HTTP, его нужно выполнить в своём окружении. Не интерпретировать статическую проверку как доказательство безопасной эксплуатации.
