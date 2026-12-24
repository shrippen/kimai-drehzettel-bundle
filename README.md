# Drehzettel

Kimai plugin for employed film crew: track the shooting day once in Kimai, get the timesheet the production office asks for.

Landing page: <https://shrippen.github.io/kimai-drehzettel-bundle/>

> Vibe-coded, no payroll or legal advice: check every result against your contract.

## What it does

- TV FFS rules built in and editable: daily and weekly overtime, night work, Saturday, Sunday and holiday surcharges, break rule
- Engagements: pay, dates and a ruleset snapshot per user and project, so two people on one film can have different terms
- Rounding of work time and surcharges: minute, quarter hour, half hour, hour; up, down or nearest
- Time comes from normal Kimai timesheet entries, one per shooting day. Break, catering, day type and extra pay are stored per film day; the note is the Kimai entry's own description
- Week and month page inside Kimai, the week with a live preview of hours, surcharges and pay, see [Use](#use)
- Timesheet PDF for a week or a month, with your signature
- Week PDF by mail: subject and text from a template with placeholders, editable before sending; optionally sent automatically every week or month, see [Mail](#mail)
- REST API for external clients (e.g. the Plasmai widget), see [API](#api)
- Warnings for working and rest time limits, see [Working and rest time warnings](#working-and-rest-time-warnings)

## Install

Needs Kimai 2.67 or newer and PHP 8.1 or newer. Public holidays come from the [Holiday plugin](https://github.com/shrippen/kimai-holiday-bundle), if installed and the user has a public-holiday group there; otherwise set the day's category by hand.

```
git clone https://github.com/shrippen/kimai-drehzettel-bundle.git var/plugins/DrehzettelBundle
bin/console kimai:reload -n
bin/console kimai:bundle:drehzettel:install
```

The folder name must stay `DrehzettelBundle`. In the official Docker image use `/opt/kimai/bin/console` with `docker exec -u www-data` (cache files written as root cause errors 500).

## Use

Everything is in Kimai's menu under **Drehzettel**. Every user sees their own engagements; creating and editing engagements and rulesets needs the permission `drehzettel_manage` (administrators have it).

1. **New engagement:** user, project, crew role, ruleset, weekly or daily gage, first day and, if known, the last. The ruleset is copied: "Edit rules" changes it for this engagement only. For a reduced contract (TV FFS TZ 5.3.3) take "TV FFS 2024 (80 %)" and enter the reduced gage; there every hour over 8 a day comes on top of it (TZ 5.4.4).
2. **Track the day:** a normal Kimai entry on the project. The form then shows the film fields (break, catering, category, extra pay). A travel day is set on the week page. Switch "Film day" off for an entry that is none (office, sick leave): it stays in Kimai but does not count in week, month, PDF, mail, AZV and API.
3. **Week page:** the pencil opens a day's fields below it, "Save" or the check mark stores the week, "Cancel" takes the day's input back. Figures follow while you type; leaving with unsaved input asks first. The note is locked once Kimai no longer lets you change an entry of the day: exported, in or before a lockdown period, or in a project locked until that date. Kimai's rights to get around the first two apply here, too. With a weekly gage, five working days pay at least the full gage (TV FFS TZ 5.3.1), a travel day counts as one of them; the hours filled up stand below the table. A begun working day under 8 h is paid as 8 h (TZ 5.2.4). The 12th hour of a day and the 6th and 7th day come on top (TZ 5.3.1, 5.4.3.1). A day number set by hand changes the surcharge, not which days are the five.
4. **Month page:** hours, surcharges and pay per calendar week and for the month, to compare with the production's monthly statement. A week across the turn of the month is split; its weekly overtime counts in the month of its last working day, as in the month PDF.
5. **Overview:** hours, surcharges and pay of each engagement so far: the sum of its weeks up to this one.
6. **Signature:** upload once, it is printed on every PDF of your own engagements.
7. **Week PDF**, **Month PDF** or **Mail week PDF** from the week page's actions; the month PDF also from the month page.

On the command line, `bin/console drehzettel:week USER PROJECT-ID YEAR WEEK` prints a calculated week. `bin/console drehzettel:pdf USER PROJECT-ID --week=2025-21` (or `--month=2025-05`, `--from`/`--to`) writes the timesheet PDF to a file.

## Update

```
git -C var/plugins/DrehzettelBundle pull
bin/console kimai:reload -n
bin/console kimai:bundle:drehzettel:install
```

Run the install command after every update: it applies the plugin's database migrations. Kimai does not do this on its own. `./kimai.sh update` runs all plugin installers, but `kimai:update`, a restart of the Docker container and a manual update do not. Until then, Drehzettel pages show a hint with this command, the API answers `503 update_pending` and automatic mails wait.

### Update hint

Kimai reports newer releases only for plugins in its own marketplace list. For this one the overview does, to users with the permission `plugins` (super administrators): their browser fetches `https://shrippen.github.io/versions.json`, without parameters, cookies or referrer. An answer is kept for a day; without one (offline, blocked) the next visit to the overview asks again. The file is on GitHub Pages, which sees the browser's IP address as with any web page. Nothing is downloaded or installed. Turn it off under **System > Settings > Drehzettel > Check for updates**; then nothing is fetched.

## Mail

"Mail week PDF" on the week page opens a dialog with recipient, subject and text. Both come from the engagement's template ("Mail template and automatic sending") and can be changed before sending. Placeholders: `{name}`, `{project}`, `{customer}`, `{role}`, `{period}`, `{from}`, `{to}`, `{week}`, `{month}`, `{year}`. Kimai's mail settings apply; the mail is sent in the user's name, replies go to the user.

Automatic sending: every week on a weekday, or every month on the 1st, at an hour of the user's timezone. Weekly sends the week of the day before (Monday morning = last week), monthly the previous month. Nothing is sent for a period without film days or AZV days. After the engagement's end the automatic mails stop with the period that holds its last day.

Without a cron job the due mails go out with the first Kimai request after the send time (checked at most every 10 minutes). For punctual mails add a cron job:

```
*/15 * * * * /opt/kimai/bin/console drehzettel:mail:due
```

"Mail log" at the end of the same dialog shows the last 10 mails of the engagement, automatic and manual: time, period, recipient and result. "Sent" means the mail server accepted the mail; a failure is retried for a day and counted on the same row, a period without film days shows as skipped. The reason of a failure is shown to administrators only (it can name the mail server), others find it in the Kimai log.

## 6th and 7th day

Day N is the n-th working day of the ISO calendar week (TV FFS TZ 5.4.3.1/5.4.3.4: "Arbeit am 6. und 7. Tag der Kalenderwoche"), 1-7. A day off does not reset the count, and weeks never carry over: Mon, Tue, (Wed off), Thu-Sun makes Sunday day 6; Wed-Tue worked makes Monday and Tuesday day 1 and 2 of the new week. A day is the local date an entry begins on. Travel days are no working days: travel time is paid "wie normale Arbeitszeit ohne Zuschläge" (TZ 12.1) and is no working time (Produktionsallianz FAQ), so a travel day neither advances N nor counts toward weekly overtime. Mon travel, Tue-Sun shooting makes Sunday day 6.

**Short days** (TZ 5.2.4: "Jeder angefangene Arbeitstag [...] wird mit mindestens 8 Stunden berechnet"). A working day of 4 h is paid as 8 h and counts 8 h for weekly overtime; a daily gage pays its full day anyway. This holds for every begun day, also one shorter than its break (an entry of 30 min and the standard break of 45). A begun Sunday or holiday also gets its whole-day surcharge, however short it was (owner's reading, the TV FFS does not name the case); past midnight and for a staggered shoot TZ 5.6.3 applies as [below](#night-shoots-sundays-and-holidays). Work time, night and hourly surcharges and the working-time warnings keep the time worked; the hours added stand below the table, and in the PDF where it shows pay or weekly overtime. Travel days are paid as they are. Ruleset option "Kürzere Tage als die Mindest-Tagesstunden" (`shortDays`): `minimum` or `worked`. Stored TV FFS rules follow the tariff, own rulesets from before 0.4.0 keep the worked time until you change it.

Ruleset option "Reisetage beim 6./7. Tag und bei Wochenmehrarbeit" (`travelDays`): `excluded` (default, the tariff reading above) or `counted`, for a deviating agreement. Counted, a travel day advances N and its time feeds weekly overtime (and gets a fixed 6th/7th-day surcharge where the ruleset has one); it still gets no daily, night, Saturday, Sunday or holiday surcharge (TZ 12.1) and still counts 0 for the working-time warnings and AZV. Mon travel, Tue-Sun shooting then makes Sunday day 7. Rulesets stored before the option read as `excluded`.

`productionDay` ("Zuschlagstag", surcharge day) overrides N for that day only, 1-7. The week page shows "Tag N der Woche" next to the date from day 6 or when overridden; the override field shows the counted N as placeholder.

What day 6 and 7 pay comes from the ruleset: TV FFS pools them into weekly overtime, the quarter-hour preset adds 25 % / 50 %. Either comes on top of Saturday, Sunday and holiday surcharges.

## Night shoots, Sundays and holidays

**Night shoot day boundary** (TZ 5.2.4: "Im Falle von Nachtdreharbeiten beginnt kein neuer Arbeitstag am 2. Kalendertag, soweit an diesem die Arbeit um 4 Uhr beendet ist."). One entry past midnight is one working day, by its begin date. A separate entry after midnight that ends by 04:00 joins the night shoot of the day before (a day worked until 22:00 or later, TZ 5.5.1): Sat 18:00-24:00 + Sun 00:00-03:00 is one working day Sat 18:00-Sun 03:00. It counts as one day for day N and AZV, its working time for the daily maximum, and rest time runs from 03:00. An entry after midnight that ends past 04:00 stays a working day of its own. A night shoot running past 04:00 of the next day is calculated as one working day with a warning: the text only says when no new day begins; the Produktionsallianz FAQ says a night shoot past 04:00 makes no second day.

**Calendar-day split** (TZ 5.6.1: Sunday/holiday work is work on that day 0-24 h, "auch dann, wenn der Arbeitstag an einem vorhergehenden Kalendertag begonnen hat"; TZ 5.6.3 S. 3: over two calendar days the surcharges "für den ganzen Tag nur dann …, wenn mehr als vier Stunden auf den Sonn- oder Feiertag entfallen, ansonsten … zeitanteilig"). A working day past midnight without a category override takes each calendar day's category (weekday, Saturday, Sunday, public holiday):

| Day | Surcharges |
|---|---|
| Fri 22:00-Sat 03:00 | Saturday 25 % on the 3 h after midnight |
| Sat 18:00-Sun 03:00 | Saturday 25 % on 6 h, Sunday 75 % pro rata on 3 h |
| Sat 14:00-Sun 05:00 | Saturday 25 % on 10 h, Sunday 75 % for the whole day (over 4 h) |
| Sun 21:00-Mon 03:00 | Sunday 75 % pro rata on 3 h, not the whole day rate |

Work minutes split like presence (the break spread over both parts); pro-rata shares use the hourly rate and the surcharge rounding. Two whole-day surcharges (Sunday into a holiday) pay the higher one. A category override on the film day keeps one category for the whole day. The PA FAQ reads it differently: no Sunday/holiday surcharge at all for 00:00-04:00, and only the hours after midnight when the night goes on; the plugin follows the tariff text ("zeitanteilig").

**Staggered shoot** (versetzter Dreh, TZ 5.6.3 S. 2): no surcharge for a Sunday, or for Heilige Drei Könige (6 Jan), Fronleichnam (Easter Sunday + 60 days), Mariä Himmelfahrt (15 Aug) or Allerheiligen (1 Nov), that is the 1st to 5th production day of the calendar week (day N as above, `productionDay` wins). The paid rest day of TZ 5.6.2 remains (not modelled). Whether a date is a public holiday comes from the holiday plugin or the film day category; which holiday it is comes from the date, so other holidays (Christmas, 1 May, 3 Oct, ...) keep their surcharge, also on a Sunday. Wed-Sun shooting: Sunday is day 5, no Sunday surcharge. Read literally, a week with a single Sunday shoot (day 1) loses the Sunday surcharge too; the plugin does that and the week page warns on every waived day. Saturday's 25 % is never waived (PA FAQ).

## AZV credit

Arbeitszeitverkürzung per TV FFS TZ 6, and the AZV days taken for it:

| Shooting days | Credit |
|---|---|
| 1-4 | 0 |
| 5 | 2.5 h (TZ 6.1) |
| each further one up to 20 | + 0.5 h, 10 h after 20 days = one AZV day (TZ 6.2/6.3) |
| 21-25, 26, 27-40, ... | the same per block of 20, but the 2.5 h for days 21-25 come "ab dem 26. Drehtag" (TZ 6.4): 25 days = 10 h, 26 = 13 h. The Produktionsallianz FAQ credits them with day 25 ("Erst ab 25 Drehtagen"); the plugin follows the tariff text |

- A shooting day is a working-day entry of the engagement, any length. Travel days and days off do not count and do not break the row (TZ 6.1 footnote 2: "an mindestens 5 aufeinanderfolgenden Drehtagen"). The row ends with the engagement.
- Applies to crew behind the camera, not to high-frequency series (TZ 6.1, 6.5), for shoots from 2025-05-01 (TZ 6.7). Default: on for engagements with a TV FFS 2024 ruleset starting on or after 2025-05-01; the engagement form changes it (e.g. a production running before May 2025 with fewer than 5 shooting days). Days before 2025-05-01 never count.
- Shown on the week page (work time tile, up to the end of the week), in the PDF (up to the end of the period) and on the overview (up to today or the engagement end).

**Taking an AZV day** (TZ 6.3: "einen freien und bezahlten Tag (in der Zeit von Montag bis Freitag)"): button "AZV day" on an empty day of the week page, Monday to Friday; "Give back" removes it. No Kimai entry is made, and an entry added on that date later wins.

- The day costs 10 h of credit (TZ 6.2). Allowed ahead of the credit, as TZ 6.3 puts it before the 20th shooting day; the credit is then shown below zero as "ahead".
- It pays 1/5 of the weekly gage, or one daily gage, without surcharges.
- It has "keine Auswirkung auf Zuschläge" (TZ 6.2): it is no working day for the 6th/7th day, weekly overtime and the time account. For the full weekly gage it stands in for a missing one of the five days: 4 × 8 h and an AZV day are 32 h + 10 h + 8 h filled up.
- Shown in week, month, PDF, overview and API.

## Time account

TV FFS, annex Zeitkonto: overtime is collected as time and paid out after the production. The plugin shows that account beside the pay; it **never changes the pay**, and what it holds is included there. For engagements with a TV FFS ruleset and a weekly gage, on the week page, in the overview and in the PDF.

| Week | Goes in | Credit |
|---|---|---|
| 5 × 11 h | 5 h over 50, 5 h at 25 % | 6:15 h |
| 6 × 10 h | 10 h over 50, 5 h at 25 %, 5 h at 50 % | 13:45 h |
| 6 × 8 h | under 50 h only the surcharge of the 6th day | 2:45 h |
| 5 × 10 h, Saturday 4 h | the Saturday counts 8 h, here and in the pay (TZ 5.2.4) | 10:45 h |

- Only surcharges of daily and weekly overtime go in, not those for nights, Saturdays, Sundays and holidays (A.1.1). AZV credit is separate (A.1.1).
- With a reduced gage (A.1.2) hours over 40 go in, each overtime hour with 25 %, also where the pay has 50 %.
- An hour is worth 1/50 of the weekly gage (A.1.3). With a reduced gage it is 1/40 like every other hour of that contract (TZ 5.7.1); A.1.3 names 1/50 only.
- A week counts once its last worked day is in the period, like weekly overtime.

## Working and rest time warnings

Warnings only, they never change a figure (the tariff attaches no consequence).

| Check | Rule |
|---|---|
| Daily maximum | working time over 12 h (TZ 5.2.5) |
| Weekly maximum | working time over 60 h in the calendar week (TZ 5.2.5) |
| Rest time | under 11 h from the end of one entry to the begin of the next; 11.5 h after a day with a begun 12th hour, i.e. over 11:00 working time (TZ 5.9.1) |
| Staggered shoot | a Sunday/holiday surcharge was waived (TZ 5.6.3), see above |
| Night past 04:00 | a night shoot runs past 04:00 of the next day (TZ 5.2.4), see above |

Working time is net: presence minus the break up to the ruleset's free break (TZ 5.8.2: breaks up to 45 min are no working time), unrounded. Travel days count 0 (TZ 12.1; the Produktionsallianz FAQ reads the 12th hour as "reine Arbeitszeit, also ohne Pausen oder Wegezeiten"). 07:00-18:45 with 45 min break is 11:00 net and needs 11 h rest; 07:00-18:46 needs 11.5 h.

## API

Under Kimai's own `/api`, same `Authorization: Bearer <token>`, listed in `/api/doc`. Money in integer cents, dates `YYYY-MM-DD`. Clients must ignore unknown keys: v1 only ever gains keys. `user` defaults to the token owner; another user needs `drehzettel_manage`. `activity` is optional: with it, an engagement limited to other activities does not count.

| Request | Answer |
|---|---|
| `GET /api/drehzettel/ping` | `{installed, pluginVersion, apiVersions: ["v1"], permissions: {view, manage}, features: ["errorCodes", "engagements", "defaults", "extraPay", "daySummary", "shootingDayNumber", "azv", "travelDays", "categoryShares", "activityIds", "cateringDefault", "azvDays"]}` |
| `GET /api/drehzettel/v1/engagements?date=&user=` | engagements active on `date` (default today): `[{engagementId, projectId, projectName, customerName, rulesetName, crewRole, validFrom, validTo, toggleDefault, azvEligible, travelDays, activityIds, cateringDefault}]`; `travelDays` is the ruleset option `excluded` or `counted`; `activityIds` are the activities counted as film time (day begin/end, shooting days), `[]` = every activity of the project; `cateringDefault` is whether a day without stored data starts with catering on |
| `GET /api/drehzettel/v1/engagements/{id}/azv?date=` | AZV credit up to and including `date` (default today), see below |
| `GET /api/drehzettel/v1/engagement-status?project=&activity=&date=&user=` | `{active, engagementId, toggleDefault, rulesetName}`; no engagement is `active: false`, not 404 |
| `GET /api/drehzettel/v1/film-days/{date}?project=&activity=&user=` | stored fields, see below |
| `PUT /api/drehzettel/v1/film-days/{date}?project=&activity=&user=` | partial update: only sent keys change; answers like `GET` |
| `GET /api/drehzettel/v1/days/{date}/summary?project=&activity=&user=` | calculated day, see below |

Film day (`GET`/`PUT`):

```
{"date": "2026-09-14", "engagementId": 6, "breakMinutes": null, "catering": true,
 "category": null, "note": null, "dayType": "workday", "productionDay": null,
 "extraPayCents": 2500, "shootingDayNumber": 37, "defaultBreakMinutes": 45,
 "effectiveCategory": "workday"}
```

- `breakMinutes` 0-720, null = `defaultBreakMinutes` of the engagement's ruleset
- `category` `workday|saturday|sunday|holiday`, null = automatic; `effectiveCategory` is what applies (weekday, public holiday from the Holiday plugin, or the stored value)
- `dayType` `workday|travel`; `catering` boolean
- `productionDay` 1-7 or null, "Surcharge day" (Zuschlagstag): overrides the day of the calendar week behind the 6th/7th-day surcharge, null = automatic, see [6th and 7th day](#6th-and-7th-day)
- `shootingDayNumber` 1-999 or null, "Production shooting day" (Drehtag der Produktion, "Drehtag 37"): running counter across the production, informational only, no effect on any figure
- `extraPayCents` 0-10,000,000: Zusatzgage/Spesen, added to the day's pay as is; null resets to 0
- `note` up to 500 characters, as on the week page (a longer Kimai description stays whole until the note is edited; leave `note` out to change another field of such a day); it is the description of the day's Kimai entries (several joined by a line break). Saving writes it to the first entry and clears the others; without an entry on that date it is not stored. If Kimai has locked one of these entries for the user (exported, in or before a lockdown period, project locked until a date), another note is refused with `note_locked`; the same note is no change

Day summary: `{date, engagementId, hasEntry, begin, end, workMinutes, breakMinutes, overtime: [{percent, minutes}], nightMinutes, underMinutes, category, categoryPercent, categoryShares: [{percent, minutes}], waivedCategory, dayNumber, shootingDayNumber, weeklyOvertimeMinutes, warnings: [{issue, minutes, limitMinutes}], payCents, extraPayCents, currency, azvMinutesToDate, azvDay}`. `dayNumber` is the day of the calendar week behind the 6th/7th-day surcharge (counted or `productionDay`). `payCents` is the day's pay including extra pay and excluding weekly overtime and the hours a short week is filled up with; null without a gage. A working day under 8 h keeps its `workMinutes`, but `payCents` and `weeklyOvertimeMinutes` count it as 8 h (TZ 5.2.4, see short days above). `azvDay`: the date is a taken AZV day; `payCents` is then its pay although `hasEntry` is false. `azvMinutesToDate` is the AZV credit up to and including the date, null when the engagement earns none. `categoryPercent` is the whole-day Saturday/Sunday/holiday surcharge, `categoryShares` the pro-rata ones of a day past midnight, `waivedCategory` the Sunday/holiday surcharge a staggered shoot waived (see [Night shoots, Sundays and holidays](#night-shoots-sundays-and-holidays)). Warning issues also include `staggered_shoot` and `night_cutoff`.

AZV: `{engagementId, eligible, countsFrom, date, shootingDays, minutes, days, openMinutes, dayMinutes: 600, blockDays: 20, takenDays, balanceMinutes}`; `days` = whole AZV days (`minutes` / 600), `openMinutes` the rest. Not eligible: `eligible: false`, `countsFrom: null`, zeros. Another user's engagement needs `drehzettel_manage` (403); unknown id is 404 `unknown_engagement`. See [AZV credit](#azv-credit).

Errors are `{"error": "...", "code": "..."}`:

| Status | `code` |
|---|---|
| 400 | `missing_project`, `invalid_project`, `invalid_user`, `invalid_activity`, `invalid_date`, `invalid_json`, `invalid_value` |
| 403 | `forbidden`; `note_locked`: the note of an entry Kimai has locked, nothing was saved |
| 404 | `unknown_project`, `unknown_user`, `unknown_activity`, `no_engagement`, `unknown_engagement` |
| 409 | `invalid_rules`: the rules name a gage for 0 hours, so there is no day summary |
| 503 | `update_pending`: database migrations missing, see [Update](#update); `ping` still answers |

Malformed JSON never reaches the plugin: Kimai answers it with its own `{"code": 400, "message": "Bad Request"}`.

## Development

```
php tests/run.php                                   # unit tests, no Kimai needed
php tests/compare.php reference/wochen.json         # your own settled weeks (tests/fixtures/ABGLEICH.md, German)
docker compose -f dev/compose.yaml up -d            # local Kimai 2.67 on http://localhost:8091
dev/reset.sh                                        # fresh database with invented people
dev/e2e.sh                                          # tests inside that Kimai
node dev/e2e/browser.cjs                            # browser tests (Playwright, headless)
```

After a change to services or config run `kimai:reload`; always `docker compose exec --user www-data`, else root-owned cache files cause 500s. Structure: [`ARCHITECTURE.md`](ARCHITECTURE.md). Open work: issues on Gitea. Decisions: [`research/entscheidungen.md`](research/entscheidungen.md), visual identity: [`Design.md`](Design.md). Pages inside Kimai follow the [kimai-plugin-ui guidelines](https://github.com/shrippen/Kante/blob/main/kimai/kit/GUIDELINES.md).

## License

GPL-3.0-or-later
