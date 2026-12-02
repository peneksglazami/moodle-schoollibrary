# /// script
# requires-python = ">=3.11"
# dependencies = ["playwright==1.59.0"]
# ///
"""Run the loan register UI tests against a fresh local Compose stack."""

import os
import socket
import subprocess
import sys
import traceback
from pathlib import Path
from typing import Callable, TextIO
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


def login(page: Page, root: str, username: str) -> None:
    page.goto(f"{root}/login/index.php")
    page.locator("#username").fill(username)
    page.locator("#password").fill(PASSWORD)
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

    def compose_run(*args: str, check: bool = True, capture: bool = False) -> subprocess.CompletedProcess[str]:
        completed = subprocess.run(
            compose + list(args), env=env, encoding="utf-8",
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
        with sync_playwright() as playwright:
            browser = playwright.chromium.launch(channel="chrome")
            run_scenario(browser, root, journal, "demo_librarian", librarian_scenarios, output, report)
            run_scenario(browser, root, journal, "demo_student_a", student_scenario, output, report)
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
