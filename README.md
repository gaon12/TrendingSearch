# TrendingSearch

TrendingSearch shows popular pages beneath an empty, focused MediaWiki search field. The list can also rank search submissions. As soon as you type, the list closes and the skin handles search suggestions as usual.

## Installation

1. Place this directory at `extensions/TrendingSearch` in a MediaWiki 1.47 or newer installation.
2. Add `wfLoadExtension( 'TrendingSearch' );` to the wiki's `LocalSettings.php`.
3. Run `php maintenance/run.php update` from the MediaWiki root to create the tables. Run it on an existing installation to add the page-view table and keep the existing search counts. The updater uses the generated SQL for MariaDB, MySQL, SQLite, or PostgreSQL.

## Configuration

All settings are optional. The following example shows the defaults.

```php
$wgTrendingSearchRankingSource = 'views';
$wgTrendingSearchRefreshSeconds = 60;
$wgTrendingSearchWindowSeconds = 3600;
$wgTrendingSearchMinHits = 3;
$wgTrendingSearchLimit = 10;
```

| Setting | Meaning | Range |
| --- | --- | --- |
| `$wgTrendingSearchRankingSource` | Activity used to rank pages | `views` (default) or `searches` |
| `$wgTrendingSearchRefreshSeconds` | Length of one ranking period in seconds | 1–3,600 |
| `$wgTrendingSearchWindowSeconds` | Number of seconds counted before the start of each ranking period | 1–604,800 |
| `$wgTrendingSearchMinHits` | Minimum views or search submissions for a page to appear | 1 or more |
| `$wgTrendingSearchLimit` | Maximum number of entries returned by the API and shown in the list | 1–50 (default 10) |

Invalid numeric bounds are clamped to the range shown. Use a search window at least as long as the refresh interval if you want consecutive rankings to cover every second.

## Skins and controls

Liberty and Whale work with the default settings. The list opens over the skin's navigation and uses the existing search form. Whale's list follows the skin's light or dark theme. Use a skin release that supports your MediaWiki version.

The extension automatically detects enabled text and search inputs in a form when they use `name="search"` or the `mw-searchInput` class. This also works for search fields created after the page loads, including fields in mobile search overlays.

If a skin uses a different search input or covers the list with its navigation, add the relevant option to `LocalSettings.php`. Use the skin's registration key, such as `vector-2022` or `whale`, as the array key.

```php
$wgTrendingSearchSkinOptions['my-skin'] = [
    'inputSelector' => 'input.site-search-field',
    'panelZIndex' => 1100,
];
```

`inputSelector` adds a CSS selector for the skin's existing search input. Use a selector that matches the input itself. The input must be associated with the skin's search form so TrendingSearch can submit that form. `panelZIndex` is an optional integer for skins with layered navigation. It defaults to 1000, with a built-in setting of 1003 for Liberty and Whale.

Existing `$wgTrendingSearchSelectors` entries continue to work. If both settings specify a selector for the same skin, `inputSelector` takes precedence.

Click the empty field or reach it with Tab to open the list. Click anywhere in a result row, including its rank number and padding, to submit the skin's search form. The arrow keys move through the entries while focus stays in the search field. Press Enter to run the highlighted search or Escape to close the list.

The list opens below the search field when it fits there. It can open above the field if there is more room. A scrollbar appears only when the results are taller than the available space, and the heading stays visible while you scroll.

The dropdown uses the active skin's MediaWiki color variables. Whale uses its own theme colors. Liberty follows its skin preference for light or dark mode and follows the browser's color scheme when the preference is set to automatic.

## Counting and caching

A new installation starts with an empty ranking. The extension records activity after it is loaded and its database tables exist. Eligible pages appear after they reach the minimum count and the next ranking is published.

- The view counter records ordinary GET requests that display the current revision of a publicly readable page in the main namespace. Direct URLs, article links, `Special:Random`, and search result links all count when the destination page is displayed. Requests served entirely by a CDN or another HTML cache are outside this count.
- The search counter records first-page `Special:Search` requests whose query matches an existing public page title in the main namespace. Exact-title search redirects count as search submissions. A page view after a search is recorded separately.
- Both counters skip requests from accounts that MediaWiki identifies as bots with `User::isBot()`. Anonymous crawlers and browser automation can still count. Previously recorded activity can affect rankings until it leaves the configured time window.
- `trendingsearch_views` and `trendingsearch_hits` store counters by page ID and second. Their records contain counts, page IDs, and timestamps.
- The `trendingsearch_ranks` table stores the ordered page IDs for a completed period and ranking source. The first request in a new period calculates the ranking. Later requests during that period reuse it, even on installations without a shared object cache or a scheduled job.
- Page titles are resolved and checked for anonymous and current-user read access before each API response. A private wiki or an empty ranking produces no trending list.
- Publishing a new ranking removes snapshots more than one hour behind the current period and activity counters more than seven days behind it.

## Ranking API

Send a GET request to `rest.php/trendingsearch/v1/ranking` under your wiki's script path. The response includes the ranked titles in `terms`, the number of seconds until the next refresh period in `refreshIn`, and the configured activity in `source`.

```json
{
  "trendingsearch": {
    "terms": ["Example page"],
    "refreshIn": 42,
    "source": "views"
  }
}
```

The API returns an empty `terms` array when there are no qualifying titles.

Existing integrations can continue to call `api.php?action=trendingsearch`. That Action API endpoint now returns JSON by default and still accepts explicit MediaWiki format options such as `format=jsonfm`. The dropdown uses it as a fallback if the REST request fails.

## Maintaining the database schema

Each table is defined once in MediaWiki's abstract schema format. Edit the JSON definition for the table you want to change and run the corresponding command from the MediaWiki root with the development dependencies installed.

```sh
php maintenance/run.php generateSchemaSql --json extensions/TrendingSearch/sql/trendingsearch_hits.json --sql extensions/TrendingSearch/sql --type=all
php maintenance/run.php generateSchemaSql --json extensions/TrendingSearch/sql/trendingsearch_ranks.json --sql extensions/TrendingSearch/sql --type=all
php maintenance/run.php generateSchemaSql --json extensions/TrendingSearch/sql/trendingsearch_views.json --sql extensions/TrendingSearch/sql --type=all
```

Commit the JSON definition and its generated SQL together. If a future change needs to alter a table that already exists, also generate and register an upgrade patch through MediaWiki's schema updater.

## Continuous integration

The [GitHub Actions workflow](.github/workflows/ci.yml) checks PHP, JavaScript, JSON, and Bash syntax on pushes and pull requests. It installs MediaWiki 1.47 with SQLite and checks both ranking endpoints. It verifies page views from several navigation paths, the separate search ranking, the configured list limit, and an explicit HTML format request to the Action API.

The workflow restarts the test server after changing the list limit or ranking source in `LocalSettings.php` and uses the same SQLite database for all checks.

To check a local test wiki with a known ranking, pass its script URL and the expected title to the same script.

```sh
bash tests/check-ranking-api.sh http://127.0.0.1:8080 'TrendingSearch smoke page'
```

Pass more titles to check their order, or omit them to check an empty ranking. The script expects `views` by default. Set `EXPECTED_RANKING_SOURCE=searches` to check a wiki configured to rank searches. The script uses Bash, curl, and PHP.

## License

TrendingSearch is available under the [MIT License](LICENSE).
