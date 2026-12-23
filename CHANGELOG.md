# Changelog

Each release section is also its release note (GitHub and Gitea) and its entry under "Changes" on the
landing page.

## [0.4.0] — 2026-12-22

### English

The month next to the week, hours and pay so far for every engagement, a week page that fits a phone, and notes that leave Kimai's amounts alone.

#### New
- Month page: the switch "Week | Month" shows the month's figures and one row per calendar week, to check against the production's monthly settlement. Weekly overtime counts in the month of the week's last working day, as in the month PDF.
- The overview shows hours, surcharges and pay so far for each engagement.
- Hint for system administrators when a newer version exists. Their browser fetches `https://shrippen.github.io/versions.json` for it; turn it off under System > Settings > Drehzettel.
- Ruleset "TV FFS 2024 (80 %)" for contracts with a reduced weekly gage (TZ 5.3.3): +25 % from the 9th hour of a day and the 41st of a week, +50 % from the 12th hour of a day, an hour is 1/40 of the gage. Enter the reduced gage in the engagement.
- Overtime time account (TV FFS, annex Zeitkonto) for engagements with a TV FFS ruleset and a weekly gage: hours over 50 a week and the overtime surcharges as time, with their value, on the week page, in the overview and in the PDF. It is a second view and does not change the pay.
- AZV days can be taken: a button on an empty Monday to Friday of the week page. The day pays 1/5 of the weekly gage and costs 10 h of AZV credit, also ahead of it (TV FFS TZ 6.2, 6.3).
- API: AZV days taken (`azvDay`, `takenDays`, `balanceMinutes`, feature `azvDays`). `payCents` and `weeklyOvertimeMinutes` count short days as the pay does.
#### Improved
- Week page: more room per day, fields in a row below the day with "Save" and "Cancel", and no sideways scrolling on a phone or laptop.
- The browser asks before unsaved input on the week page is lost.
- Signature page: in dark mode a signature with a transparent background shows without a white box.
- An unknown activity gets the API error code `unknown_activity` instead of a general 404 page.
- A week of five working days pays at least the weekly gage, also below 50 hours (TV FFS TZ 5.3.1); a travel day counts as one of the five. The week page and the PDF name the hours filled up.
- A begun working day under 8 hours, even one shorter than its break, is paid as 8 hours and counts so for weekly overtime (TV FFS TZ 5.2.4), with the TV FFS rulesets. Week page and PDF name the hours added. For a day shorter than its break the missing hours now show 8:00, with every ruleset; a Sunday or holiday of that kind gets its whole-day surcharge, unless it runs past midnight or is a staggered shoot.
- The note follows Kimai's locks, on the week page and in the API (`note_locked`): exported entries, lockdown periods and locked projects. Whoever may get around a lock in Kimai can do so here, too. All other fields of the day stay editable.
#### Fixed
- Saving a day's note made Kimai calculate the entry anew and could change an amount or a duration that was imported or set by hand. Times and amounts now stay as they are.
- The switch "Film day" in Kimai's entry form had no effect. Turned off, the entry now counts nowhere: not in week, month, PDF, mail, AZV or API.
- One engagement that cannot be calculated no longer stops the automatic mails of all others.
- After an engagement's end no more mails are logged as "skipped".
- Customers without a currency: gage and pay show EUR instead of no currency or "XXX".
- Rules with a gage for 0 hours: week, month and PDF name the cause instead of an error page; the API answers a day summary with `invalid_rules`.
- The API refuses an `activity` that is no positive whole number with 400 `invalid_activity`: `12abc` was read as 12, `abc` and `-1` gave 404. Programs that send such values need a change.
#### Note
- The day's note has 500 characters everywhere; the week page took 10,000 before. Longer descriptions already in Kimai stay whole until you edit the note.
- Entries whose film day switch was turned off before 0.4.0 still count: it was not stored. Turn it off once more.
- One new table (AZV days): after updating, run `bin/console kimai:reload -n`, then `bin/console kimai:bundle:drehzettel:install`.
- Pay shown for past weeks goes up where a week of five working or travel days has fewer hours than the weekly gage covers, or where a working day was under 8 hours. PDFs already sent stay as they are.
- Own rulesets keep paying a single short day as worked; a week of five days pays the full weekly gage there too. For the tariff's 8 hours choose "Pay the minimum day" at the ruleset and in "Edit rules" of the engagement.

All changes: https://github.com/shrippen/kimai-drehzettel-bundle/compare/v0.3.0...v0.4.0

### Deutsch

Der Monat neben der Woche, Stunden und Gage bis heute je Engagement, eine Wochenseite, die aufs Handy passt, und Notizen, die Kimais Beträge in Ruhe lassen.

#### Neu
- Monatsseite: Der Umschalter „Woche | Monat“ zeigt die Zahlen des Monats und eine Zeile je Kalenderwoche, zum Abgleich mit der Monatsabrechnung der Produktion. Wochenmehrarbeit zählt im Monat des letzten Arbeitstags der Woche, wie im Monats-PDF.
- Die Übersicht zeigt je Engagement Stunden, Zuschläge und Gage bis heute.
- Hinweis für System-Admins, wenn es eine neuere Version gibt. Ihr Browser ruft dafür `https://shrippen.github.io/versions.json` ab; abschaltbar unter System > Einstellungen > Drehzettel.
- Regelwerk „TV FFS 2024 (80 %)“ für Verträge mit verminderter Wochengage (TZ 5.3.3): +25 % ab der 9. Tages- und der 41. Wochenstunde, +50 % ab der 12. Tagesstunde, eine Stunde ist 1/40 der Gage. Im Engagement die verminderte Gage eintragen.
- Überstunden-Zeitkonto (TV FFS, Anlage Zeitkonto) für Engagements mit TV-FFS-Regelwerk und Wochengage: Stunden über 50 je Woche und die Mehrarbeitszuschläge als Zeit, mit ihrem Wert, auf der Wochenseite, in der Übersicht und im PDF. Es ist eine zweite Sicht und ändert die Gage nicht.
- AZV-Tage lassen sich nehmen: ein Knopf auf leeren Tagen von Montag bis Freitag der Wochenseite. Der Tag bringt 1/5 der Wochengage und kostet 10 h AZV-Guthaben, auch im Voraus (TV FFS TZ 6.2, 6.3).
- API: genommene AZV-Tage (`azvDay`, `takenDays`, `balanceMinutes`, Feature `azvDays`). `payCents` und `weeklyOvertimeMinutes` zählen kurze Tage wie die Gage.
#### Verbessert
- Wochenseite: mehr Platz je Tag, Eingabefelder in einer Zeile unter dem Tag mit „Speichern“ und „Abbrechen“, kein seitliches Scrollen auf Handy und Laptop.
- Der Browser fragt nach, bevor ungespeicherte Eingaben der Wochenseite verloren gehen.
- Unterschrift: im dunklen Design erscheint eine Unterschrift mit durchsichtigem Hintergrund ohne weißen Kasten.
- Eine unbekannte Tätigkeit bekommt in der API den Fehlercode `unknown_activity` statt einer allgemeinen 404-Seite.
- Eine Woche mit fünf Arbeitstagen zeigt mindestens die Wochengage, auch unter 50 Stunden (TV FFS TZ 5.3.1); ein Reisetag zählt als einer der fünf. Wochenseite und PDF nennen die aufgefüllten Stunden.
- Ein angefangener Arbeitstag unter 8 Stunden, auch einer kürzer als seine Pause, wird mit 8 Stunden bezahlt und zählt so für die Wochenmehrarbeit (TV FFS TZ 5.2.4), bei den TV-FFS-Regelwerken. Wochenseite und PDF nennen die Stunden, die dazukommen. Bei einem Tag kürzer als seine Pause stehen jetzt 8:00 Unterstunden, bei jedem Regelwerk; war es ein Sonn- oder Feiertag, gibt es den vollen Tageszuschlag, außer über Mitternacht und bei versetztem Dreh.
- Die Notiz folgt Kimais Sperren, auf der Wochenseite und in der API (`note_locked`): exportierte Einträge, Sperrzeiträume und gesperrte Projekte. Wer eine Sperre in Kimai umgehen darf, darf es auch hier. Alle anderen Felder des Tages bleiben änderbar.
#### Behoben
- Beim Speichern einer Tagesnotiz rechnete Kimai den Eintrag neu und konnte einen importierten oder von Hand gesetzten Betrag oder eine Dauer ändern. Zeiten und Beträge bleiben jetzt, wie sie sind.
- Der Schalter „Drehtag“ in Kimais Eintragsformular hatte keine Wirkung. Ist er aus, zählt der Eintrag jetzt nirgends: nicht in Woche, Monat, PDF, Mail, AZV und API.
- Ein Engagement, das sich nicht berechnen lässt, hält die automatischen Mails der anderen nicht mehr auf.
- Nach dem Ende eines Engagements werden keine Mails mehr als „übersprungen“ protokolliert.
- Kunden ohne Währung: Gage und Beträge zeigen EUR statt keiner Währung oder „XXX“.
- Regeln mit einer Gage für 0 Stunden: Woche, Monat und PDF nennen den Grund statt einer Fehlerseite; die API antwortet auf Tageswerte mit `invalid_rules`.
- Die API lehnt eine `activity`, die keine positive ganze Zahl ist, mit 400 `invalid_activity` ab: `12abc` galt als 12, `abc` und `-1` gaben 404. Programme, die solche Werte schicken, müssen angepasst werden.
#### Hinweis
- Die Tagesnotiz hat überall 500 Zeichen; die Wochenseite nahm vorher 10.000. Längere Beschreibungen, die schon in Kimai stehen, bleiben ganz, bis du die Notiz bearbeitest.
- Einträge, deren Schalter „Drehtag“ vor 0.4.0 ausgeschaltet wurde, zählen weiter, denn das wurde nicht gespeichert. Bitte noch einmal ausschalten.
- Eine neue Tabelle (AZV-Tage): Nach dem Update `bin/console kimai:reload -n`, dann `bin/console kimai:bundle:drehzettel:install` ausführen.
- Angezeigte Gagen früherer Wochen steigen, wo fünf Arbeits- oder Reisetage weniger Stunden haben, als die Wochengage abdeckt, oder ein Arbeitstag unter 8 Stunden lag. Schon verschickte PDFs bleiben, wie sie sind.
- Eigene Regelwerke zahlen einen kurzen Tag weiter wie gearbeitet; eine Woche mit fünf Tagen zeigt auch dort die volle Wochengage. Für die 8 Stunden des Tarifs im Regelwerk und unter „Regeln bearbeiten“ des Engagements „Mindest-Tagesstunden bezahlen“ wählen.

Alle Änderungen: https://github.com/shrippen/kimai-drehzettel-bundle/compare/v0.3.0...v0.4.0

## [0.3.0] — 2026-10-29

### English

A log of the mails per engagement, shooting days marked on Kimai's working times page, and the plugin runs on PHP 8.1 again.

#### New
- Mail log: the dialog "Mail template and automatic sending" lists the last 10 mails of the engagement, automatic and manual, with time, period, recipient and result (sent, failed, skipped). A retry after a failure counts on the same row; only administrators see the reason of a failure.
- Kimai's working times page (`/contract`) marks every shooting day the Drehzettel counts, also days whose entries came from the stopwatch or quick entry; travel days are not marked.
#### Improved
- Automatic mails that were sent or skipped are written to the Kimai log.
#### Fixed
- On PHP 8.1 the plugin failed to load ("Constant expression contains invalid operations").
#### Note
- New table for the mail log: after updating, run `bin/console kimai:reload -n` and `bin/console kimai:bundle:drehzettel:install`.
- The release zip is now attached to the release on GitHub.

All changes: https://github.com/shrippen/kimai-drehzettel-bundle/compare/v0.2.0...v0.3.0

### Deutsch

Ein Protokoll der Mails je Engagement, Drehtage auf Kimais Arbeitszeiten-Seite markiert, und das Plugin läuft wieder unter PHP 8.1.

#### Neu
- Mail-Protokoll: der Dialog „Mail-Vorlage und automatischer Versand“ zeigt die letzten 10 Mails des Engagements, automatische und manuelle, mit Zeit, Zeitraum, Empfänger und Ergebnis (gesendet, fehlgeschlagen, übersprungen). Ein neuer Versuch nach einem Fehler zählt in derselben Zeile; den Grund eines Fehlers sehen nur Administratoren.
- Kimais Arbeitszeiten-Seite (`/contract`) markiert jeden Drehtag, den der Drehzettel zählt, auch Tage, deren Einträge aus der Stoppuhr oder der Schnellerfassung kommen; Reisetage werden nicht markiert.
#### Verbessert
- Automatische Mails, die gesendet oder übersprungen wurden, stehen im Kimai-Log.
#### Behoben
- Unter PHP 8.1 ließ sich das Plugin nicht laden („Constant expression contains invalid operations“).
#### Hinweis
- Neue Tabelle für das Mail-Protokoll: nach dem Update `bin/console kimai:reload -n` und `bin/console kimai:bundle:drehzettel:install` ausführen.
- Das Release-Zip hängt jetzt am Release auf GitHub.

Alle Änderungen: https://github.com/shrippen/kimai-drehzettel-bundle/compare/v0.2.0...v0.3.0

## [0.2.0] — 2026-10-01

### English

The rules cover more of the TV FFS (AZV, travel days, staggered shoots, night shoots past midnight), the week mail can be edited and sent on a schedule, the pages are rebuilt on Kimai's own components, and the API gives clients like Plasmai what they need.

#### New
- AZV credit per TV FFS TZ 6: 2.5 h after 5 shooting days and 0.5 h for each further one, per block of 20 shooting days, counted per engagement from 1 May 2025; on the week page, the month PDF and the overview, switchable per engagement.
- Staggered shoot (TZ 5.6.3): a Sunday or one of four named holidays that is the 1st to 5th production day of the week gets no surcharge, with a warning on that day. A night shoot that ends by 04:00 belongs to the previous working day (TZ 5.2.4).
- Ruleset option: count travel days for the 6th/7th day and the weekly overtime (default: the tariff, they do not count).
- Per film day: extra pay (Zusatzgage/Spesen), the production's running shooting day number ("Drehtag 37") and the day of the shooting week (1 to 7) to override the 6th/7th-day count; shown as badges in the week view and in the PDF.
- Week mail: subject and text editable before sending, from a template per engagement with placeholders; automatic sending weekly or monthly at a set hour, by cron (`drehzettel:mail:due`) or, without cron, after a page load, never twice.
- Catering default per engagement.
- An engagement can be limited to activities, so a private commute on the same project is not counted as a film day.
- Built-in rulesets open read-only, to copy.
- API for external clients: list of engagements, day summary with pay, error codes, permissions and features in `ping`, default break and category, activity list, catering default and travel day setting of an engagement.
#### Improved
- Pages rebuilt on Kimai's components and the shared UI kit: page titles and actions, week navigation, key figures, forms in Kimai's dialogs, a confirmation before deleting; engagements can be deleted in the UI.
- The film day fields appear in Kimai's timesheet form as soon as a matching project is chosen, not only after saving.
- The film day note is Kimai's description of the entry: one field instead of two.
- Begin and end are rounded with Kimai's work rounding before anything is calculated, so a row adds up.
- The 12 h and 60 h limits are measured on net working time, without breaks and travel.
- Travel days no longer count for the 6th/7th day and the weekly overtime (TZ 12.1), unless the ruleset says so.
- PDF: dates in the user's language, amounts in the customer's currency, the signature image fits its box.
- The week table fits into 1280 px; German texts follow the shared glossary.
- Missing plugin migrations after an update show the install command instead of an error page; automatic mails wait for them.
#### Fixed
- Night minutes were one hour short when the clocks went back.
- An entry in another time zone than the user's could break the week page.
- Weekly overtime of a week across a month boundary was paid in both months.
- Saving the week view skipped Sunday and reset a day of the shooting week set elsewhere.
- Saving Kimai's timesheet form could store invalid edits or blank the day's film day data.
- A night shoot ending after midnight was merged with a later entry of that date.
- Wrong input (a year that is no number, an unknown ruleset) gave an error page instead of 404 or a form error.
#### Note
- New columns and tables: after updating, run `bin/console kimai:reload -n` and `bin/console kimai:bundle:drehzettel:install`. Stored film day notes move into the descriptions of the day's entries.

All changes: https://github.com/shrippen/kimai-drehzettel-bundle/compare/v0.1.0...v0.2.0

### Deutsch

Die Regeln decken mehr vom TV FFS ab (AZV, Reisetage, versetzter Dreh, Nachtdrehs über Mitternacht), die Wochen-Mail lässt sich bearbeiten und nach Plan versenden, die Seiten sind auf Kimais eigenen Bausteinen neu gebaut, und die API gibt Clients wie Plasmai, was sie brauchen.

#### Neu
- AZV-Gutschrift nach TV FFS TZ 6: 2,5 h nach 5 Drehtagen und 0,5 h für jeden weiteren, je Block von 20 Drehtagen, gezählt je Engagement ab 1. Mai 2025; auf der Wochenseite, im Monats-PDF und in der Übersicht, je Engagement abschaltbar.
- Versetzter Dreh (TZ 5.6.3): ein Sonntag oder einer von vier genannten Feiertagen, der 1. bis 5. Produktionstag der Woche ist, bekommt keinen Zuschlag, mit Warnung an dem Tag. Ein Nachtdreh, der bis 04:00 endet, gehört zum vorigen Arbeitstag (TZ 5.2.4).
- Regelwerk-Option: Reisetage für den 6./7. Tag und die Wochenmehrarbeit mitzählen (Standard: der Tarif, sie zählen nicht).
- Je Drehtag: Zusatzgage/Spesen, die laufende Drehtag-Nummer der Produktion („Drehtag 37“) und der Tag der Drehwoche (1 bis 7), um die Zählung für den 6./7. Tag zu überschreiben; als Badge in der Wochenansicht und im PDF.
- Wochen-Mail: Betreff und Text vor dem Senden bearbeitbar, aus einer Vorlage je Engagement mit Platzhaltern; automatischer Versand wöchentlich oder monatlich zu einer festen Stunde, per Cron (`drehzettel:mail:due`) oder ohne Cron nach einem Seitenaufruf, nie doppelt.
- Catering-Standard je Engagement.
- Ein Engagement lässt sich auf Tätigkeiten beschränken, damit ein privater Arbeitsweg im selben Projekt nicht als Drehtag zählt.
- Eingebaute Regelwerke öffnen schreibgeschützt, zum Kopieren.
- API für externe Clients: Liste der Engagements, Tagesübersicht mit Gage, Fehlercodes, Rechte und Features in `ping`, Standardpause und -kategorie, Tätigkeitsliste, Catering-Standard und Reisetag-Einstellung eines Engagements.
#### Verbessert
- Seiten auf Kimais Bausteinen und dem gemeinsamen UI-Kit neu gebaut: Seitentitel und -aktionen, Wochennavigation, Kennzahlen, Formulare in Kimais Dialogen, Rückfrage vor dem Löschen; Engagements lassen sich in der Oberfläche löschen.
- Die Drehtag-Felder erscheinen in Kimais Zeiterfassungsformular, sobald ein passendes Projekt gewählt ist, nicht erst nach dem Speichern.
- Die Drehtag-Notiz ist Kimais Beschreibung des Eintrags: ein Feld statt zwei.
- Beginn und Ende werden mit Kimais Arbeitszeit-Rundung gerundet, bevor gerechnet wird, damit eine Zeile aufgeht.
- Die Grenzen 12 h und 60 h gelten für die reine Arbeitszeit, ohne Pausen und Reisezeit.
- Reisetage zählen nicht mehr für den 6./7. Tag und die Wochenmehrarbeit (TZ 12.1), außer das Regelwerk sagt es.
- PDF: Datum in der Sprache des Benutzers, Beträge in der Währung des Kunden, das Unterschriftsbild passt in sein Feld.
- Die Wochentabelle passt in 1280 px; die deutschen Texte folgen dem gemeinsamen Glossar.
- Fehlen nach einem Update Plugin-Migrationen, zeigen die Seiten den Installationsbefehl statt einer Fehlerseite; automatische Mails warten darauf.
#### Behoben
- Nachtminuten fehlten eine Stunde, wenn die Uhr zurückgestellt wurde.
- Ein Eintrag in einer anderen Zeitzone als der des Benutzers konnte die Wochenseite zum Absturz bringen.
- Wochenmehrarbeit einer Woche über einen Monatswechsel wurde in beiden Monaten bezahlt.
- Speichern der Wochenansicht übersprang den Sonntag und setzte einen anderswo gesetzten Tag der Drehwoche zurück.
- Speichern in Kimais Zeiterfassungsformular konnte ungültige Änderungen speichern oder die Drehtag-Daten des Tages leeren.
- Ein Nachtdreh, der nach Mitternacht endet, wurde mit einem späteren Eintrag desselben Datums zusammengelegt.
- Falsche Eingaben (ein Jahr, das keine Zahl ist, ein unbekanntes Regelwerk) gaben eine Fehlerseite statt 404 oder einem Formularfehler.
#### Hinweis
- Neue Spalten und Tabellen: nach dem Update `bin/console kimai:reload -n` und `bin/console kimai:bundle:drehzettel:install` ausführen. Gespeicherte Drehtag-Notizen wandern in die Beschreibungen der Einträge des Tages.

Alle Änderungen: https://github.com/shrippen/kimai-drehzettel-bundle/compare/v0.1.0...v0.2.0

## [0.1.0] — 2026-09-24

### English

The first release, for trial use in production: the TV FFS rules applied to your Kimai timesheets, with a week view, PDF timesheets and an API.

#### New
- TV FFS rules built in and editable: daily and weekly overtime, night work, Saturday, Sunday and holiday surcharges, break rule.
- Engagements: pay, dates and a ruleset snapshot per user and project.
- Week view and rules editor, with compliance warnings (more than 12 h a day or 60 h a week, rest time).
- Weekly and monthly timesheet PDF, with mail to the production.
- Public holidays detected automatically (together with the Working Hours & Holidays plugin, optional).
- Film day data in Kimai's own timesheet form.
- Versioned REST API for external clients (`/api/drehzettel/...`).
#### Note
- Needs Kimai 2.67 or newer and PHP 8.1 or newer. Install into `var/plugins/DrehzettelBundle` (the folder name must stay), then run `bin/console kimai:reload -n` and `bin/console kimai:bundle:drehzettel:install`.
- No payroll or legal advice: check every result against your contract.

All changes: https://github.com/shrippen/kimai-drehzettel-bundle/commits/v0.1.0

### Deutsch

Die erste Version, zum Ausprobieren im Betrieb: die Regeln des TV FFS auf deine Kimai-Zeiteinträge angewandt, mit Wochenansicht, Stundenzetteln als PDF und einer API.

#### Neu
- TV-FFS-Regeln eingebaut und bearbeitbar: tägliche und wöchentliche Mehrarbeit, Nachtarbeit, Zuschläge für Samstag, Sonntag und Feiertage, Pausenregel.
- Engagements: Gage, Zeitraum und eine Kopie des Regelwerks je Benutzer und Projekt.
- Wochenansicht und Regel-Editor, mit Warnungen (mehr als 12 h am Tag oder 60 h in der Woche, Ruhezeit).
- Wöchentlicher und monatlicher Stundenzettel als PDF, mit Mail an die Produktion.
- Feiertage werden automatisch erkannt (zusammen mit dem Plugin Arbeitszeiten & Feiertage, optional).
- Drehtag-Daten in Kimais eigenem Zeiterfassungsformular.
- Versionierte REST-API für externe Clients (`/api/drehzettel/...`).
#### Hinweis
- Braucht Kimai 2.67 oder neuer und PHP 8.1 oder neuer. Nach `var/plugins/DrehzettelBundle` installieren (der Ordnername muss bleiben), dann `bin/console kimai:reload -n` und `bin/console kimai:bundle:drehzettel:install` ausführen.
- Keine Lohn- oder Rechtsberatung: prüfe jedes Ergebnis gegen deinen Vertrag.

Alle Änderungen: https://github.com/shrippen/kimai-drehzettel-bundle/commits/v0.1.0
