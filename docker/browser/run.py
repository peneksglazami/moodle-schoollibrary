# /// script
# requires-python = ">=3.11"
# dependencies = ["playwright==1.59.0"]
# ///
"""Run the loan register and CSV exchange UI tests against a fresh local Compose stack."""

import csv
import io
import json
import os
import socket
import subprocess
import sys
import traceback
from datetime import datetime
from functools import partial
from pathlib import Path
from typing import Callable, TextIO
from urllib.parse import urlencode
from uuid import uuid4

from playwright.sync_api import Browser, Page, expect, sync_playwright

PASSWORD = "DemoLibrary1!"
BOOK = "Браузерный тест — выдача и возврат"
DEMO_BOOKS = {
    "Alice in Wonderland",
    "The Secret Garden",
    "The Wonderful Wizard of Oz",
    "Treasure Island",
}
Reporter = Callable[[str], None]
Scenario = Callable[[Page, str, Reporter], None]
Query = Callable[[str], str]
SetClock = Callable[[int], None]
CSV_EXAMPLE = Path("docs/examples/schoollibrary-loans.csv")
IMPORT_RU = "Импортировать выдачи из CSV"
IMPORT_EN = "Import loans from CSV"
EXPORT_RU = "Экспортировать выдачи в CSV"
EXPORT_EN = "Export loans to CSV"
EXPORT_HEADERS_RU = [
    "Группа", "Ученик", "Название книги", "Дата выдачи", "Плановая дата возврата",
    "Фактическая дата возврата", "Статус", "Комментарий",
]
EXPORT_HEADERS_EN = [
    "Group", "Student", "Book title", "Loan date", "Due date",
    "Actual return date", "Status", "Comment",
]
EXPORT_SEARCH = "ЭкСпОрТ & CSV"
EXPORT_TITLE = 'Экспорт & CSV; "том \\"\r\nна русском'
EXPORT_COMMENT = 'Кириллица; "кавычки \\"\r\nследующая строка'
EXPORT_FORMULA_TITLE = "=1+1; Экспорт & CSV"
EXPORT_FORMULA_COMMENT = " \t＋1"
EXPORT_CLOSE_TITLES = ["Экспорт & CSV возвращена", "Экспорт & CSV утеряна"]
CSV_ACCEPTANCE_TIME = int(datetime.fromisoformat("2026-12-03T12:00:00+00:00").timestamp())
EXPORT_CUTOFF = int(datetime.fromisoformat("2026-07-25T00:00:00+09:00").timestamp())
CLOCK_FILE = "/opt/schoollibrary/browser-clock-timestamp"
EXPORT_CLOCK_BOOTSTRAP = rf"""
if (in_array($_SERVER['SCRIPT_FILENAME'] ?? '', [
    "$CFG->dirroot/mod/schoollibrary/view.php",
    "$CFG->dirroot/mod/schoollibrary/export.php",
], true) && is_file('{CLOCK_FILE}')) {{
    $timestamp = (int)file_get_contents('{CLOCK_FILE}');
    \core\di::set(\core\clock::class, new class($timestamp) implements \core\clock {{
        public function __construct(private int $timestamp) {{
        }}

        public function now(): DateTimeImmutable {{
            return new DateTimeImmutable('@' . $this->time());
        }}

        public function time(): int {{
            return $this->timestamp;
        }}
    }});
}}
"""
RESTRICTED_REGISTER = r"""<?php
define('CLI_SCRIPT', true);
require 'config.php';
require "$CFG->dirroot/course/lib.php";
require "$CFG->dirroot/course/modlib.php";
\core\session\manager::set_user(get_admin());
$course = get_course((int)get_config('mod_schoollibrary', 'democourseid'));
$activity = add_moduleinfo((object)[
    'modulename' => 'schoollibrary',
    'module' => $DB->get_field('modules', 'id', ['name' => 'schoollibrary'], MUST_EXIST),
    'name' => 'Restricted CSV register',
    'intro' => '',
    'introformat' => FORMAT_HTML,
    'section' => 0,
    'visible' => 1,
], $course);
$context = context_module::instance($activity->coursemodule);
$roleid = $DB->get_field('role', 'id', ['shortname' => 'schoollibrary_librarian'], MUST_EXIST);
assign_capability('mod/schoollibrary:manageloans', CAP_PROHIBIT, $roleid, $context->id);
echo $activity->coursemodule;
"""


def login(page: Page, root: str, username: str) -> None:
    page.goto(f"{root}/login/index.php")
    page.locator("#username").fill(username)
    # Moodle rebuilds the password input when it adds the visibility toggle.
    page.locator(".toggle-sensitive-wrapper #password").fill(PASSWORD)
    page.locator("#loginbtn").click()
    expect(page.locator("#user-menu-toggle")).to_be_visible()


def select_group(page: Page, name: str) -> None:
    group = page.locator('select[name="groupid"]')
    # Moodle loads the form's navigation handler through AMD.
    page.wait_for_function("() => window.requirejs?.defined('core/custom_interaction_events')")
    group.focus()
    with page.expect_navigation(wait_until="domcontentloaded"):
        group.select_option(label=name)


def librarian_scenarios(page: Page, journal: str, report: Reporter) -> None:
    page.goto(journal)
    table = page.locator("table.generaltable")
    expect(table.locator("tbody tr")).to_have_count(4)
    books = set(table.locator("tbody tr td:nth-child(3)").all_inner_texts())
    if books != DEMO_BOOKS:
        raise AssertionError(f"Unexpected initial books: {books}")
    report("OK: четыре исходные синтетические выдачи")

    page.get_by_role("button", name="Новая выдача", exact=True).click()
    students = page.locator('select[name="studentid"]')
    for group, student in [("Группа А", "Demo Student A"), ("Группа Б", "Demo Student B")]:
        select_group(page, group)
        expect(students.locator('option:not([value=""])')).to_have_text([student])

    select_group(page, "Группа В")
    expect(students).to_have_count(0)
    notice = page.locator(".alert-info").filter(has_text="В этой группе нет активных учеников.")
    expect(notice).to_be_visible()
    report("OK: списки групп А и Б, пояснение для группы В")

    select_group(page, "Группа А")
    students.select_option(label="Demo Student A")
    form = page.locator("#schoollibrary-loan-form")
    form.locator('[name="booktitle"]').fill(BOOK)
    form.locator('[name="issuedate"]').fill("2026-02-02")
    form.locator('[name="duedate"]').fill("2026-02-04")
    form.get_by_role("button", name="Сохранить", exact=False).click()
    expect(page).to_have_url(journal)
    row = table.get_by_role("row").filter(has=page.get_by_role("cell", name=BOOK, exact=True))
    for value in (BOOK, "Demo Student A", "Группа А"):
        expect(row.get_by_role("cell", name=value, exact=True)).to_be_visible()
    expect(table.locator("tbody tr")).to_have_count(5)
    report("OK: новая выдача видна в журнале")

    row.get_by_role("link", name="Вернуть книгу", exact=True).click()
    form = page.locator("#schoollibrary-loan-status-form")
    form.locator('[name="returndate"]').fill("2026-02-03")
    form.get_by_role("button", name="Вернуть книгу", exact=True).click()
    expect(page).to_have_url(journal)
    expect(row.get_by_role("cell", name="Возвращена", exact=True)).to_be_visible()
    headers = table.get_by_role("columnheader").all_inner_texts()
    return_column = headers.index("Фактическая дата возврата")
    expect(row.get_by_role("cell").nth(return_column)).to_have_text("3 февраля 2026")
    expect(row.get_by_role("link", name="Вернуть книгу", exact=True)).to_have_count(0)
    report("OK: выдача возвращена, фактическая дата 3 февраля 2026")


def student_scenario(page: Page, journal: str, report: Reporter) -> None:
    page.goto(journal)
    expect(page).to_have_url(journal)
    expect(page.locator('[data-rel="fatalerror"]')).to_contain_text("нет прав делать это")
    expect(page.locator('[data-rel="fatalerror"]')).to_contain_text("Управлять выдачами книг")
    expect(page.locator("table.generaltable")).to_have_count(0)
    report("OK: ученик получил отказ по прямому URL")


def import_url(journal: str) -> str:
    return journal.replace("/view.php?", "/import.php?")


def select_csv(page: Page, content: str | bytes | Path, button: str) -> None:
    page.locator('input[name="csvfilechoose"]').click()
    picker = page.locator(".file-picker.fp-generallayout")
    # Moodle may reopen the upload repository automatically. Selecting it again would replace the file input.
    expect(picker).to_be_visible()
    expect(picker.locator(".fp-content-loading")).to_have_count(0)
    file_input = picker.locator('input[type="file"]')
    if not file_input.is_visible():
        upload_link = "Upload a file" if button == IMPORT_EN else "Загрузить файл"
        picker.get_by_role("link", name=upload_link, exact=True).click()
    if isinstance(content, Path):
        file_input.set_input_files(content)
    else:
        file_input.set_input_files({
            "name": f"loans-{uuid4().hex[:8]}.csv",
            "mimeType": "text/csv",
            "buffer": content.encode() if isinstance(content, str) else content,
        })
    picker.locator(".fp-upload-btn").click()
    expect(picker).to_be_hidden()


def upload_csv(page: Page, content: str | bytes | Path, button: str = IMPORT_RU) -> None:
    select_csv(page, content, button)
    page.get_by_role("button", name=button, exact=True).click()


def import_state(query: Query) -> str:
    return query("""
        SELECT json_build_array(
            (SELECT json_agg(l ORDER BY id) FROM mdl_schoollibrary_loan l),
            (SELECT json_agg(e ORDER BY id) FROM mdl_logstore_standard_log e
              WHERE e.component = 'mod_schoollibrary' AND e.target = 'loan' AND e.action = 'created')
        )
    """)


def imported_loans(query: Query, cmid: str, author: str) -> list:
    if not cmid.isdecimal() or author not in {"demo_librarian", "demo_manager"}:
        raise ValueError("Expected the test module ID and a demo staff account")
    return json.loads(query(rf"""
        SELECT COALESCE(json_agg(json_build_array(
            g.name, s.username, l.booktitle,
            (to_timestamp(l.issuedate) AT TIME ZONE tz.value)::date,
            (to_timestamp(l.duedate) AT TIME ZONE tz.value)::date,
            l.comment, l.status, l.returndate, l.returnedby
        ) ORDER BY l.id), '[]'::json)
          FROM mdl_schoollibrary_loan l
          JOIN mdl_user s ON s.id = l.studentid
          JOIN mdl_user issuer ON issuer.id = l.issuedby
          JOIN mdl_groups g ON g.id = l.groupid
          JOIN mdl_course_modules cm ON cm.id = {cmid} AND cm.instance = l.schoollibraryid AND cm.course = g.courseid
          JOIN mdl_logstore_standard_log e ON e.objectid = l.id AND e.contextinstanceid = cm.id
                AND e.relateduserid = l.studentid AND e.userid = issuer.id
                AND e.eventname = '\mod_schoollibrary\event\loan_created' AND e.objecttable = 'schoollibrary_loan'
          JOIN mdl_config tz ON tz.name = 'timezone'
         WHERE issuer.username = '{author}' AND e.other::jsonb ->> 'source' = 'csv'
    """))


def csv_librarian_scenarios(page: Page, journal: str, report: Reporter, *, query: Query) -> None:
    initial = import_state(query)
    url = import_url(journal)
    csv = CSV_EXAMPLE.read_text(encoding="utf-8")
    header, first, _ = csv.splitlines()

    page.goto(journal)
    page.get_by_role("button", name=IMPORT_RU, exact=True).click()
    expect(page).to_have_url(url)
    select_csv(page, csv, IMPORT_RU)
    draft = int(page.locator('input[name="csvfile"]').input_value())
    # Keep the draft contents small. Its stored size models a permitted upload larger than PHP's 128 MiB limit.
    draft_file = f"component = 'user' AND filearea = 'draft' AND itemid = {draft} AND filename <> '.'"
    query(f"UPDATE mdl_files SET filesize = {150 * 1024 * 1024} WHERE {draft_file}")
    try:
        page.get_by_role("button", name=IMPORT_RU, exact=True).click()
        expect(page.get_by_role("alert").filter(has_text="Серверу не хватает памяти для обработки этого CSV.")).to_be_visible()
        assert import_state(query) == initial, "An over-budget CSV changed the loan register or creation events"
    finally:
        query(f"UPDATE mdl_files SET filesize = {len(csv.encode())} WHERE {draft_file}")
    report("OK: файл больше лимита памяти PHP отклоняется до импорта")

    for invalid, message in [
        (first + "\n", "Проверьте заголовок CSV."),
        (f'{header}\nГруппа А;demo_student_a@example.test;"незакрытое поле\n', "начинается на строке 2"),
        (f"{header}\n{first};лишнее\n", "начинается на строке 2"),
        (header.encode() + b"\n\xff", "Загрузите текстовый файл в кодировке UTF-8."),
    ]:
        upload_csv(page, invalid)
        expect(page.get_by_role("alert").filter(has_text=message)).to_be_visible()
        assert import_state(query) == initial, "Invalid CSV changed the loan register or creation events"
    report("OK: ошибки заголовка, кавычек, числа полей и кодировки не меняют журнал или события")

    upload_csv(page, "\n".join([
        header,
        first,
        "Группа А;demo_student_a@example.test;Неверная дата;31.02.2026;;",
        "группа А;demo_student_a@example.test;Неверная группа;2026-12-02;;",
        "Группа А;unknown@example.test;Неизвестный email;2026-12-02;;",
        "Группа В;demo_student_suspended@example.test;Неактивный ученик;2026-12-02;;",
        "Группа А;demo_student_b@example.test;Чужая группа;2026-12-02;;",
        "Группа А;demo_student_a@example.test;;2026-12-02;2026-12-01;",
        "Группа А;admin@example.test;Аккаунт вне курса;2026-12-02;;",
    ]))
    errors = page.get_by_role("alert").filter(has_text="Исправьте ошибки и загрузите файл снова.")
    expect(errors.locator("li")).to_have_text([
        "Строка 3, поле issued_on. Укажите корректную дату выдачи.",
        "Строка 4, поле group. В этом курсе нет группы с таким точным названием.",
        "Строка 5, поле student_email. В этом курсе нет зачисленного пользователя с таким email.",
        "Строка 6, поле student_email. Выберите активного ученика из выбранной группы.",
        "Строка 7, поле student_email. Выберите активного ученика из выбранной группы.",
        "Строка 8, поле book. Укажите название книги.",
        "Строка 8, поле due_on. Плановая дата возврата должна совпадать с датой выдачи или быть позже.",
        "Строка 9, поле student_email. В этом курсе нет зачисленного пользователя с таким email.",
    ])
    assert import_state(query) == initial, "A valid row in a mixed CSV reached the database"

    query("""
        INSERT INTO mdl_groups_members (groupid, userid, timeadded, component, itemid)
        SELECT g.id, u.id, 0, 'mod_schoollibrary', 0
          FROM mdl_groups g CROSS JOIN mdl_user u
         WHERE g.idnumber = 'schoollibrary-a' AND u.username = 'demo_student_b';
        UPDATE mdl_user SET email = 'demo_student_a@example.test' WHERE username = 'demo_student_b';
    """)
    try:
        upload_csv(page, csv)
        expect(errors.locator("li").first).to_have_text(
            "Строка 2, поле student_email. Этот email указан у нескольких активных учеников выбранной группы."
        )
        assert import_state(query) == initial, "Ambiguous student email changed the register or creation events"
    finally:
        query("""
            DELETE FROM mdl_groups_members WHERE component = 'mod_schoollibrary';
            UPDATE mdl_user SET email = 'demo_student_b@example.test' WHERE username = 'demo_student_b';
        """)
    report("OK: отчёт перечисляет строки, поля и причины, включая неоднозначный email")

    upload_csv(page, CSV_EXAMPLE)
    expect(page).to_have_url(journal)
    expect(page.get_by_role("alert").filter(has_text="Количество импортированных выдач — 2.")).to_be_visible()
    for group, book in (("Группа А", "Остров сокровищ; часть 1"), ("Группа Б", "Денискины рассказы")):
        row = page.get_by_role("row").filter(has=page.get_by_role("cell", name=book, exact=True))
        expect(row.get_by_role("cell", name=group, exact=True)).to_be_visible()
    cmid = journal.rsplit("=", 1)[1]
    assert imported_loans(query, cmid, "demo_librarian") == [
        ["Группа А", "demo_student_a", "Остров сокровищ; часть 1",
         "2026-12-02", "2026-12-16", "Перенос из журнала", "active", None, None],
        ["Группа Б", "demo_student_b", "Денискины рассказы",
         "2026-12-02", "2026-12-11", None, "active", None, None],
    ]
    report(f"OK: {CSV_EXAMPLE}, две открытые выдачи, настроенный срок, автор и события source=csv")

    filters = page.locator("#schoollibrary-loan-filters")
    filters.locator('select[name="groupid"]').select_option(label="Группа Б")
    filters.locator('input[name="search"]').fill("Денискины рассказы")
    filters.get_by_role("button", name="Применить фильтры", exact=True).click()
    records = export_matches_table(page, EXPORT_RU, EXPORT_HEADERS_RU)
    assert len(records) == 1, records
    group, student, book, issued, due, returned, status, comment = records[0]
    assert [group, student, book, issued, due, returned, comment] == [
        "Группа Б", "Demo Student B", "Денискины рассказы", "2 декабря 2026", "11 декабря 2026", "", "",
    ], records
    assert status == "Активна", records
    report(f"OK: экспорт одной импортированной выдачи совпадает с журналом: {book}, {issued}, {due}, {status}")


def csv_manager_scenario(page: Page, journal: str, report: Reporter, *, query: Query) -> None:
    url = import_url(journal)
    page.goto(f"{journal}&lang=en")
    page.get_by_role("button", name=IMPORT_EN, exact=True).click()
    expect(page).to_have_url(url)

    before = import_state(query)
    form = page.locator("form.mform")
    token = form.locator('input[name="sesskey"]')
    token.evaluate("(input) => input.value = 'invalid'")
    form.evaluate("(form) => form.submit()")
    expect(page.locator('[data-rel="fatalerror"]')).to_contain_text("session")
    assert import_state(query) == before, "An invalid session key changed the register or creation events"
    page.goto(url)

    csv = (
        "\ufeffstudent_email;issued_on;group;book\r\n"
        'DEMO_STUDENT_A@example.test;02.12.2026;Группа А;"CSV ""quote""\r\nsecond line"\r\n'
        "demo_student_b@example.test;2026-12-02;Группа Б;CSV temporarily rejected\r\n"
    )
    query("""
        ALTER TABLE mdl_schoollibrary_loan ADD CONSTRAINT browser_reject_second_csv_loan
        CHECK (booktitle <> 'CSV temporarily rejected')
    """)
    try:
        upload_csv(page, csv, IMPORT_EN)
        expect(page.get_by_role("alert").filter(has_text="The import failed while saving.")).to_be_visible()
        assert import_state(query) == before, "The database rejected the second loan without rolling back the whole batch"
    finally:
        query("ALTER TABLE mdl_schoollibrary_loan DROP CONSTRAINT browser_reject_second_csv_loan")

    upload_csv(page, csv.replace("CSV temporarily rejected", "CSV corrected"), IMPORT_EN)
    expect(page).to_have_url(journal)
    expect(page.get_by_role("alert").filter(has_text="Loans imported (2).")).to_be_visible()
    cmid = journal.rsplit("=", 1)[1]
    expected = [
        ["Группа А", "demo_student_a", 'CSV "quote"\r\nsecond line',
         "2026-12-02", "2026-12-11", None, "active", None, None],
        ["Группа Б", "demo_student_b", "CSV corrected", "2026-12-02", "2026-12-11", None, "active", None, None],
    ]
    assert imported_loans(query, cmid, "demo_manager") == expected
    report("OK: английский отчёт менеджера, защита sesskey, откат второй вставки и повторная загрузка")

    row = page.get_by_role("row").filter(has_text='CSV "quote"')
    row.get_by_role("link", name="Edit loan").click()
    edit = page.locator("#schoollibrary-loan-form")
    expect(edit.locator('textarea[name="booktitle"]')).to_have_value('CSV "quote"\nsecond line')
    edit.locator('input[name="duedate"]').fill("2026-12-12")
    edit.get_by_role("button", name="Save changes").click()
    expect(page).to_have_url(journal)
    expected[0][4] = "2026-12-12"
    assert imported_loans(query, cmid, "demo_manager") == expected
    report("OK: изменение срока сохраняет исходные переносы строк в названии")


def csv_denied(page: Page, journal: str, report: Reporter, *, query: Query, destination: str | None = None) -> None:
    url = destination or import_url(journal)
    before = import_state(query)
    sesskey = page.evaluate("M.cfg.sesskey")
    page.goto(url)
    expect(page.locator('[data-rel="fatalerror"]')).to_contain_text("Управлять выдачами книг")
    post = page.request.post(url, form={"sesskey": sesskey, "csvfile": "123456789"})
    assert "Управлять выдачами книг" in post.text(), "The direct POST did not check import capability"
    assert import_state(query) == before, "A denied request changed the register or creation events"
    report("OK: запрещённый импорт отклоняет прямые GET и POST")


def export_fixtures(query: Query, cmid: str, restricted_cmid: str) -> None:
    query(f"""
        UPDATE mdl_user SET timezone = 'America/Los_Angeles'
        WHERE username IN ('demo_librarian', 'demo_manager');
        INSERT INTO mdl_schoollibrary_loan
            (schoollibraryid, groupid, studentid, booktitle, issuedate, duedate, returndate, returnedby,
             status, comment, issuedby)
        SELECT cm.instance, g.id, student.id, fixture.title,
               EXTRACT(EPOCH FROM TIMESTAMPTZ '2026-07-20 00:00:00 Asia/Tokyo'),
               EXTRACT(EPOCH FROM TIMESTAMPTZ '2026-07-24 00:00:00 Asia/Tokyo'),
               CASE WHEN fixture.status = 'returned'
                    THEN EXTRACT(EPOCH FROM TIMESTAMPTZ '2026-07-24 00:00:00 Asia/Tokyo') END,
               CASE WHEN fixture.status = 'returned' THEN librarian.id END,
               fixture.status, fixture.comment, librarian.id
          FROM (VALUES
                   (1, {cmid}, 'a', $csv${EXPORT_TITLE}$csv$, $csv${EXPORT_COMMENT}$csv$, 'active'),
                   (2, {cmid}, 'a', $csv${EXPORT_FORMULA_TITLE}$csv$, $csv${EXPORT_FORMULA_COMMENT}$csv$, 'active'),
                   (3, {cmid}, 'a', '{EXPORT_CLOSE_TITLES[0]}', NULL, 'returned'),
                   (4, {cmid}, 'a', '{EXPORT_CLOSE_TITLES[1]}', NULL, 'lost'),
                   (5, {cmid}, 'b', 'Экспорт & CSV другая группа', NULL, 'active'),
                   (6, {cmid}, 'a', 'Книга вне поиска', NULL, 'active'),
                   (7, {restricted_cmid}, 'a', 'Экспорт & CSV другой экземпляр', NULL, 'active')
               ) AS fixture(position, cmid, groupkey, title, comment, status)
          JOIN mdl_course_modules cm ON cm.id = fixture.cmid
          JOIN mdl_groups g ON g.courseid = cm.course AND g.idnumber = 'schoollibrary-' || fixture.groupkey
          JOIN mdl_user student ON student.username = 'demo_student_' || fixture.groupkey
          CROSS JOIN mdl_user librarian
         WHERE librarian.username = 'demo_librarian'
         ORDER BY fixture.position;
    """)


def parse_export(content: bytes, headers: list[str]) -> list[list[str]]:
    records = list(csv.reader(io.StringIO(content.decode("utf-8"), newline=""), delimiter=";", strict=True))
    assert records[0] == headers, records[0]
    assert all(len(row) == 8 for row in records), records
    return records[1:]


def export_matches_table(page: Page, label: str, headers: list[str]) -> list[list[str]]:
    with page.expect_download() as downloaded:
        page.get_by_role("link", name=label, exact=True).click()
    download = downloaded.value
    assert download.suggested_filename == "schoollibrary-loans.csv", download.suggested_filename
    records = parse_export(download.path().read_bytes(), headers)
    table = page.locator("table.generaltable tbody tr").evaluate_all(
        "(rows) => rows.map(row => Array.from(row.cells, cell => cell.textContent))"
    )
    from_csv = []
    for group, student, book, issued, due, returned, status, _ in records:
        if book == "'" + EXPORT_FORMULA_TITLE:
            book = EXPORT_FORMULA_TITLE
        from_csv.append([student, group, book.replace("\r\n", "\n"), issued, due, returned, status])
    assert from_csv == [row[:7] for row in table], (from_csv, table)
    return records


def export_librarian_scenarios(page: Page, journal: str, report: Reporter, *, set_clock: SetClock) -> None:
    set_clock(EXPORT_CUTOFF - 1)
    page.goto(journal)
    filters = page.locator("#schoollibrary-loan-filters")
    groupid = filters.locator('select[name="groupid"]').select_option(label="Группа А")[0]
    filters.locator('select[name="status"]').select_option("active")
    search = filters.locator('input[name="search"]')
    search.fill(EXPORT_SEARCH)
    filters.get_by_role("button", name="Применить фильтры", exact=True).click()
    # The download uses the filters applied to the displayed list even if the form has unsaved edits.
    search.fill("Несохранённый поиск")
    records = export_matches_table(page, EXPORT_RU, EXPORT_HEADERS_RU)
    assert records == [
        ["Группа А", "Demo Student A", EXPORT_TITLE, "20 июля 2026", "24 июля 2026", "", "Активна", EXPORT_COMMENT],
        ["Группа А", "Demo Student A", "'" + EXPORT_FORMULA_TITLE, "20 июля 2026", "24 июля 2026", "",
         "Активна", "'" + EXPORT_FORMULA_COMMENT],
    ], records
    report("OK: CSV совпадает с текущей таблицей, восемь полей, кавычки, переносы и защита от формул")

    search.fill("DEMO STUDENT A")
    filters.get_by_role("button", name="Применить фильтры", exact=True).click()
    records = export_matches_table(page, EXPORT_RU, EXPORT_HEADERS_RU)
    assert EXPORT_TITLE in [row[2] for row in records], records
    assert all((row[0], row[1], row[6]) == ("Группа А", "Demo Student A", "Активна") for row in records), records
    search.fill("DEMO STUDENT B")
    filters.get_by_role("button", name="Применить фильтры", exact=True).click()
    assert not export_matches_table(page, EXPORT_RU, EXPORT_HEADERS_RU)
    report("OK: библиотекарь скачивает CSV с совместными фильтрами группы, статуса и поиска по ученику")

    for offset in (-1, 0, 1):
        set_clock(EXPORT_CUTOFF + offset)
        open_status = "Активна" if offset < 0 else "Просрочена"
        open_entries = [(EXPORT_TITLE, open_status), ("'" + EXPORT_FORMULA_TITLE, open_status)]
        closed_entries = list(zip(EXPORT_CLOSE_TITLES, ["Возвращена", "Утеряна"]))
        for status, entries in [
            ("", open_entries + closed_entries),
            ("active", open_entries if offset < 0 else []),
            ("overdue", open_entries if offset >= 0 else []),
        ]:
            params = urlencode({"groupid": groupid, "search": EXPORT_SEARCH, "status": status})
            page.goto(f"{journal}&{params}")
            if not entries:
                expect(page.get_by_text("Нет выдач, соответствующих поиску и фильтрам.")).to_be_visible()
            records = export_matches_table(page, EXPORT_RU, EXPORT_HEADERS_RU)
            assert [(row[2], row[6]) for row in records] == entries, (offset, status, records)
            for row in records:
                assert row[5] == ("24 июля 2026" if row[6] == "Возвращена" else ""), row
    report("OK: 23:59:59, 00:00:00 и 00:00:01 по времени сайта, фильтры и CSV только с заголовком")


def export_manager_scenario(page: Page, journal: str, report: Reporter, *, restricted_url: str) -> None:
    params = urlencode({"lang": "en", "search": "DEMO STUDENT B", "status": "returned"})
    page.goto(f"{journal}&{params}")
    records = export_matches_table(page, EXPORT_EN, EXPORT_HEADERS_EN)
    assert [(row[1], row[2], row[6]) for row in records] == [("Demo Student B", "The Secret Garden", "Returned")]
    response = page.request.get(
        restricted_url, headers={"If-Modified-Since": "Fri, 01 Jan 2100 00:00:00 GMT", "If-None-Match": "*"},
    )
    assert response.status == 200, response.status
    assert "no-store" in response.headers.get("cache-control", "").lower(), response.headers
    assert "last-modified" not in response.headers and "etag" not in response.headers, response.headers
    assert response.headers.get("content-type", "").lower() == "text/csv; charset=utf-8", response.headers
    assert response.headers.get("content-disposition", "").startswith("attachment;"), response.headers
    records = parse_export(response.body(), EXPORT_HEADERS_EN)
    assert [(row[2], row[6]) for row in records] == [("Экспорт & CSV другой экземпляр", "Overdue")], records
    report("OK: менеджер скачивает выборку по ученику; прямой запрос возвращает CSV только выбранного экземпляра")
    report("OK: условный запрос получает CSV со статусом 200 и no-store, без Last-Modified и ETag")


def export_denied(page: Page, journal: str, report: Reporter, *, destination: str | None = None) -> None:
    url = destination or journal.replace("/view.php?", "/export.php?")
    response = page.request.get(url)
    assert "content-disposition" not in response.headers, response.headers
    assert "Управлять выдачами книг" in response.text(), response.text()
    report("OK: Moodle отклоняет прямое скачивание без права на экземпляр")


def run_scenario(
    browser: Browser, root: str, journal: str, username: str, scenario: Scenario, output: Path, report: Reporter,
) -> None:
    context = browser.new_context()
    try:
        context.tracing.start(screenshots=True, snapshots=True)
        page = context.new_page()
        login(page, root, username)
        scenario(page, journal, report)
    except Exception:
        context.tracing.stop(path=output / f"{username}-trace.zip")
        raise
    else:
        context.tracing.stop()
    finally:
        context.close()


def free_port() -> int:
    with socket.socket() as listener:
        listener.bind(("127.0.0.1", 0))
        return listener.getsockname()[1]


def run(output: Path, project: str, log: TextIO) -> None:
    compose = [
        "docker", "compose", "-p", project, "--env-file", str(output / "compose.env"),
        "-f", "compose.yaml", "-f", "docker/browser/compose.yaml",
    ]
    env = os.environ.copy()
    down = ["down", "--volumes", "--rmi", "local"]

    def report(message: str) -> None:
        print(message, flush=True)
        print(message, file=log, flush=True)

    def compose_run(
        *args: str, check: bool = True, capture: bool = False, script: str | None = None,
    ) -> subprocess.CompletedProcess[str]:
        completed = subprocess.run(
            compose + list(args), env=env, encoding="utf-8", input=script,
            stdout=subprocess.PIPE if capture else log, stderr=log,
        )
        if check and completed.returncode:
            if capture:
                print(completed.stdout, file=log, flush=True)
            completed.check_returncode()
        return completed

    def query(sql: str) -> str:
        return compose_run(
            "exec", "-T", "db", "psql", "-XAt", "-v", "ON_ERROR_STOP=1", "-U", "moodle", "-d", "moodle",
            "-c", sql, capture=True,
        ).stdout.strip()

    report(f"Проект {project}, результаты {output}")
    report("Остановка: " + subprocess.list2cmdline(compose + down))
    try:
        for attempt in range(3):
            port = free_port()
            env["SCHOOLLIBRARY_TEST_PORT"] = str(port)
            (output / "compose.env").write_text(f"SCHOOLLIBRARY_TEST_PORT={port}\n", encoding="utf-8")
            root = f"http://127.0.0.1:{port}"
            report(f"Moodle {root}")
            startup = subprocess.run(
                compose + ["up", "-d", "--build", "--wait", "--wait-timeout", "240"],
                env=env, stdout=log, stderr=subprocess.PIPE, encoding="utf-8",
            )
            print(startup.stderr, file=log, flush=True)
            if startup.returncode == 0:
                break
            conflict = ("port is already allocated", "failed to bind host port", "only one usage of each socket")
            if attempt == 2 or not any(message in startup.stderr.lower() for message in conflict):
                startup.check_returncode()
            report("Порт занят, пробуем другой.")
        cmid = query("SELECT value FROM mdl_config_plugins WHERE plugin='mod_schoollibrary' AND name='democmid'")
        if not cmid.isdecimal():
            raise RuntimeError("Seed did not produce a course module ID")
        journal = f"{root}/mod/schoollibrary/view.php?id={cmid}"
        moodle_release = query("SELECT value FROM mdl_config WHERE name='release'")
        php_version = compose_run("exec", "-T", "moodle", "php", "-r", "echo PHP_VERSION;", capture=True).stdout
        if not moodle_release.startswith("4.4.1 ") or not php_version.startswith("8.1."):
            raise RuntimeError(f"Unexpected Moodle and PHP versions: {moodle_release}, {php_version}")
        report(f"Moodle {moodle_release} / PHP {php_version}")
        compose_run(
            "exec", "-T", "-u", "www-data", "moodle", "php", "admin/cli/cfg.php",
            "--component=mod_schoollibrary", "--name=defaultloandays", "--set=9",
        )
        restricted_cmid = compose_run(
            "exec", "-T", "-u", "www-data", "moodle", "php", capture=True, script=RESTRICTED_REGISTER,
        ).stdout.strip()
        if not restricted_cmid.isdecimal():
            raise RuntimeError(f"Failed to create a register with restricted permissions: {restricted_cmid}")
        restricted_url = f"{root}/mod/schoollibrary/import.php?id={restricted_cmid}"
        restricted_export = f"{root}/mod/schoollibrary/export.php?id={restricted_cmid}"
        compose_run(
            "exec", "-T", "moodle", "tee", "-a", "/var/www/html/config.php", script=EXPORT_CLOCK_BOOTSTRAP,
        )

        def set_clock(timestamp: int) -> None:
            compose_run("exec", "-T", "moodle", "tee", CLOCK_FILE, script=f"{timestamp}\n")

        with sync_playwright() as playwright:
            browser = playwright.chromium.launch(channel="chrome")
            run_scenario(browser, root, journal, "demo_librarian", librarian_scenarios, output, report)
            run_scenario(browser, root, journal, "demo_student_a", student_scenario, output, report)
            set_clock(CSV_ACCEPTANCE_TIME)
            run_scenario(browser, root, journal, "demo_librarian", partial(csv_librarian_scenarios, query=query), output, report)
            run_scenario(browser, root, journal, "demo_manager", partial(csv_manager_scenario, query=query), output, report)
            for username in ("demo_student_a", "demo_teacher"):
                run_scenario(browser, root, journal, username, partial(csv_denied, query=query), output, report)
            run_scenario(
                browser, root, journal, "demo_librarian", partial(csv_denied, query=query, destination=restricted_url),
                output, report,
            )
            compose_run("exec", "-T", "-u", "www-data", "moodle", "php", "admin/cli/cfg.php",
                        "--name=timezone", "--set=Asia/Tokyo")
            export_fixtures(query, cmid, restricted_cmid)
            run_scenario(
                browser, root, journal, "demo_librarian", partial(export_librarian_scenarios, set_clock=set_clock),
                output, report,
            )
            run_scenario(
                browser, root, journal, "demo_manager", partial(export_manager_scenario, restricted_url=restricted_export),
                output, report,
            )
            for username in ("demo_student_a", "demo_teacher"):
                run_scenario(browser, root, journal, username, export_denied, output, report)
            run_scenario(
                browser, root, journal, "demo_librarian",
                partial(export_denied, destination=restricted_export), output, report,
            )
    finally:
        active_error = sys.exception()
        try:
            compose_run("ps", check=False)
            with (output / "compose.log").open("w", encoding="utf-8") as compose_log:
                subprocess.run(compose + ["logs", "--no-color"], env=env, stdout=compose_log, stderr=log)
        finally:
            cleanup = compose_run(*down, check=False)
            if cleanup.returncode:
                report("Сбой очистки. Выполните команду остановки из журнала.")
                if active_error is None:
                    cleanup.check_returncode()
    report("Браузерные проверки пройдены, тестовый проект удалён.")


def main() -> None:
    project = f"schoollibrary-browser-{uuid4().hex[:12]}"
    output = Path("test-results") / project
    output.mkdir(parents=True)
    with (output / "run.log").open("w", encoding="utf-8") as log:
        try:
            run(output, project, log)
        except Exception:
            traceback.print_exc(file=log)
            print(f"Подробности сбоя: {output / 'run.log'}", file=sys.stderr)
            raise


if __name__ == "__main__":
    main()
