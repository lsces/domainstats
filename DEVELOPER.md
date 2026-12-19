# Domain Statistics - developer notes

- **No tables.** Everything is `liberty_xref` rows on two pure `liberty_content` types, the same shape as health's `HealthDay`.
  The schema is the xref group and item rows in `admin/schema_inc.php`; adding a measure is a new item, not a migration.
- **Time is the container, the domain is the key.** A domain has no single date, and Calendar lists content by `event_time`
  (set to midday UTC on the day, the 15th for a month), so the day record is what the calendar sees. A domain's history is the
  `SITEDAY` / `SITEMONTH` rows for that `xkey`; a `StatsSite`-style holder can be added later without moving data.
- **`DomainStatsPeriod`** holds the shared code; `DomainStatsDay` and `DomainStatsMonth` add the type guid, the title pattern and the
  `event_time`. `findOrCreate( $title )` is the importer's entry point.
- **Import** goes through `LibertyContent::reconcileXrefItem()` keyed on `xkey`, which archives rows it is not told about. So
  `import_cli.php` first copies the period's live rows for domains not in the input into the wanted list; `xorder` is always 0 so a
  new domain never renumbers the others. Send only completed days: a figure that changes archives and re-adds its row.
- **Bootstrap from the command line** by setting `$_SERVER['DOCUMENT_ROOT']` to the site root before including
  `kernel/includes/setup_inc.php` (`BIT_ROOT_PATH` comes from it, and with it the site's `config/` and database), and setting
  `$gBitUser->mUserId` to an administrator. The usual xref lookups hide rows from a command-line user, so the importer reads live rows
  with its own query.

## Importer input contract

One JSON object per line:

| Field | Meaning |
|---|---|
| `kind` | `day`, `month` or `event` (an event line carries `period` as a day, `xkey` and `xkey_ext` only; it is matched on its text, so several events can share a kind) |
| `period` | `YYYY-MM-DD` for a day, `YYYY-MM` for a month |
| `domain` | the host the figures are for; stored as the row's `xkey` (32 characters at most) |
| `xkey_ext` | a short string shown with the row: the day's 5xx count, or the month's request count |
| `data` | the figures, a JSON object. Day: `requests`, `bytes`, `hits_2xx`, `hits_3xx`, `hits_4xx`, `hits_5xx`, `paths_5xx` and `clients_5xx` as `[[value, count], ...]`. Month: `month`, `first_day`, `last_day`, `days`, `requests`, `unique_visitors`, `bytes`, `browser_hits`, `browser_bytes`, `crawler_hits`, `crawler_bytes`, `ai_crawler_hits`, `ai_crawler_bytes`, `unknown_hits`, `unknown_bytes`, `hits_2xx` .. `hits_5xx`, `download_hits`, `download_bytes`, `top_crawlers` as `[[name, bytes], ...]` |

The pages read `data` with `json_decode`, so a field that is missing shows as 0 or blank; extra fields are kept and ignored.

## Pages and queries

`index.php`, `view.php` and `includes/DomainStatsReport.php`. The report class holds every query and they are all reads (the only writer is
`import_cli.php`): `monthMatrix()`, `recent5xx()`, `periodRows()`, `dayEvents()`, `neighbour()`, `summary()`. They read live rows only
(`end_date IS NULL`), so archived rows - the history of a figure that was later corrected - are never shown. Counts are formatted in PHP, not in
the templates. `view.php` takes a `content_id` and works out from `content_type_guid` whether it is a day or a month, so one page serves both
(`getDisplayUrl()` on the content classes points at it).

## Producing the input from nginx

Not part of the package: it depends on the log format and the report tool in use. The feed used here reads nginx's combined access log with
the host appended as the last field. Things worth knowing if you write your own:

- **Archives are size-rotated, not daily**, so an archive named for a date holds the days up to that date's small hours: to cover a day, read the
  archives named on or after it plus the live log. The same line can appear in two files at a rotation boundary; drop duplicates.
- **A few log lines have no host at the end** (requests answered at server level, such as a blocked crawler). Count them under a name of their
  own rather than guessing a domain from the last field.
- **Send complete days only.** Today's day is partial, and a changed figure archives and re-adds its row.
- Retention is whatever the log rotation keeps (about 33 days here), so the first load can reach back only that far; the monthly summary rows
  come from the report tool's own history and are not limited by it.

## Installing and testing

Install from Administration > Install; the package registers its permissions and xref items there. The installer's Cleanup stage grants the
permissions their default roles; administrators pass every permission without it.

To test the importer: install into a throwaway database, run `import_cli.php` on a small input twice (the second run should report everything
unchanged), then change one figure and run it again (one row archived, one inserted, the rest unchanged), and read the rows back with `isql`.
