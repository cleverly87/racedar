# Data files and formats

All imports are CSV with a header row. Import in this order, because each links to the one before:

1. **clubs** → 2. **sources** → 3. **races** → 4. **athletes**

Records are matched by `slug` (or by name if there's no slug), so running an import again **updates** records instead of duplicating them. Fix the CSV and re-run at any time.

Fields that hold several lines in WordPress (top 5, field benchmarks, links) use `;;` between lines in a CSV.

---

## clubs — `data/clubs-wales.csv`

| Column | Notes |
|---|---|
| `club_name` | Required |
| `slug` | Web address name, e.g. `swansea-harriers` |
| `nation`, `region` | e.g. `Wales`, `West Wales` (region optional) |
| `town`, `website` | Optional |
| `club_type_guess` or `club_type` | Athletics club, Running club, Trail & fell club, Triathlon club |
| `affiliated_to` | e.g. Welsh Athletics |

Extra columns (like `source`, `checked`) are ignored.

## sources — `data/sources-wales.csv`

| Column | Notes |
|---|---|
| `source_name` | Required |
| `url` | Leave blank if unknown; the source shows amber until it's filled in |
| `url_checked` | yes / no |
| `source_type` | Governing body, Entry & results platform, Regional league, … |
| `nations`, `regions` | Coverage. `nations` separated by `;` |
| `race_types`, `provides`, `format` | Free text |
| `check_method` | `Automatic`, `Change-watched` or `Manual` |
| `check_frequency` | `Nightly`, `Weekly`, `Monthly`, `As needed` (anything in brackets is ignored) |
| `priority` | 1, 2 or 3 |
| `permission`, `notes` | Free text |
| `expect_text` | Optional: text that should always be on the page |

## races — `data/races-wales.csv`

| Column | Notes |
|---|---|
| `title` | Required |
| `slug` | Web address name. Use a year suffix for one-off fixtures (e.g. league rounds) |
| `date` | `YYYY-MM-DD`, or blank if not confirmed |
| `month_hint` | 1–12, the usual month while the date is TBC |
| `date_note` | e.g. "Usually early November", "Venue TBC" |
| `place` | Venue and town |
| `nation`, `region` | e.g. `Wales`, `West Wales` |
| `lat`, `lng` | Map position (right-click the spot on OpenStreetMap → "Show address" shows the numbers) |
| `distance` | Text shown on the page, e.g. "10km, 3km & 1km" |
| `headline` | `5k`, `10k`, `10mile`, `half`, `marathon` or `other`. Drives the finish estimator and fast-field tag |
| `type` | Road, Track, Cross country, Trail, Mountain or Relay |
| `licensed` | yes / no |
| `entry_url`, `organiser_url`, `fee`, `course_record` | Optional |
| `results_url` | Optional. Where the full results are published; finalap links to them rather than storing them. Left alone if the column is missing |
| `source` | Source name or slug (import sources first) |
| `top5` | See below |
| `field` | See below |
| `status` | `publish` (default), `draft` or `pending` |

### Top 5 format

One finisher per line (`;;` between lines in a CSV):

```
2026 | W | 1 | Name | Club | 33:10
2026 | M | 1 | Name | Club | 28:21
```

`W` = women, `M` = men. Up to five per year and category. If a finisher's name matches a published athlete profile, the race page links to it.

### Field benchmarks (for "Where would you finish?")

One year per line:

```
2026 | finishers | winner | 10% | 25% | 50% | 75% | 90%
2026 | 2800 | 28:21 | 36:30 | 41:00 | 47:30 | 55:00 | 62:00
```

To get them: open the official results, sort by time, take the total number of finishers, then read the time at the 10%, 25%, 50%, 75% and 90% positions (e.g. 280th, 700th, 1,400th, 2,100th and 2,520th of 2,800). About two minutes per race.

### Fast-field tag

Set automatically when last year's winner (from the benchmarks, or the top 5 if there are no benchmarks) beat:
5km under 15:00 · 10km under 30:00 · 10 miles under 60:00 · half marathon under 70:00.

## athletes — `data/athletes.csv`

| Column | Notes |
|---|---|
| `name` | Required |
| `club` | Club name or slug (import clubs first) |
| `prev_clubs`, `category`, `events` | Optional |
| `k5_track`, `k5_road`, `k10_track`, `k10_road` | Best times. Always show both track and road |
| `extra1_label`, `extra1`, `extra2_label`, `extra2` | Two extra stats, e.g. Marathon PB |
| `highlight` | One line, e.g. "Nine-time Welsh XC champion" |
| `coach_links` | `Label | URL`, several separated by `;;` |
| `social_links` | `Instagram | Label | URL` or `YouTube | Label | URL`, separated by `;;`. Instagram and YouTube only |
| `po10_url` | Where the figures were checked |
| `checked_on` | `YYYY-MM-DD` |
| `consent` | `yes` publishes the profile. Anything else saves it as a **draft** |

**Rules for athlete data:** seniors only, public race data only. No dates of birth, addresses, schools or contact details. Record consent before publishing.


## Newer columns (v0.2)

**races**: `pro` (yes/blank: shows in Pro races instead of the main calendar), `pro_series` (e.g. "Diamond League"), `country` (pro races anywhere in the world; empty = UK), `pro_contacts` (public race contacts, `Label | email, phone or web address`, lines separated by `;;`), `elite_route` (`entry`, `organiser`, `agent` or blank = not known), `elite_url` (elite entry or contact page), `elite_notes`, `affiliate_url` (optional affiliate entry link; private).

Pro races are elite professional races (majors, Diamond League, elite-field road races). National championships stay in the main calendar.

All are optional. Existing files without these columns still import.

**clubs**: `lat`, `lng` (roughly where the club is based, its town is fine). Used to suggest nearby athletes to race organisers. 70 Welsh clubs are filled in from the town in the club name; please check them.
