---
title: 'Сквозная приёмка полной сборки в ru/en'
type: chore
ticket: 7
created: '2026-12-03'
status: done
baseline_revision: '25e9b8d7279798de5e5d0ff21d937225c93c5ada'
route: full
route_source: auto
risk: high
review: quick
review_source: pinned
lenses_ran: [quick]
review_loop_iteration: 0
context: ['AGENTS.md']
---

<frozen-after-approval reason="human-owned intent">

## Intent

Принять один ZIP полной сборки на Moodle 4.4.1 / PHP 8.1, Moodle 4.5.16 / PHP 8.3.36 и Moodle 5.3.1 / PHP 8.4.28. Кандидат — тег `v0.20261203.47` в `peneksglazami/moodle-schoollibrary` на коммите `25e9b8d7279798de5e5d0ff21d937225c93c5ada`. Пользователь согласовал отправку тега и публикацию выпуска с `schoollibrary.zip`.

## Boundaries & Constraints

Пакет из Actions и вложение выпуска совпадают по SHA-256. Модуль установки побайтно совпадает с деревом кандидата. Все проверки выполняются на чистых изолированных стендах с синтетическими данными. Сценарии дат и сообщений используют фиксированное время. Комплект сдачи сверяется по тому же тегу.

</frozen-after-approval>

## Code Map

- `.github/workflows/schoollibrary.yml` проверяет SHA и публикует артефакт и выпуск.
- `docker/Dockerfile`, `docker/artifact.compose.yaml`, `compose.yaml` поднимают чистое ядро и подключают распакованный пакет. Для Moodle 5.3 нужен путь `public/mod` и PostgreSQL 17 или новее.
- `docker/browser/run.py` выполняет сценарии 1.11 и CSV 2.3. Переиспользовать изоляцию, синтетическое заполнение и подмену часов.
- `docker/verify_loan_{reminders,notifications,privacy,backup}.php` повторяют сценарии 3.3, 4.3 и 4.4. Раздельные стенды для сценариев с общими исходными данными.
- `docs/delivery.md`, `docs/examples/` и файлы настроек модуля задают сверку комплекта.
- `test-results/story-4.7/schoollibrary.zip` — скачанный проверенный ZIP. `test-results/story-4.7/unpacked/schoollibrary` — сверенная распаковка. Проект `schoollibrary-artifact-47-min` на порту `18047` подготовлен из образа 4.4.1 / 8.1.34. Файлы скопированы и сверены, попытка открыть страницу установки в Chrome вернула `ERR_EMPTY_RESPONSE`.
- `test-results/story-4.{3,4,6}/manual/accept.py` — существующие экранные приёмки. Для 5.3 проверить изменения селекторов Bootstrap и корневого пути Moodle. Проверка уведомлений оставляет данные для просмотра пользователями в /message/output/popup/notifications.php. Истории 4.3 и 4.4 используют отдельные синтетические сценарии.

## Tasks & Acceptance

- [x] Сверить SHA тега и Actions, оба скачанных ZIP и шесть ссылок комплекта.
- [x] Параметризовать Docker и запуск проверок по версиям и ZIP, проверить путь модуля и версии запущенной среды на каждой паре.
- [x] На каждой паре повторить браузерные сценарии, CSV и четыре PHP-проверки.
- [x] Для каждой пары пройти в ru/en добавление активности, список и журнал, группы, операции и статусы выдач, доступ ролей, обмен CSV, настройки и четыре сообщения, Privacy API и восстановление с пользователями и без них.
- [x] Приложить журналы и снимки. При успешной матрице закрыть историю и повторить проверку очереди.

## Implementation Notes

Проверены `next epic-maintenance-and-delivery` и `find 4.7`. Все четыре зависимости (4.6, 1.11, 2.3 и 3.3) в состоянии `done`. Прочитаны протоколы 4.1–4.6. Дополнительные пары согласованы пользователем по требованиям [Moodle 4.5](https://moodledev.io/general/releases/4.5) и [Moodle 5.3](https://moodledev.io/general/releases/5.3). Согласованный тег отправлен, [запуск 47129519834](https://github.com/peneksglazami/moodle-schoollibrary/actions/runs/47129519834) начал проверку ожидаемого SHA.

## Plan Change Log

## Review Triage Log

- Средняя, исправлено. CLI на новых версиях без `--zip` передавал ожидаемые версии только Compose, и PHP-проверки внутри контейнера возвращались к минимуму 4.4.1/8.1. Переменные перенесены в базовый сервис. Сверена конфигурация 5.3.1/8.4.28 без подключения пакета.
- Высокая, запись о неполной матрице на момент проверки. После восстановления загрузок собраны образы для обеих дополнительных пар и запущены проверки. Прогоны минимальной пары использовали проверенный закешированный образ чистого ядра. Во всех случаях сверены версии среды и байты установленного модуля.

## Verification

Записать команды и результаты отдельно для трёх пар и двух локалей. Сохранять доказательства в `test-results/story-4.7/`. Любая непроверенная ячейка матрицы оставляет историю открытой.

### Кандидат и комплект

- Тег `v0.20261203.47` и завершённый с `success` запуск `47129519834` указывают на `25e9b8d7279798de5e5d0ff21d937225c93c5ada`. [Actions](https://github.com/peneksglazami/moodle-schoollibrary/actions/runs/47129519834), [артефакт 15733099121](https://github.com/peneksglazami/moodle-schoollibrary/actions/runs/47129519834/artifacts/15733099121), [выпуск 467885411](https://github.com/peneksglazami/moodle-schoollibrary/releases/tag/v0.20261203.47).
- Оба независимо скачанных `schoollibrary.zip` имеют SHA-256 `4f5cd86cb2456adab078a2bd308a9a8ae05b121bd8a2e1a0e1fd3340ad19e17b`. Команда `uv run --offline test-results/story-4.7/verify_zip.py 25e9b8d7279798de5e5d0ff21d937225c93c5ada 4f5cd86cb2456adab078a2bd308a9a8ae05b121bd8a2e1a0e1fd3340ad19e17b` подтвердила единственный корень `schoollibrary/` и побайтное совпадение всех 36 файлов с `mod/schoollibrary` кандидата. Результат в [verify-zip.log](../../../../../test-results/story-4.7/verify-zip.log).
- `uv run --offline test-results/story-4.7/verify_delivery.py` сверила SHA, теги, суммы из метаданных обоих источников, две ссылки выпуска, шесть ссылок и якорей комплекта, три названия и описания настроек в ru/en. Снимок инструкции, раздела ограничений и примера CSV взят из дерева кандидата. Результат в [verify-delivery.log](../../../../../test-results/story-4.7/verify-delivery.log).

### Чистая установка на Moodle 4.4.1 и PHP 8.1.34

- На `schoollibrary-artifact-47-min` до копирования отсутствовали папка модуля и строка в `mdl_modules`. После копирования из распаковки `diff -r /opt/schoollibrary-package mod/schoollibrary` завершилась с кодом 0. После готовности порта `18047` команда `uv run --offline test-results/story-4.6/manual/accept.py install` установила пакет из интерфейса Moodle. [Журнал](../../../../../test-results/story-4.7/min-install-retry.log), [экран установки](../../../../../test-results/story-4.7/min-ui/installed.png).
- `uv run --offline test-results/story-4.7/manual/accept.py verify` прошла. Сверены три настройки в обеих локалях, добавление активности и список доступных журналов в en, отказ ученику и CSV из комплекта в ru. Две строки импортированы при сроке по умолчанию 14 дней, одна строка экспортирована после фильтрации. [Журнал](../../../../../test-results/story-4.7/min-ui-verify.log), [ru](../../../../../test-results/story-4.7/min-ui/settings-ru.png), [en](../../../../../test-results/story-4.7/min-ui/settings-en.png), [экспорт](../../../../../test-results/story-4.7/min-ui/filtered-export.csv).
- На этом же стенде `uv run --offline test-results/story-4.7/min-ui/backup-en/accept.py` прошла этапы `setup`, `loans`, `with-users`, `without-users`. В en восстановлены два журнала в новые курсы, с двумя выдачами и без выдач. При восстановлении с пользователями группы сопоставлены с новым курсом. [С пользователями](../../../../../test-results/story-4.7/min-ui/backup-en/with-users.json), [без пользователей](../../../../../test-results/story-4.7/min-ui/backup-en/without-users.json).
- `uv run --offline test-results/story-4.7/min-ui/privacy-en/accept.py` прошла этапы `setup`, `loans`, `export`, `delete`. В en штатный запрос выгрузки вернул выдачу ученика. После удаления повторная выгрузка пуста, несвязанные выдачи сохранены. Moodle удаляет учётную запись, поэтому повтор выполнен через менеджер Privacy API с контекстами исходной выгрузки. [Экспорт](../../../../../test-results/story-4.7/min-ui/privacy-en/export.log), [удаление](../../../../../test-results/story-4.7/min-ui/privacy-en/delete.log).
- `uv run --offline test-results/story-4.7/accept_journal.py http://127.0.0.1:18047 schoollibrary-artifact-47-min-moodle-1 test-results/story-4.7/min-ui/journal-<lang> <lang>` прошла в en и ru при зафиксированном времени 2026-12-03 12:00 UTC. В Chrome добавлены активности, сверены список и открытие журнала, активные ученики двух групп и пустая группа. Сервер отклонил введённого в тестовую форму ученика другой группы. Менеджер создал, отредактировал, отфильтровал, вернул, отметил утерю и удалил выдачи. Проверены все четыре статуса, отказы ученику и учителю, образец CSV с обоими форматами дат и сроком 14 дней, отклонение ошибочного файла и совпадение фильтрованного экспорта с таблицей. [Журнал en](../../../../../test-results/story-4.7/min-ui/journal-en/retry4.log), [журнал ru](../../../../../test-results/story-4.7/min-ui/journal-ru/retry4.log), [отказ en](../../../../../test-results/story-4.7/min-ui/journal-en/wrong-group-rejected.png), [отказ ru](../../../../../test-results/story-4.7/min-ui/journal-ru/wrong-group-rejected.png).
- В ru адаптированные `min-ui/privacy-ru/accept.py` и `min-ui/backup-ru/accept.py` прошли те же этапы. В отчёте Privacy подтверждены локализованные статус и роль, повторная выгрузка пуста. Восстановление вернуло два займа с сопоставленными группами и датами при включённых пользователях и пустой журнал без них. [Privacy ru](../../../../../test-results/story-4.7/min-ui/privacy-ru/delete.log), [архив Privacy ru в браузере](../../../../../test-results/story-4.7/min-ui/privacy-ru/target-before-html.png), [восстановление ru с пользователями](../../../../../test-results/story-4.7/min-ui/backup-ru/with-users.json), [без пользователей](../../../../../test-results/story-4.7/min-ui/backup-ru/without-users.json).
- Повторная сверка установленной папки с ZIP и `php -l` для 31 файла прошли. [Журнал PHP](../../../../../test-results/story-4.7/min-php-lint.log).

### Автоматические проверки на Moodle 4.4.1 и PHP 8.1.34

Запуски `uv run --offline docker/browser/run.py --moodle 4.4.1 --zip test-results/story-4.7/schoollibrary.zip --output test-results/story-4.7/4.4.1-cached --suite <suite>` выполнены на свежих изолированных проектах с проверенным закешированным образом ядра. Во всех проектах сверялись версия среды, путь модуля и содержимое установленной папки. Отдельный запуск уведомлений завершён на сохранённом стенде штатной CLI-командой и проверкой экрана учащихся.

| Сценарий | Результат |
| --- | --- |
| `browser` | Прошли 1.11, CSV 2.3, импорт и экспорт на синтетических данных с фиксированным временем. [Журнал](../../../../../test-results/story-4.7/4.4.1-cached/schoollibrary-browser-6ed82d3809d0/run.log) |
| `reminders` | Прошёл `docker/verify_loan_reminders.php`. [Журнал](../../../../../test-results/story-4.7/4.4.1-cached/schoollibrary-reminders-0fa32bf3fd23/run.log) |
| `notifications` | Прошёл `docker/verify_loan_notifications.php`. Все четыре темы видны в интерфейсе Moodle у обоих учеников. [Журнал](../../../../../test-results/story-4.7/4.4.1-cached/schoollibrary-notifications-e203272a8d7a/notifications-verified.log), [ru](../../../../../test-results/story-4.7/4.4.1-cached/schoollibrary-notifications-e203272a8d7a/notifications-ru.png), [en](../../../../../test-results/story-4.7/4.4.1-cached/schoollibrary-notifications-e203272a8d7a/notifications-en.png) |
| `privacy` | Прошёл `docker/verify_loan_privacy.php`, включая обнаружение, выгрузку и удаление для нескольких ролей. [Журнал](../../../../../test-results/story-4.7/4.4.1-cached/schoollibrary-privacy-b3d543d81209/run.log) |
| `backup` | Прошёл `docker/verify_loan_backup.php` с пользователями, без них, с отсутствующими сопоставлениями и удалённым учеником. [Журнал](../../../../../test-results/story-4.7/4.4.1-cached/schoollibrary-backup-62e5f534f0fc/run.log), [повтор](../../../../../test-results/story-4.7/min-backup-cli-retry.log) |

### Дополнительные пары

Для каждой пары вызван тот же runner с `--moodle <версия> --zip test-results/story-4.7/schoollibrary.zip --output test-results/story-4.7/<версия>`. Compose разрешает точные профили 4.5.16 / PHP 8.3.36 / PostgreSQL 16 и 5.3.1 / PHP 8.4.28 / PostgreSQL 17 с путём `public/mod`. Прошли статические проверки Compose, Python, PHP и shell, а также `git diff --check`.

| Пара | Фактический результат | Экранная приёмка |
| --- | --- | --- |
| Moodle 4.5.16 / PHP 8.3.36 | Первая попытка BuildKit завершилась `lease does not exist: not found`, повтор получил DNS-ошибку `auth.docker.io`. Архив Moodle докачан, официальный SHA-256 `44b77196f6a7a73ad15a329d5669a7fbd9624b6b58b132e4e69ffebc7dcc2031` совпал. Сборка с локальным архивом захватила неполный языковой ZIP. После замены слоя с языковым пакетом образ чистого ядра запустился. ZIP модуля установлен через администрирование, прошли браузерные и четыре PHP-проверки. [Установка](../../../../../test-results/story-4.7/4.5.16/manual-install.log), [браузер и CSV](../../../../../test-results/story-4.7/4.5.16/schoollibrary-browser-af4c71e49dbd/run.log), [PHP](../../../../../test-results/story-4.7/4.5.16/php-suites-retry.log) | Экранные сценарии ru/en выполнены. |
| Moodle 5.3.1 / PHP 8.4.28 | Архив Moodle сверён с официальным SHA-256 `820ee2bcd89acc6b91df255b2010bbbab108f29952ab78895a79c4feabf541e7`. Образ собран из проверенного архива и закешированного PHP 8.4.28. В чистых проектах Moodle 5.3.1 (Build 20261112) / PHP 8.4.28 / PostgreSQL 17 пакет установлен в `public/mod/schoollibrary`, файлы совпали с ZIP. Автоматические браузерные и четыре PHP-проверки прошли. [Сборка](../../../../../test-results/story-4.7/5.3.1/build-local.log), [браузер и CSV](../../../../../test-results/story-4.7/5.3.1/schoollibrary-browser-48a7b3156cb9/run.log), [PHP](../../../../../test-results/story-4.7/5.3.1/php-suites.log) | Экранные сценарии ru/en выполнены. |

Runner принимает локальный каталог через `--downloads`. Для этих прогонов использованы `moodle-4.5.16.tgz`, `moodle-5.3.1.tgz` и языковые пакеты `ru-4.5.zip`, `ru-5.3.zip`. Контрольные суммы ядра проверены на этапе Docker-сборки. Локальная обёртка `test-results/story-4.7/run-built-runtime.py` передавала готовый образ ядра в тот же runner. Журналы PHP содержат команды `--suite reminders`, `notifications`, `privacy`, `backup` и коды завершения. Каждый сценарий запускался со свежими томами.

#### Экранные сценарии Moodle 5.3.1

- Пакет появился на экране проверки плагинов и установился через администрирование с версией `2026120307`. Первый селектор теста ожидал надпись раньше, чем интерфейс её отобразил. HTML зафиксировал `Success`, версия подтверждена БД, настройки сохранены штатной кнопкой. [Экран результата](../../../../../test-results/story-4.7/5.3.1/manual/install-last-0.png), [сохранение](../../../../../test-results/story-4.7/5.3.1/manual-save-defaults.log), [настройки en](../../../../../test-results/story-4.7/5.3.1/manual/settings-en.png), [настройки ru](../../../../../test-results/story-4.7/5.3.1/manual/settings-ru.png).
- `uv run --offline test-results/story-4.7/accept_journal.py http://127.0.0.1:18531 schoollibrary-artifact-47-53-moodle-1 test-results/story-4.7/5.3.1/manual/journal-<lang> <lang>` прошла обе локали. Проверены добавление через меню Moodle 5.3, список ролей, пустая группа и серверный отказ другой группе, управление выдачами, все статусы, поиск и фильтры и оба формата дат в CSV. [en](../../../../../test-results/story-4.7/5.3.1/manual/journal-en/retry2.log), [ru](../../../../../test-results/story-4.7/5.3.1/manual/journal-ru/retry2.log).
- PHP-проверка уведомлений подтвердила тексты и содержимое. В интерфейсе учащихся присутствовали четыре темы. [en](../../../../../test-results/story-4.7/5.3.1/schoollibrary-notifications-04aea17baabe/notifications-en.png), [ru](../../../../../test-results/story-4.7/5.3.1/schoollibrary-notifications-04aea17baabe/notifications-ru.png).
- Адаптированные `manual/privacy-<lang>/accept.py` и `manual/backup-<lang>/accept.py` выполнены в en и ru. Штатная выгрузка показала данные и подписи, удаление сохранило несвязанных учеников и выдачи, повторная выгрузка удалённого ученика пуста. Для образцов с пользователями и без них восстановлены журналы с двумя и нулём записей. [Privacy en](../../../../../test-results/story-4.7/5.3.1/manual/privacy-en/delete-final2.log), [Privacy ru](../../../../../test-results/story-4.7/5.3.1/manual/privacy-ru/delete-retry.log), [Backup en](../../../../../test-results/story-4.7/5.3.1/manual/backup-en/with-users.json), [Backup ru](../../../../../test-results/story-4.7/5.3.1/manual/backup-ru/with-users.json).

#### Экранные сценарии Moodle 4.5.16

- На Moodle 4.5.16 (Build 20261112) / PHP 8.3.36 / PostgreSQL 16 файл `accept45.py` установил пакет через администрирование. Сверены значения 14 / выключено / 3 и подписи в обеих локалях. [Установка](../../../../../test-results/story-4.7/4.5.16/manual-install.log), [настройки en](../../../../../test-results/story-4.7/4.5.16/manual/settings-en.png), [настройки ru](../../../../../test-results/story-4.7/4.5.16/manual/settings-ru.png).
- Команда `uv run --offline test-results/story-4.7/accept_journal.py http://127.0.0.1:18451 schoollibrary-artifact-47-45-moodle-1 test-results/story-4.7/4.5.16/manual/journal-<lang> <lang>` прошла en и ru с фиксированным временем. Проверены список и открытие журнала, группы и активные ученики, сохранение, изменение, статусы, поиск и фильтры, роли, возврат, утеря и удаление. CSV с обоими форматами дат импортирован, ошибка показана, фильтрованный экспорт совпал с таблицей. [Журнал en](../../../../../test-results/story-4.7/4.5.16/manual/journal-en/retry.log), [журнал ru](../../../../../test-results/story-4.7/4.5.16/manual/journal-ru/retry.log).
- PHP-проверка сверила тексты четырёх сообщений. В окне уведомлений учащихся видны четыре темы. [en](../../../../../test-results/story-4.7/4.5.16/schoollibrary-notifications-6d16c7be98e6/notifications-en.png), [ru](../../../../../test-results/story-4.7/4.5.16/schoollibrary-notifications-6d16c7be98e6/notifications-ru.png).
- `manual/backup-<lang>/accept.py` прошла `setup`, `loans`, `with-users` и `without-users` в en и ru. Восстановлены два журнала в каждой локали, с двумя выдачами и пустой. [en с пользователями](../../../../../test-results/story-4.7/4.5.16/manual/backup-en/with-users.json), [en без пользователей](../../../../../test-results/story-4.7/4.5.16/manual/backup-en/without-users.json), [ru с пользователями](../../../../../test-results/story-4.7/4.5.16/manual/backup-ru/with-users.json), [ru без пользователей](../../../../../test-results/story-4.7/4.5.16/manual/backup-ru/without-users.json).
- `manual/privacy-<lang>/accept.py` прошла `setup`, `loans`, `export`, `delete` в обеих локалях. Сверены локализованные выгрузки, удаление и сохранность контрольных данных. [Экспорт en](../../../../../test-results/story-4.7/4.5.16/manual/privacy-en/export-retry.log), [удаление en](../../../../../test-results/story-4.7/4.5.16/manual/privacy-en/delete-retry.log), [экспорт ru](../../../../../test-results/story-4.7/4.5.16/manual/privacy-ru/export.log), [удаление ru](../../../../../test-results/story-4.7/4.5.16/manual/privacy-ru/delete.log).

### Ограничения комплекта и среды

- Из комплекта того же тега подтверждены атомарность импорта и возможность повторно добавить те же книги, отсутствие уведомления при импорте CSV и пропуск при восстановлении без сопоставления группы либо ученика. Для плановых напоминаний и просрочек требуется cron Moodle.
- После штатного удаления данных Moodle закрывает доступ к учётной записи ученика. Повторная проверка выгрузки выполнялась менеджером Privacy API для контекстов исходного экспорта.
- Сетевые ошибки и неполная загрузка русского языкового пакета потребовали повторной сборки. Проверки во всех проектах использовали полную проверенную копию ZIP кандидата. Для Moodle 5.3 модуль размещён в `public/mod`.

### Закрытие истории

После выполнения автоматических и экранных сценариев на всей матрице `find 4.7` вернул `status = done` и `state = done`. Повторный `next epic-maintenance-and-delivery` показал пустые очереди, включая `ready_to_start`, `in_progress` и `blocked`. Обычный демостенд на порту 8080 ответил HTTP 200 после проверок.
