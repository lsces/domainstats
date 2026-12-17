# Domain Statistics

A [Bitweaver](https://github.com/lsces/bitweaver) package that keeps a day-by-day and month-by-month history of web traffic and
server errors for every domain a web server hosts, loaded from the nginx logs, so the history is queryable from one site's
database and covered by that database's backups.

**Status: new, in development.** The data model, the command-line importer and the first viewing pages (a month-by-domain table, the
recent 5xx errors, one day or month in detail) are in place; a calendar view and the dated administrator events come next.

- One record per day and per month; the figures for each domain hang off it as cross-reference rows.
- Per domain per day: requests, bytes, the status-code classes, and the top paths and client addresses behind any 5xx errors.
- Per domain per month: the whole monthly summary a traffic report produces, including the crawler breakdown.
- Dated administrator events (an update, a deploy, a block) can be added to a day to explain what the traffic did.

Not the same as the older `stats` package, which counts page views from inside one site. This one reads the web server's own
logs, so it also sees requests that never reach PHP and applications that are not bitweaver.
