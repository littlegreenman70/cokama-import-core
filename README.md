# Cokama Import core

The shared import engine for the Cokama Import family: Spreadsheet Tables,
Timetables, Price Lists and Stock Ticker, plus their Pro add-ons.

It is a PHP library, not a plugin. There is nothing to activate. Each plugin
requires it with Composer and bundles a prefixed copy with Strauss, the same
way as `cokama-tools-core`.

Version: 1.2.22. Licence: GPL-2.0-or-later. PHP 7.4 or newer.

## What it does

- Reads XLSX, XLS, ODS and CSV files with their look: fonts, colours, fills,
  borders, alignment, merges, column widths, row heights and links.
- Fetches a CSV, XLSX or JSON feed from a URL, safely.
- Reads JSON arrays, including nested lists and one level of dotted keys.
- Cleans messy values: money in euros and pounds, European decimals, dates in
  Irish order, times and ranges, day names, phone numbers and email addresses.
- Maps, renames, reorders and hides columns, and filters rows.
- Keeps the last good data when a feed breaks, and alerts once.
- Schedules fetches, keeps a fetch log and reports WP-Cron health.
- Serves a cached table over REST and refreshes it in the browser.

Google Sheets sync, OneDrive, MySQL and authenticated REST sources have their
reader classes and throw `NotImplementedException`. A Google Sheet published
as CSV already works through the URL reader.

## Add it to a plugin

In the plugin's `composer.json`:

```json
{
	"repositories": [
		{
			"type": "vcs",
			"url": "https://github.com/littlegreenman70/cokama-import-core"
		}
	],
	"require": {
		"cokama/import-core": "^1.2"
	},
	"extra": {
		"strauss": {
			"target_directory": "vendor-prefixed",
			"namespace_prefix": "Cokama\\SpreadsheetTables\\Vendor\\",
			"classmap_prefix": "Cokama_SpreadsheetTables_",
			"constant_prefix": "COKAMA_SPREADSHEET_TABLES_",
			"packages": [
				"cokama/import-core"
			]
		}
	}
}
```

Then:

```bash
composer update cokama/import-core
vendor/bin/strauss
```

Require `vendor-prefixed/autoload.php` from the plugin, not the unprefixed
autoloader. Use the prefixed namespace everywhere, for example
`Cokama\SpreadsheetTables\Vendor\Cokama\Import\Reader\SpreadsheetReader`.

## Quick examples

Read a local file:

```php
use Cokama\Import\Model\ReadOptions;
use Cokama\Import\Model\Source;
use Cokama\Import\Reader\ReaderFactory;

$source = new Source(
	array(
		'id'   => 'autumn-classes',
		'type' => Source::TYPE_XLSX,
		'name' => 'Autumn classes.xlsx',
		'path' => '/path/to/Autumn classes.xlsx',
	)
);

$table = ( new ReaderFactory() )->read( $source, new ReadOptions( array( 'keep_styles' => true ) ) );

echo $table->row_count();
```

Read a CSV from a URL:

```php
$source = new Source(
	array(
		'id'   => 'prices',
		'type' => Source::TYPE_URL,
		'name' => 'prices.csv',
		'url'  => 'https://example.com/prices.csv',
	)
);

$table = ( new ReaderFactory() )->read( $source, new ReadOptions() );
```

Map columns and filter rows:

```php
use Cokama\Import\Mapping\FieldMap;
use Cokama\Import\Mapping\RowFilter;
use Cokama\Import\Mapping\TableMapper;

$map = FieldMap::from_array(
	array(
		array( 'key' => 'symbol', 'label' => 'Symbol', 'type' => 'text' ),
		array( 'key' => 'price', 'label' => 'Price', 'type' => 'money' ),
	)
);

$filter = RowFilter::from_array(
	array(
		'match'    => 'and',
		'rules'    => array(
			array( 'column' => 'symbol', 'operator' => 'one_of', 'value' => array( 'AAPL', 'TSLA', 'CRH' ) ),
		),
	)
);

$table = ( new TableMapper( $map, $filter ) )->apply( $table );
```

Fetch, cache and alert:

```php
use Cokama\Import\Storage\Alert;
use Cokama\Import\Storage\Cache;
use Cokama\Import\Storage\FetchLog;
use Cokama\Import\Storage\Store;
use Cokama\Import\Sync\Importer;

$store    = new Store( 'cokama_st_' );
$importer = new Importer(
	new ReaderFactory(),
	new Cache( $store ),
	new FetchLog( $store ),
	new Alert( $store )
);

$result = $importer->fetch( $source, new ReadOptions() );
$result->is_ok();
$result->table();
```

The cache keeps the previous table when a fetch fails, returns no rows or
changes its columns without permission, and marks it stale. `Alert` sends one
email and one admin notice when a source starts failing, and one recovered
message when it comes back.

Schedule a source:

```php
use Cokama\Import\Schedule\Scheduler;

$scheduler = new Scheduler( $store );
add_filter( 'cron_schedules', array( $scheduler, 'add_intervals' ) );
add_action( $scheduler->hook(), $callback );
$scheduler->schedule( 'prices', '5' );
```

Intervals are 1, 2, 5, 15 and 30 minutes, hourly and daily. Plugins choose
which ones they offer. Call `Scheduler::unschedule_all( 'cokama_st_' )` on
deactivation.

Serve and refresh a published table:

```php
use Cokama\Import\Rest\Routes;

$routes = new Routes( new Cache( $store ) );
add_action( 'rest_api_init', function () use ( $routes ) {
	$routes->register( 'cokama_st', function ( $source_id ) {
		return is_table_published( $source_id );
	} );
} );

Cokama\Import\Frontend\Assets::enqueue( __FILE__, 'cokama_st' );
```

The route is `/{prefix}/v1/source/{id}`, returns the cached table only when
the callback says it is published, and supports ETag and Last-Modified so a
browser poll is cheap.

Clean and export values:

```php
use Cokama\Import\Mapping\CsvSafe;
use Cokama\Import\Mapping\Sanitiser;
use Cokama\Import\Mapping\ValueCleaner;

$cleaner = new ValueCleaner();
$price   = $cleaner->clean( '€1.200,50', 'money' );
$price->value();    // 1200.5
$price->text();     // original text
$price->currency(); // EUR

$plain = Sanitiser::text( '<b>Hello</b>' );
$row   = CsvSafe::row( array( '=cmd|calc', $plain ) );
```

## Documentation

- [Table data format](docs/table-data-format.md)
- [Filters](docs/filters.md)

## Development

```bash
composer install
composer lint
composer compat
composer stan
composer test
```

Integration tests need the WordPress test library:

```bash
bin/install-wp-tests.sh
KIC_TESTSUITE=integration vendor/bin/phpunit --testsuite integration
```

Docker smoke test on real WordPress:

```bash
bin/smoke-test.sh 7.4
bin/smoke-test.sh 8.4
```

## Not in this release

Google Sheets API sync, OneDrive, MySQL and authenticated REST sources. They
will arrive in a later engine version. The published CSV route for Google
Sheets works today.
