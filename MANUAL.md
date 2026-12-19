# Domain Statistics - Reference Manual

How the package works today. Administrators only: every permission defaults to the admin role and every xref group is role 1.

## What is stored

**`DomainStatsDay`** (title `2026-12-16`) and **`DomainStatsMonth`** (title `2026-12`) are plain content records. The figures are
`liberty_xref` rows hung off them, one row per domain, the domain being the row's `xkey`:

| Item | On | xkey | xkey_ext | data (json) |
|---|---|---|---|---|
| `SITEDAY` | a day | the domain | that day's 5xx count | `requests`, `bytes`, `hits_2xx`..`hits_5xx`, `paths_5xx` and `clients_5xx` as `[[value, count], ...]` (top 10) |
| `SITEMONTH` | a month | the domain | the month's request count | the monthly summary row: `days`, `unique_visitors`, `bytes`, browser / crawler / AI crawler / unknown hits and bytes, status classes, `download_hits`, `top_crawlers` as `[[name, bytes], ...]` |
| `EVENT` | a day | the kind (update, deploy, block) | the text | none - typed in by hand, or loaded as an `event` line |

A changed figure never overwrites: the old row is archived (it keeps its dates) and a new one added, so the history of a
re-run is visible.

## The pages

Everything needs the `p_domainstats_view` permission (administrators by default); anyone else gets a not-found page.

- **Front page** (`/domainstats/`): how many days and months are loaded and for how many domains; a **Go to day** picker and a link to the
  Calendar; then three tabs. **Domains**: a table of domains by month for one chosen
  measure (requests, unique visitors, bytes sent, crawler and AI share of requests, 5xx errors); and the 40 most recent day-and-domain
  combinations that had 5xx errors on the **Errors** tab, each with its most common path and client address. The first month loaded and the month still running
  only hold the days loaded, so **per day** (on by default) divides counts and bytes by the days the month covers to make months comparable.
  Click a month heading for that month's page, or a date in the 5xx list for that day's. **Events** lists the latest events recorded on any day.
- **A day** (`view.php?content_id=...`): every domain's requests, bytes and status-code classes, then for each domain with 5xx errors the paths
  and client addresses behind them, and the day's events. Previous and next walk the days that are loaded.
- **A month**: every domain's days covered, requests, unique visitors, bytes, browser / crawler / AI crawler / unknown requests and 5xx errors,
  then each domain's top crawlers by bytes.

- **Calendar** (the calendar package's `package_page.php?pkg=domainstats`, linked from the menu and each day's page; needs the calendar package): one tile per
  loaded day, linking to that day's page. Each tile shows the day's requests across every domain with the change from the typical (median) earlier
  day, the 5xx total with the domain that had most, the number of 5xx paths that domain had not seen in the earlier days, and the day's events,
  and a green, amber or red mark. Amber: 5 or more 5xx, a new 5xx path, or traffic 1.5 times or half the typical day. Red: 50 or more 5xx, or traffic
  twice the typical day. The typical day is the median of up to 14 earlier loaded days, and nothing is said about traffic or new paths until
  3 are loaded. The thresholds are constants at the top of `DomainStatsReport`. Viewing needs `p_domainstats_view` (administrators). A viewer without
  `p_liberty_list_content` (granted to everyone by default) would see only their own items in the calendar, and the days belong to the administrator who loaded them.

## Loading data

`import_cli.php` is command line only (the package folder is web-served, so it refuses a web request):

    php import_cli.php [--dry-run] <site-root> [file|-]

`<site-root>` is the bitweaver site whose database receives the rows. Input is one JSON object per line, from a file or standard
input: `{"kind":"day","period":"2026-12-16","domain":"example.org","xkey_ext":"3","data":{...}}`. A month line has
`"kind":"month"` and a period of `2026-12`. An event line is `{"kind":"event","period":"2026-12-16","xkey":"php","xkey_ext":"8.5.9 to 8.5.13"}`:
`xkey` is what kind of event and `xkey_ext` its text; the same text on the same day is not added twice, and events already on the day (including ones
typed by hand) are kept. Running it again on the same input changes nothing, and a domain missing from an
input keeps its existing row. Rows are written as the first administrator.

Add `--dry-run` to check a feed before loading it: nothing is written, but it starts the site, confirms the package is active and an
administrator exists, reads the input, and reports how many periods are new and how many rows it would add, change or leave alone.
Run it as the web server's user, so that it also proves the command line can start the site the way the nightly job will.

The input is produced by whatever reads the logs; the lines above are the whole contract (see DEVELOPER.md for the fields). Load only completed
days: a day loaded part-way is archived and replaced when its final figures arrive, which is correct but leaves a needless history row.

## Setup

Install the package from the site's Administration > Install page. It is meant for one site only (the one whose database holds the
history).
