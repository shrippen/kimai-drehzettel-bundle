# Eigene Abrechnungen mit dem Plugin vergleichen

Alles bleibt auf deinem Rechner. Der Ordner `reference/` ist für Git gesperrt; echte
Stundenzettel und Abrechnungen gehören nie ins Repo.

## Welche Wochen

Drei bis fünf reichen, wenn jeder dieser Fälle einmal vorkommt:

- mehr als 50 Stunden in der Woche
- ein 6. oder 7. Arbeitstag
- ein Samstag, ein Sonntag, ein Feiertag
- ein Dreh über Mitternacht, am besten in den Samstag oder Sonntag
- ein Tag mit begonnener 11. oder 12. Stunde (z. B. 10:20 h)

## Eintragen

1. `reference/wochen.json` anlegen, Vorlage ist `tests/fixtures/production_weeks.json`.
2. Je Woche abschreiben, was auf Stundenzettel und Abrechnung steht:

| Feld | Inhalt |
|---|---|
| `name` | frei, z. B. „Woche 1“; kein Titel, keine Firma |
| `ruleset` | `tv_ffs_2024`, `tv_ffs_2024_reduced` (80 %) oder `quarter_hour` |
| `weekly_gage` oder `daily_gage` | die Gage, siehe unten |
| `catering_deduction` | Abzug je Catering-Tag, wenn es einen gibt |
| `days` | `date`, `begin`, `end`, `break` (Minuten); nur wo es zutrifft `catering`, `travel` mit `true`, `extra_pay` |
| `holidays` | Daten der Feiertage der Woche als `2026-05-01`, auch wenn nur die Nacht davor hineinreicht |
| `expected` | die Werte der Produktion: `work`, `night`, `daily_overtime`, `weekly_overtime`, `day_pay`, `pay`; was nicht draufsteht, weglassen |

3. `php tests/compare.php reference/wochen.json` nennt jede Abweichung mit `DIFF`.

`pay` ist brutto, ohne Urlaubs- und Sozialabgaben. Wochenmehrarbeit und die Mehrarbeit des
6. und 7. Tags stecken nur in `pay`, nicht in `day_pay` (bei `quarter_hour` hat der 6. und
7. Tag einen festen Zuschlag, der auch in `day_pay` steht).

## Anonymisieren, bevor du etwas weitergibst

- **Weglassen:** Name, Funktion, Produktion, Firma, Ort, Notizen, Unterschrift. Das Format
  kennt dafür keine Felder und lehnt fremde Felder ab.
- **Datum:** um ganze Wochen verschieben, damit die Wochentage bleiben. `holidays`
  mitverschieben. Ausnahme: Wochen mit Zeitumstellung und Heilige Drei Könige,
  Fronleichnam, Mariä Himmelfahrt, Allerheiligen (dort zählt das Datum).
- **Gage:** auf 1500 umrechnen: jeder Betrag × 1500 ÷ deine Wochengage. Bei einer
  Tagesgage auf 300: × 300 ÷ deine Tagesgage. Catering-Abzug und Zusatzgage genauso.
  Rundungen bis 2 Cent je Tag sind dann normal.

## Melden

Je Abweichung genügt: der Fall („6. Tag“), die `DIFF`-Zeile und, falls bekannt, die Regel
der Produktion. Daraus entsteht eine erfundene Woche mit demselben Fall als Test.
