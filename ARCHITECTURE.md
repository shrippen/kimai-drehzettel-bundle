# Architecture

How this repository is meant to be built. Where the code differs today is listed under
"Known deviations". Change this file in the PR that changes the structure.

## What it does

A Kimai plugin for employed film crew. A shooting day is tracked once as a normal Kimai
timesheet entry; the plugin adds the film day fields, calculates the day and the week by
the collective agreement (TV FFS) and produces the timesheet the production office asks
for, as a page, a PDF, a mail and an API for other programs.

## Building blocks

| Path | Its one task |
|---|---|
| `Enum/` | The fixed choices of the domain (day type, catering, rounding, mail rhythm). |
| `Domain/` | Values and rules without framework: ruleset, period, rounding, tiers, results, AZV, time account, mail template and schedule, and the API's values (`Api*`, `DaySummary`, `FilmDayPatch`). |
| `Entity/` | What is stored: engagement, film day, AZV day, custom ruleset, mail settings and log, signature. |
| `Repository/` | The queries for those entities and for Kimai's timesheet entries of a period (`TimesheetRangeRepository`). |
| `Migrations/` | One version file per schema change; `Service/SchemaStatus` finds pending ones. |
| `Service/` | Every use case. Calculation (`DayCalculator`, `WeekCalculator`, `PayCalculator`, `ComplianceChecker`), engagements and film days (`EngagementService`, `FilmDayService`, `FilmTime`, `FilmWeekService`, `EngagementTotals`, `AzvService`, `AzvDays`, `TimeAccountService`, `EngagementAccess`), output (`WeekPageBuilder`, `MonthPageBuilder`, `TimesheetViewBuilder`, `PdfExporter`, `DaySummaryService`), mail (`MailComposer`, `TimesheetMailer`, `ScheduledMails`, `MailHistory`). `EntryLock` knows which entries Kimai has locked. `AmountKeeper` stops Kimai from calculating times and amounts anew when a note is saved. `Holiday/` holds the adapter to the holiday plugin. |
| `Controller/` | The plugin's own pages: overview, week, engagement, ruleset, mail, signature. |
| `Controller/Api/` | The REST API for other programs (e.g. the Plasmai widget). |
| `Form/` | Symfony forms, and `TimesheetFormExtension`, which adds the film day fields to Kimai's own entry form. |
| `EventSubscriber/` | Hooks into Kimai: menu, permissions, system settings, page actions (`Actions/`), entry saved or deleted, film days on Kimai's working time page, theme, pending migrations, rules that cannot be calculated, automatic mails. |
| `Command/` | Console commands: install, week, PDF, due mails. |
| `Resources/views/` | Templates: pages (`drehzettel/`), PDF (`pdf/`), mail (`mail/`), the script for Kimai's own pages (`theme/`). `_kit/` is the vendored Kimai plugin kit, never edited here. |
| `Resources/translations/` | All texts, German and English. |
| `DrehzettelBundle.php`, `DependencyInjection/`, `Resources/config/` | Registration in Kimai: services (`services.yaml`) and routes, web and `/api` apart (`routes.yaml`). |
| `tests/` | Dependency-free tests (`php tests/run.php`), one file per topic in `cases/`. `dev/e2e/` tests the plugin inside a running Kimai (`dev/e2e.sh`) and in a browser (`node dev/e2e/browser.cjs`, needs Playwright). |
| `demo/`, `dev/`, `docs/`, `scripts/`, `tools/` | Not part of the plugin zip: demo data, local Kimai, landing page, release and check scripts. |

## Layers

```
 entry points   Controller  Controller/Api  Command  EventSubscriber  Form
                     │  ask for a use case, show the answer
                     ▼
 use cases      Service ──────────────► Kimai's services (each from one class)
                     │
                     ▼
 storage        Repository
                     │
                     ▼
 model          Entity   Domain   Enum   Kimai's entities   (used by every layer above)
```

- An entry point calls services, never a plugin repository. It may use Kimai's own
  repositories only for Kimai's own things: to turn an id from the request into a user,
  project or activity, and to list them for a choice.
- An entry point holds no rule. Loading an engagement with its permission check, limits of
  a field, what a save does: all of that is a service or a domain value.
- `Domain/` and `Enum/` import nothing outside the plugin: no Symfony, no Doctrine, no
  Kimai. That keeps the calculation testable without Kimai.
- A calculation result is produced once, in a service. Pages, PDF, mail and API only
  format it.
- Whatever enters from a browser or an API client (form field, query value, JSON body) is
  read and limited in one `Domain/` value per input, shared by every entry point.
- Kimai's entities (user, project, activity, timesheet entry) are model: every layer may
  read them, and `Repository/` queries the entries of a period.
- Each service of Kimai is used from exactly one class in `Service/`, so a Kimai change
  touches one class: writing entries behind `TimesheetWriter`, holidays behind
  `HolidayLookupInterface`, PDF in `PdfExporter`, mail in
  `TimesheetMailer`, page setup in `PageSetups`, system settings and plugin version in
  `UpdateCheck`.

## Where new things go

| Change | Touch |
|---|---|
| A field on the film day | `Entity/FilmDay` and a migration; its limits once in `Domain/`; `Service/FilmDayService` and `DayInputBuilder`; the three inputs (`_week_day_edit.html.twig`, `Form/TimesheetFormExtension`, `Domain/FilmDayPatch`); the three outputs (week page, PDF, API: see the rows below); if it counts, `Domain/DayInput`, `DayResult` and `Service/DayCalculator`; translations; a test in `tests/cases/`. |
| A tariff rule or surcharge | The rule as a `Domain/` value in `Ruleset`; its key in `RulesetCodec` and `RulesetFormMapper`; the calculator in `Service/`; `Form/RulesetType` and `ruleset_form.html.twig`; the API answer (see below); translations; the source in `README.md`; `tests/cases/tariff.php`. |
| A sum or column of the week | The service that calculates the week; a sum in `Domain/PeriodSums`; then `WeekPageBuilder`, `MonthPageBuilder` and `TimesheetViewBuilder` format it; the templates `_week_table.html.twig`, `month.html.twig` and `pdf/timesheet.html.twig`; translations; for the PDF also `Enum/PdfOption`. |
| A page | `Controller/`, a template in `Resources/views/drehzettel/`, `Service/PageSetups`, its actions in `EventSubscriber/Actions/`, the menu entry in `EventSubscriber/MenuSubscriber`, the permission in `Service/EngagementAccess`, translations. |
| An API endpoint or field | `Controller/Api/`, the answer as a `Domain/` value (`ApiJson`), a feature name in `Domain/ApiInfo`, errors through `Domain/ApiError`, the API section of `README.md`, `tests/cases/api.php`. |
| A mail option | `Enum/Mail*`, `Domain/MailSchedule` or `MailTemplate`, the mail services, `Form/MailSettingsType`, `Resources/views/mail/`; if stored, `Entity/MailRecipient` and a migration; translations; `tests/cases/mail.php`. |
| A table or column | `Entity/`, `Repository/`, a new file in `Migrations/`. |
| A console command | `Command/`, which calls a service. |

A change that needs more places than its row lists is a finding for the next audit.

## Known deviations

- Controllers, subscribers and `TimesheetFormExtension` use plugin repositories directly
  (ten files); `WeekController` and `MailController` load the engagement with a copied
  permission check, and `MailController` sends the mail itself. `AUDIT.md` finding 6.
- The film day fields are read and limited separately by the week page, Kimai's form and
  the API; only the note has one limit (`DayNote::MAX_LENGTH`). Finding 3.
