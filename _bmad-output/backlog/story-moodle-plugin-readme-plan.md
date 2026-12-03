---
title: 'Переработать README как руководство по плагину для Moodle'
type: chore
ticket: 1
created: '2026-12-03'
status: built
baseline_revision: '2dcb731638abcabdaa234fbf1dde65ac4145d23e'
route: full
route_source: auto
risk: low
review: quick
review_source: pinned
lenses_ran: [quick]
review_loop_iteration: 0
context: ['AGENTS.md']
---

<frozen-after-approval reason="human-owned intent">

## Intent

The root README serves Moodle administrators and librarians first. Lead with product purpose, features, installation, configuration and a short checkout-to-return example. Put Docker development last.

## Boundaries & Constraints

Retain the operational and historical instructions at their new locations. Scope is documentation. Use the released ZIP and verified version requirements. Screenshots remain optional.

</frozen-after-approval>

## Code Map

- `README.md` currently mixes Compose, seeding, test runner, release workflow, ZIP installation for testing and two acceptance scenarios. The delivery guide already describes ordinary installation, role and settings.
- `mod/schoollibrary/version.php`, `settings.php`, `db/access.php`, and `lang/ru/schoollibrary.php` confirm compatibility, settings, capabilities and actual UI labels. Import, export, and Moodle notices are present.
- `docs/delivery.md`, `docs/examples/csv-acceptance.md`, the maintenance epic and loan-register retrospective link to displaced anchors.

## Tasks & Acceptance

**Execution**

- [x] `README.md` — write the product guide and concise demo quick start. Link the install ZIP in GitHub Releases and reuse verified steps and defaults from `docs/delivery.md`.
- [x] `docs/development.md` — move detailed Compose, demo data, browser runner, ZIP verification and release procedures. Fix relative paths and cross-link the README.
- [x] `_bmad-output/initiative-schoollibrary/tickets/epic-loan-register/acceptance.md` — preserve both manual acceptance scenarios and link them from the retrospective. Keep prior verdicts and evidence.
- [x] `docs/delivery.md`, `docs/examples/csv-acceptance.md`, `epic-maintenance-and-delivery.md` and `epic-loan-register-retrospective.md` — repoint removed README anchors.

**Acceptance criteria**

- Given an administrator reading from the top, when they follow the guide, then they find and install `schoollibrary.zip`, add the activity and can configure groups, librarian access and all three site defaults.
- Given a prepared course, when a librarian follows the guide, then they can issue a book to an active pupil and record its return.
- Given a developer scrolling to the bottom, when they follow the Compose instructions, then the seeded journal opens as `demo_librarian`.
- Given a reader using the previous documentation routes, when they navigate the updated links, then they reach the relocated development and acceptance instructions. The root README contains only the product guide and development quick start.

## Implementation Notes

- README now leads with the product name and places the Docker quick start last. Developer instructions and the original manual acceptance steps are available at their new locations.
- Chrome verified the cached released ZIP on clean Moodle 4.4.1 / PHP 8.1.34, including the site settings, course role, activity, issue and return. Synthetic pupils and groups were prepared through Moodle APIs. A separate Compose build verified the seeded librarian login and all four journal statuses. The original demo remained healthy. [Local verification evidence](../../test-results/readme-guide/verification.md).
- The release asset was verified from the saved GitHub release metadata and SHA-256. The live release endpoint was unavailable from the verification environment. The newer `public/mod` layout is documented from the existing Moodle 5.3.1 installation evidence.

## Plan Change Log

## Review Triage Log

- Quick review: 2 medium, 2 low, 0 high, 0 false, 0 maybe-false. All four findings fixed.

| Finding | Verdict and route | Evidence and fix |
| --- | --- | --- |
| Plugin installation path | Medium, patch | The checked Moodle 5.3.1 release uses `public/mod`. The README and delivery guide now describe both layouts. |
| Reminder timing | Low, patch | The scheduled task checks the remaining days at each run. The README now describes the eligible window. |
| Compose requirement | Medium, patch | The demo build uses `additional_contexts`. Both startup instructions now require Compose 2.17 or newer. |
| Demo account reference | Low, patch | Notification verification needs pupil and administrator credentials. Its link now targets the complete account list. |

## Verification

- Run `git diff --check` and validate local Markdown links and anchors in the edited documents, including moved sections. Compare instructions with the module and release structure.
- Use the released candidate ZIP retained in `test-results/story-4.7/`. Follow the README on a fresh Moodle 4.4.1 / PHP 8.1 instance with separate Compose volumes. Confirm settings, activity, assigned librarian role and issue/return. Launch a seeded Compose project separately and verify the README quick start. Keep existing demo volumes intact and record any step blocked by the environment.
- Final `git diff --check` and the local verification script passed. The script checked 61 links and anchors, unchanged acceptance steps, UI labels, and the release asset. The additional notification plan backlink also resolved to the developer guide's demo account table.
