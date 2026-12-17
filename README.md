# TrendingSearch

TrendingSearch ranks recent wiki searches for publicly readable page titles.

## Installation

1. Place this directory at `extensions/TrendingSearch` in a MediaWiki 1.43 or newer installation.
2. Add `wfLoadExtension( 'TrendingSearch' );` to the wiki's `LocalSettings.php`.
3. Run `php maintenance/run.php update` from the MediaWiki root to create the tables. SQL schemas are included for MariaDB, MySQL, SQLite, and PostgreSQL.

## Configuration

All settings are optional. The following example shows the defaults.

```php
$wgTrendingSearchRefreshSeconds = 60;
$wgTrendingSearchWindowSeconds = 3600;
$wgTrendingSearchMinHits = 3;
$wgTrendingSearchLimit = 10;
```

| Setting | Meaning | Range |
| --- | --- | --- |
| `$wgTrendingSearchRefreshSeconds` | Length of one ranking period in seconds | 1–3,600 |
| `$wgTrendingSearchWindowSeconds` | Number of seconds counted before the start of each ranking period | 1–604,800 |
| `$wgTrendingSearchMinHits` | Minimum search count for a page to appear | 1 or more |
| `$wgTrendingSearchLimit` | Maximum number of entries shown | 1–50 |

Invalid numeric bounds are clamped to the range shown. Use a search window at least as long as the refresh interval if you want consecutive rankings to cover every second.

## Counting and caching

- The extension counts first-page `Special:Search` requests whose query matches an existing page title in the main namespace, including exact-title redirects. Native autocomplete requests and autocomplete links that go directly to a page do not create a search count.
- The `trendingsearch_hits` table stores one counter per page ID and second. It stores no raw query text, user ID, or IP address.
- The `trendingsearch_ranks` table stores the ordered page IDs for a completed period. The first request in a new period calculates the ranking. Later requests during that period reuse it, even on installations without a shared object cache or a scheduled job.
- Page titles are resolved and checked for anonymous and current-user read access before each API response. A private wiki or an empty ranking produces no trending list.
- Publishing a new ranking removes snapshots more than one hour behind the current period and search counters more than seven days behind it.

Use `api.php?action=trendingsearch&format=json&formatversion=2` to check the current ranking. The response contains the displayed titles and the number of seconds until the next refresh period.
