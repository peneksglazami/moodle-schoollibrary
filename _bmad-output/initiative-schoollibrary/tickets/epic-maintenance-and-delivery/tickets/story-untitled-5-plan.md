---
title: 'Комплект сдачи и инструкция'
type: feature
ticket: 5
created: '2026-12-03'
status: done
baseline_revision: '73d0ae99d2e07471b8697f9b7969ceacbc63945d'
route: full
route_source: auto
risk: medium
review: quick
review_source: pinned
lenses_ran: [quick]
review_loop_iteration: 0
context: ['AGENTS.md']
---

<frozen-after-approval reason="human-owned intent">

## Intent

Сопровождающий получает полную папку модуля, краткую установку, перечень настроек, проверенный CSV, инструкцию проверки CSV и известные ограничения из коммита выпуска. Библиотекарь может открыть список доступных журналов курса.

## Boundaries & Constraints

ZIP сохраняет единственный корень `schoollibrary/`. Ссылки из описания релиза указывают на материалы того же тега. Существующая проверка журнала и настройки продолжают работать. Приёмка кандидата проходит на чистом Moodle 4.4.1 с PHP 8.1. Публикация новой версии не нужна для локальной приёмки кандидата.

## I/O & Edge-Case Matrix

| Сценарий | Результат |
|---|---|
| Доступные активности курса | `index.php?id=<courseid>` показывает ссылки на экземпляры, доступные текущему пользователю по правилам Moodle и по праву управления выдачами. |
| Нет доступа к журналу | Список не показывает закрытые экземпляры, прямой адрес журнала сохраняет проверку права. |
| Материалы выпуска | По тегу разрешаются ссылки на комплект, ZIP соответствует всем файлам модуля, включая `index.php` и `backup/`. |
| Чистая установка | Значения настроек 14, выключено, 3. Проверенный CSV импортируется, экспорт соответствует отфильтрованному журналу. |

</frozen-after-approval>

## Code Map

- `mod/schoollibrary/view.php` и `locallib.php` используют доступ Moodle к модулю и `mod/schoollibrary:manageloans`. Добавить `index.php` со штатным `get_fast_modinfo`, `uservisible` и правом в контексте экземпляра. Использовать существующие локализованные заголовки или добавить недостающую строку в `ru` и `en`.
- `mod/schoollibrary/settings.php` содержит три настройки. Описать их имена, значения по умолчанию и известные ограничения в кратком `docs/delivery.md`, переиспользовать установку из `README.md` и проверенный комплект `docs/examples/`.
- `.github/workflows/schoollibrary.yml` строит ZIP из SHA и создаёт выпуск по тегу. Добавить ссылки на `docs/delivery.md` и пример CSV по тому же тегу в описание выпуска, сохранив проверку SHA и зависимости задач.

## Tasks & Acceptance

- [x] Реализовать индекс курса, описание комплекта и ссылки рядом с выпуском.
- [x] Собрать архив из помеченного коммита. Сверить байты и дерево, ссылки на материалы и настройки в двух локалях.
- [x] По инструкции распаковать кандидат, установить через интерфейс, добавить активность и проверить настройки, список под библиотекарем и доступ ученика. Выполнить пример CSV на том же стенде.
- [x] Записать команды, результаты и SHA. Отметить приёмку и повторно проверить очередь.

## Implementation Notes

`next epic-maintenance-and-delivery` поставил 4.5 первой в `ready_to_start`. `find 4.5` вернул пустое `unknown` и `after = [2, 3, 4, "1.8", "2.3", "3.3"]`. Истории 4.2, 4.3, 4.4, 1.8, 2.3 и 3.3 закрыты.

`index.php` проверяет вход в курс, `uservisible` и `mod/schoollibrary:manageloans` в контексте каждой активности. Список показывает ссылки на журналы. Строки выдач по-прежнему доступны только через существующую проверку прав в журнале.

## Plan Change Log

## Review Triage Log

- Исправлено. Чистая установка Moodle открывается по-английски, а шаги CSV используют русские подписи и даты. В инструкции явно указан выбор русского языка перед выполнением этих шагов.
- Исправлено. Новая строка пустого списка требует обновления языкового кеша действующего сайта. Версия модуля повышена до `2026120307`, чтобы его сбросило штатное обновление Moodle.

## Verification

### Комплект и выпуск

Основная реализация `0f60921fe5d303b0074c87a0f78be743c33839f7`. Итоговый локальный тег `v0.20261203.451` указывает на `44cf549524d69003254c2ad8e6cad6576a5cf539`. Теги кандидатов использованы локально, публикация GitHub не запускалась.

```powershell
uv run --offline test-results/story-4.5/verify_package.py v0.20261203.451
& test-results/story-4.2/actionlint/actionlint.exe .github/workflows/schoollibrary.yml
git diff --check
```

- Скрипт выполнил `git archive` с `core.autocrlf=false`, чтобы воспроизвести байты Linux-сборки GitHub Actions. Архив скачан с локального HTTP-сервера. Один корень `schoollibrary/` и все 36 файлов побайтно совпали с деревом тега, включая `index.php` и четыре файла `backup/moodle2/`. SHA-256 ZIP `cc7150af50114655e7f04fa76ad47b49150360624491c5040fea85e5b0391acb`.
- Все шесть относительных ссылок и якорей в инструкциях разрешились из дерева тега. Названия и описания всех трёх полей `settings.php` есть в `ru` и `en`. Шаг публикации с локальной подстановкой `gh` сформировал ссылки на инструкцию и CSV по `refs/tags/v0.20261203.451`. `actionlint` завершился с кодом `0`.
- Копия файлов в чистом стенде сравнена с распакованным пакетом через `diff -r`. `php -l` прошёл для 31 файла модуля.

### Приёмка на чистом стенде

Исходный образ ядра собран по инструкции установки из README. Для финальной приёмки образ повторно использован с отдельным проектом, портом `18045` и новыми томами. Сценарий работает в Chrome через интерфейс Moodle, синтетические учётные записи и ограничения доступа подготовлены штатными API Moodle.

```powershell
$env:SCHOOLLIBRARY_PACKAGE_DIR = (Resolve-Path 'test-results/story-4.5/package/schoollibrary').Path
$env:SCHOOLLIBRARY_TEST_PORT = '18045'
$stack = @('-p', 'schoollibrary-artifact-45-final', '-f', 'compose.yaml', '-f', 'docker/browser/compose.yaml', '-f', 'docker/artifact.compose.yaml', '-f', 'test-results/story-4.5/base-image.compose.yaml')
docker compose @stack up -d --no-build --wait
docker compose @stack exec -T moodle sh -ec 'test ! -e mod/schoollibrary && test -f /opt/schoollibrary-package/version.php && cp -r /opt/schoollibrary-package mod/schoollibrary'
$env:SCHOOLLIBRARY_ACCEPTANCE_MOODLE = 'schoollibrary-artifact-45-final-moodle-1'
$env:SCHOOLLIBRARY_ACCEPTANCE_PORT = '18045'
$env:SCHOOLLIBRARY_ACCEPTANCE_OUTPUT = 'test-results/story-4.5/manual/final'
uv run --offline test-results/story-4.5/manual/accept.py install
docker compose @stack exec -T -u www-data moodle php admin/cli/purge_caches.php
uv run --offline test-results/story-4.5/manual/accept.py verify
```

- Chrome 157.0.8103.81 открыл обновление базы и установил пакет `2026120307` на чистом Moodle 4.4.1 с PHP 8.1.34. На странице настроек в `ru` и `en` значения составили 14 дней, уведомления выключены, напоминание за 3 дня. В курсе `2` через интерфейс добавлена активность `cmid=5`, её пустой журнал открылся.
- Библиотекарь увидел ссылки на `cmid=2` и `cmid=5` и открыл журнал по ссылке. Скрытый `cmid=3` и `cmid=4` с запретом на управление выдачами отсутствовали в списке. Ученик увидел сообщение о пустом списке, прямой адрес журнала показал отказ Moodle.
- CSV из тега импортирован через интерфейс. Появились две строки, по одной для групп А и Б, с датой выдачи 2 декабря 2026 года, плановой датой 16 декабря и пустой датой возврата. Фильтр группы Б и поиск «Денискины рассказы» оставили одну строку. CSV-выгрузка в UTF-8 с разделителем «точка с запятой» совпала с этой строкой.
- Обе команды Chrome завершились с кодом `0`. Снимки экранов, журналы и скачанный экспорт находятся в `test-results/story-4.5/manual/final/`.
- Дополнительный `uv run --offline docker/browser/run.py` прошёл в проекте `schoollibrary-browser-66a4432d33c9`. Первый запуск остановился на временной ошибке DNS доступа к Docker Hub. Повторная попытка прошла сценарии журнала, прав и CSV и удалила свои тестовые тома. Обычный демостенд остался доступен.

После приёмки `find 4.5` вернул `status = done` и `state = done`. Повторный `next epic-maintenance-and-delivery` поставил 4.6 «Устранение замечаний по обслуживанию и поставке» первой в `ready_to_start`.
