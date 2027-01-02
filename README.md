# finalap

Every UK race in one place: a race calendar with a map, past top 5 times, a "where would you finish?" estimator, and a who's-who of local club runners. Starting in South Wales.

Built on WordPress: **GitHub holds the code, WordPress is the CMS, Krystal hosts it, Namecheap holds the domain.**

## Coming soon mode and Pro races

The site starts **closed**. Until you tick **Settings → finalap → Site is live**, visitors only see a coming-soon page at every address, the data API and forms refuse them, and search engines are told to stay away. Signed-in administrators, editors and race editors see the real site (with an orange "Coming soon mode" reminder in the top bar), and the bot can still add races. Details: `finalap-core/includes/launch.php`.

**Pro races** are hidden from the public until you tick **Show Pro races** on the same screen. You can still build them while signed in.

## Try it in WordPress Playground

**[▶ Open finalap in WordPress Playground](https://playground.wordpress.net/?blueprint-url=https://raw.githubusercontent.com/cleverly87/finalap/HEAD/blueprint.json)**

This builds a throwaway WordPress site in your browser from the latest code on GitHub: it installs the finalap plugin and theme, loads the Welsh clubs, sources and races plus four made-up demo athletes, and logs you in as admin (dashboard at `/wp-admin`). Nothing is saved: reload the link for a fresh site.

Good to know:
- It reads this repo directly, so it **only works while the repo is public**. Once you make it private, use staging instead.
- Push a change and reopen the link to test it (GitHub can take a minute to serve the new files).
- Emails from the forms aren't sent, and the nightly checker doesn't run on its own. Use **Sources → Check now** to try it.
- The map loads Leaflet from a CDN here, and the site uses the system font (the deploy adds the self-hosted ones).
- Dewi and Dafydd import as **drafts** (no consent yet). The demo athletes in `playground/demo-athletes.csv` are fake and must never be imported on the real site.
- The setup steps are in [`blueprint.json`](blueprint.json).

## What's in this repo

```
finalap-core/        WordPress plugin: races, athletes, clubs, sources, checker, API, forms, importers
finalap-theme/       WordPress theme: home, find a race (list + map), race pages, local legends
data/                Starter data: 104 Welsh clubs, 23 fixture sources, 17 races, 2 athletes
docs/SETUP.md        One-off infrastructure checklist (hosting, domain, WordPress, SSH, GitHub)
docs/DATA.md         CSV formats for imports, top 5 and field benchmarks
docs/SECURITY.md     Security setup: what the code does and the one-off checklist
scripts/vendor.sh    Copies the map library and fonts in at deploy time
blueprint.json       WordPress Playground setup (the "Try it" link above)
playground/          Fake demo athletes, for Playground only
.github/workflows/   Deploy (staging on push, live on approval) and Import data
```

## Getting started

1. Work through **[docs/SETUP.md](docs/SETUP.md)** (about an hour, once).
2. In GitHub, add the repository variable `DEPLOY_ENABLED` = `true` (Settings → Secrets and variables → Actions → Variables). Until then, pushes only run the code checks and skip deploying.
3. Push to `main`: the plugin and theme deploy to staging.
4. Activate **finalap core** (plugin) and **finalap** (theme) on staging.
5. Run the **Import data** workflow with *dry run* ticked, check the report, then run it for real.
6. When staging looks right, run **Deploy** → `production` and approve.

## How the site works

### Content (WordPress admin)

| Menu | What it is |
|---|---|
| **Races** | Every fixture. Date (or usual month while TBC), venue, map position, distances, race type, region, entry links, top 5 by year, field benchmarks |
| **Athletes** | Senior club runners. Track and road 5km/10km bests, two extra stats, Coach and Socials links. Can't be published until consent is ticked |
| **Clubs** | Affiliated clubs. Athletes link to their current club |
| **Sources** | Private. Every site races come from, with the checker's status light |
| **Tools → finalap import** | CSV imports, for when the command line isn't available |
| **Races → Referrals** | How many visitors finalap sent to each race's entry page, website or elite entry page, by month, with CSV export |
| **Settings → finalap** | Alert email, referral tags, security settings and the security checklist |

Pages created automatically on activation: **Race organisers** (add your race + invite athletes, in the top menu), **Corrections and removals**, **Pro races**, **Organiser terms** (draft), **Injury & science** (placeholder), **Privacy** (fill in before launch).

### Pro races

Tick **Pro / elite race** on a race and it moves out of the main calendar, the map and the home page lists into its own **Pro races** page. For each pro race, the aim is to find out the correct way for elite athletes to get in (entry site, organiser or elite coordinator) and record it on the race. finalap acts as a finder, not an athlete's agent. Pro races can be anywhere in the world (set **Country**), and can have a series label (e.g. "Diamond League"), **Elite entry** details (how elite athletes get in, the elite entry page, notes), and **Race contacts** (elite coordinator, media and so on, as the race publishes them). The page filters by country and race type, and has an **Ask about elite entry** form where athletes tell you which race and their bests; it's emailed to you to follow up. National championships aren't pro races: they stay in the main calendar.

### Referral tracking

Every Enter, Race website and Watch button goes through a finalap short link (`/go/123/entry`), which counts the click and sends the visitor straight on with `utm_source=finalap` added. Each click is added in the database in one step, so clicks that arrive at the same moment are all counted. Organisers then see finalap in their own analytics, and you have the numbers under **Races → Referrals** to pitch featured listings or referral fees. If an entry platform gives you an affiliate link, put it in **Affiliate entry link** on the race and the Enter button uses it instead. No cookies and no IP addresses are stored.

### Race invitations

On **Race organisers** (top menu, `/race-organisers/`), organisers can add their race for free and fill in an invitation request:

- **Race**: found by typing its name into a search box of upcoming races. If theirs isn't listed, ticking "My race isn't listed" opens the add-a-race fields in the same form; the race is saved as **pending** for you to review.
- **Nearby athletes**: once the race is chosen, athletes are sorted by how far their **club** is from the race (we don't know where athletes live), within 25, 50 or 100 miles or any distance. Searching by name finds anyone, however far. Club positions come from the club's town (`lat`/`lng` in the clubs file; 70 of the 104 Welsh clubs are filled in from the town in the club name and marked unchecked).
- **Athletes**: search and pick up to 10 from finalap, name others who aren't on the site, and/or ask for suggestions, plus the level they're after.
- **Package**: free entry, travel, accommodation, appearance fee, prize money, time or course-record bonus, paid pacing, each with its own details (amounts, nights, prizes by position).
- **Terms**: they must tick that they agree to the **Organiser terms** page, which includes finalap's finder's fee, due only if an introduced athlete turns up and runs. The page is created as a **draft with the fee left blank**: decide the fee and get the wording checked before you rely on it.

Every athlete card has an "Organisers: invite…" link. The request is emailed to you, with the time the terms were accepted, so keep the email as your record. finalap holds no athlete contact details, so you pass it on yourself.

### The source checker

Runs nightly (set up the server cron in SETUP.md step 7). For every source set to *Automatic* or *Change-watched*:

| Response | Light | Meaning |
|---|---|---|
| 2xx, unchanged | 🟢 | Fine |
| 2xx, page changed | 🟠 | Look for new fixtures, then **Mark reviewed** |
| 2xx, expected text missing | 🟠 | Maintenance page or empty list |
| 301/308 | 🟠 | Moved permanently: update the address |
| 401/403/429 | 🟠 | Blocked or rate-limited: checks drop to weekly; consider asking permission |
| 404/410 | 🔴 | Gone (often a new season's page) |
| 5xx / no response | 🟠 then 🔴 | Red after 3 failures in a row |

Red sources are emailed to you. The dashboard panel **finalap today** shows broken and changed sources and races waiting for review. The checker identifies itself as `finalap-checker`, respects robots.txt and waits between requests.

Run it by hand: `wp finalap check` (all due) or `wp finalap check <source-id>`.

### Finding races and athletes

**Find a race** searches every upcoming race in the database, then shows the matches 25 to a page. Filters run before paging, so a search always covers every race, never just the first page. You can filter by:

- region
- distance from a town or your location (10, 25, 50 or 100 miles)
- month or a date range
- race type
- fast fields only

You can also sort soonest first or nearest first. The map shows every matching race, not just the current page. Each search has its own web address, so it can be bookmarked or shared, and it works without JavaScript.

**Local legends** works the same way: search by name, club or event, filter by club, 24 to a page.

Where a form needs a race, a club, a town or an athlete, it uses a search box instead of a drop-down: the invitation form, the correction form, and the club and source fields in the admin. The site can grow to thousands of races, clubs and athletes without the forms slowing down.

### Data API

Public, cached for an hour. Lists are paged with `page` and `per_page` (up to 100). The total number of matches and pages are in the `X-WP-Total` and `X-WP-TotalPages` response headers.

- `GET /wp-json/finalap/v1/races` with optional:
  - `region` (includes its sub-regions) and `type`
  - `month` (`YYYY-MM`, or `1`–`12` for the next such month), `from` and `to` (`YYYY-MM-DD`)
  - `near=lat,lng` with `radius` (km, default 50), and `sort=distance` to list nearest first
  - `fast=1`
  - `pro=1` (pro races only; they're left out otherwise)
  - `limit` still works as another name for `per_page`
- `GET /wp-json/finalap/v1/athletes` with optional `q` (name, club or event), `club` (ID), `near=lat,lng` with `radius` (km, `0` = any) and `sort=distance`. With `near`, each athlete gets `club_km`.
- `GET /wp-json/finalap/v1/races/search?q=` and `GET /wp-json/finalap/v1/towns?q=`: name searches for the search boxes.

For scrapers run from GitHub (needs the **finalap bot** user and an Application Password; see SETUP.md step 10):

- `GET /wp-json/finalap/v1/sources/due`
- `POST /wp-json/finalap/v1/sources/{id}/result` with `code`, `health`, `error`, `changed`
- `POST /wp-json/finalap/v1/races/draft` with race fields. Duplicates are matched on `source_ref`, or title + date. Races arrive as **drafts** for you to review.

### Privacy

- Athlete profiles hold public race data only, and only with consent.
- No user accounts. The correction and race forms email you and store none of the sender's details.
- "Races near you" keeps the chosen area in a cookie in the visitor's own browser, rounded to about 1km.
- Fonts and the map library are self-hosted: the deploy copies them in (`scripts/vendor.sh`), so no visitor data goes to Google or a CDN.
- Spam protection uses a hidden field and a short rate limit, not a CAPTCHA.
- Referral counts are totals per race per month. No cookies, no IP addresses.

### Security

See **[docs/SECURITY.md](docs/SECURITY.md)**.

### Map tiles

The race map uses Leaflet with OpenStreetMap's free tiles, which is fine for a site of this size. OpenStreetMap's tile usage policy asks heavy users to move to a tile provider, so if traffic grows switch the tile address in `assets/js/finalap.js` to a provider such as MapTiler or Stadia (both have free tiers).

## Day-to-day

- **Edit code** → commit to `main` → staging updates automatically → check it → run **Deploy** → `production`.
- **Add races** → in the admin, through the race form, or by adding rows to `data/races-wales.csv` and running **Import data**.
- **Each morning** → glance at **finalap today** on the dashboard.

## Database

finalap uses WordPress's own MySQL/MariaDB database (Krystal provides it), plus two tables of its own:

| Table | What it holds |
|---|---|
| `finalap_race_index` | One row per published race: date, month, map position and flags. It's what makes searching by date and distance, counting and paging fast. It's a copy of what's on each race, kept up to date automatically and rebuilt nightly. If it ever looks wrong, run `wp finalap reindex`. |
| `finalap_clicks` | Referral clicks per race, per month, per link type. |

Both are created or updated automatically: the deploy runs `wp finalap upgrade`, and the site also does it on the first visit after an update. The table names start with your WordPress table prefix (usually `wp_`).

## Results

finalap doesn't store race results. Full results stay on the organiser's or timing company's site: put the address in **Full results link** on the race and the race page shows a "Full results" button. For each race, finalap keeps only the summary it needs:

- **Top 5 by year** (men and women): shown on the race page, and used for the fast-field tag.
- **Field benchmarks** (number of finishers and the 10/25/50/75/90% times): used for "where would you finish?". See [docs/DATA.md](docs/DATA.md) for how to read them off the official results in a couple of minutes.

Local legends profiles hold each athlete's bests and highlights, checked against public results such as Power of 10.

## Not yet built

- Scrapers for OpenTrack and Fabian4 listings (the API endpoints are ready for them)
- Injury & science section with the interactive muscle map
- England, Scotland and Northern Ireland data
