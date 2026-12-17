# TrendingSearch

TrendingSearch shows a ranked list beneath an empty, focused MediaWiki search field. As soon as you type, the list closes and the skin handles search suggestions as usual.

## Installation

1. Place this directory at `extensions/TrendingSearch` in a MediaWiki 1.47 or newer installation.
2. Add `wfLoadExtension( 'TrendingSearch' );` to the wiki's `LocalSettings.php`.
3. Run `php maintenance/run.php update` from the MediaWiki root to create the tables. The updater uses the generated SQL for MariaDB, MySQL, SQLite, or PostgreSQL. It keeps existing tables and their data.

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

Click the empty field or reach it with Tab to open the list. The arrow keys move through the entries while focus stays in the search field. Press Enter to run the highlighted search or Escape to close the list. Selecting an entry submits the search form used by the skin.

## Counting and caching

A new installation starts with an empty ranking. TrendingSearch ranks only the searches it records after the extension is loaded and its database tables are created. The list first appears once a page title reaches the minimum search count and the next ranking is published.

- The extension counts first-page `Special:Search` requests whose query matches an existing page title in the main namespace, including exact-title redirects. Native autocomplete requests and autocomplete links that go directly to a page do not create a search count.
- The `trendingsearch_hits` table stores one counter per page ID and second. It stores no raw query text, user ID, or IP address.
- The `trendingsearch_ranks` table stores the ordered page IDs for a completed period. The first request in a new period calculates the ranking. Later requests during that period reuse it, even on installations without a shared object cache or a scheduled job.
- Page titles are resolved and checked for anonymous and current-user read access before each API response. A private wiki or an empty ranking produces no trending list.
- Publishing a new ranking removes snapshots more than one hour behind the current period and search counters more than seven days behind it.

## Ranking API

Send a GET request to `rest.php/trendingsearch/v1/ranking` under your wiki's script path. This is the endpoint used by the search dropdown. It returns JSON with the ranked titles in `terms` and the number of seconds until the next refresh period in `refreshIn`.

```json
{
  "trendingsearch": {
    "terms": ["Example page"],
    "refreshIn": 42
  }
}
```

The API returns an empty `terms` array when there are no qualifying titles.

Existing integrations can continue to call `api.php?action=trendingsearch`. That Action API endpoint now returns JSON by default and still accepts explicit MediaWiki format options such as `format=jsonfm`. The dropdown uses it as a fallback if the REST request fails.

## Maintaining the database schema

Each table is defined once in MediaWiki's abstract schema format. Edit `sql/trendingsearch_hits.json` for the counters or `sql/trendingsearch_ranks.json` for the ranking cache. Run the corresponding MediaWiki command from the MediaWiki root with the development dependencies installed.

```sh
php maintenance/run.php generateSchemaSql --json extensions/TrendingSearch/sql/trendingsearch_hits.json --sql extensions/TrendingSearch/sql --type=all
php maintenance/run.php generateSchemaSql --json extensions/TrendingSearch/sql/trendingsearch_ranks.json --sql extensions/TrendingSearch/sql --type=all
```

Commit the JSON definition and its generated SQL together. If a future change needs to alter a table that already exists, also generate and register an upgrade patch through MediaWiki's schema updater.

## Continuous integration

The [GitHub Actions workflow](.github/workflows/ci.yml) checks PHP syntax, JavaScript syntax, JSON files, and the API test script on pushes and pull requests. It installs MediaWiki 1.47 with SQLite, checks both ranking endpoints on an empty wiki, and checks the ranking again after submitting three searches for the same page. It also verifies that the Action API honors an explicit HTML format request.

To check a local test wiki with a known ranking, pass its script URL and the expected title to the same script.

```sh
bash tests/check-ranking-api.sh http://127.0.0.1:8080 'TrendingSearch smoke page'
```

Omit the title to check that both endpoints return an empty ranking. The script uses Bash, curl, and PHP.

## License

TrendingSearch is available under the [MIT License](LICENSE).
