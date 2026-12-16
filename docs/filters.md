# Filters

Every filter is optional. The library works without WordPress loaded (unit
tests do) and uses `Filters::value()` to guard each call.

## Limits

| Filter | Default | Purpose |
|---|---|---|
| `cokama_import_max_cells` | 50000 | Most cells a table may hold. |
| `cokama_import_max_columns` | 200 | Most columns a table may hold. |
| `cokama_import_max_styles` | 255 | Most de-duplicated styles before the read fails. |
| `cokama_import_max_source_bytes` | 10485760 | Largest upload or download, in bytes. |
| `cokama_import_cache_threshold` | 524288 | Payload size at which the cache moves from an option to the custom table. |

## Fetching

| Filter | Default | Purpose |
|---|---|---|
| `cokama_import_fetch_timeout` | 15 | Seconds before a URL fetch gives up. |
| `cokama_import_fetch_redirects` | 3 | Redirects followed. |
| `cokama_import_allow_http` | `false` | Allows plain `http` URLs. Off by default. |
| `cokama_import_allow_private_hosts` | `false` | Allows loopback and private addresses. Tests use this; production should not. |
| `cokama_import_date_order` | `dmy` | `dmy` or `mdy` for ambiguous dates. |
| `cokama_import_alert_recipient` | admin email | Who receives a source failure email. |
| `cokama_import_alert_subject` | plugin default | Email subject. |

## Examples

```php
add_filter(
	'cokama_import_max_source_bytes',
	static function () {
		return 25 * 1024 * 1024;
	}
);

add_filter(
	'cokama_import_alert_recipient',
	static function () {
		return 'editor@example.com';
	}
);
```

Filters change behaviour for every Cokama Import plugin on the site. A plugin
that needs its own limits should pass `ReadOptions` values or `TableData`
limit overrides instead.
