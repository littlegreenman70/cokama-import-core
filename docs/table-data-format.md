# Table data format

`Cokama\Import\Model\TableData` is the one structure every Cokama Import
plugin stores, serves and renders. It is versioned, JSON safe and free of
executable content. This document is the contract.

## Version

`schema` starts at `1`. A payload with any other schema is rejected with
`InvalidTableDataException`, so a future format can never be read as the
current one by mistake.

## Shape

```json
{
  "schema": 1,
  "source": {
    "type": "xlsx",
    "name": "Autumn classes.xlsx",
    "sheet": "Timetable",
    "range": "A1:F40",
    "imported_at": "2026-12-13T15:00:00Z"
  },
  "columns": [
    { "key": "activity", "label": "Activity", "type": "text", "width": 180, "hidden": false },
    { "key": "price", "label": "Price", "type": "money", "width": null, "hidden": false }
  ],
  "rows": [
    [
      { "v": "Yoga", "f": "Yoga", "s": "s1" },
      { "v": 12.5, "f": "€12.50", "s": null, "c": "EUR" }
    ]
  ],
  "header_rows": 1,
  "merges": ["A1:F1"],
  "row_heights": { "1": 32 },
  "styles": {
    "s1": {
      "font": { "family": "Georgia", "size": 12, "bold": true, "italic": false, "underline": "single", "strike": false, "colour": "#1F2933" },
      "background": "#FFF4D6",
      "align": { "horizontal": "center", "vertical": "middle", "wrap": true, "indent": 0 },
      "borders": {
        "bottom": { "style": "thin", "width": 1, "colour": "#999999" }
      }
    }
  }
}
```

## Top level

| Key | Type | Notes |
|---|---|---|
| `schema` | int | Always `1` for this release. |
| `source` | object | `type`, `name`, `sheet`, `range`, `imported_at`. `imported_at` is UTC in `Ymd\THis\Z` form or an empty string. |
| `columns` | array | Ordered left to right. At least one key per column, no duplicates. |
| `rows` | array | One array of cells per row, no more cells than columns. |
| `header_rows` | int | Number of leading rows that are headers. Default `0`. |
| `merges` | array | A1 range strings, for example `A1:F1`. |
| `row_heights` | object | Row number (1 based) to pixel height. |
| `styles` | object | Style id to style definition. Ids look like `s1`, `s2`. |

## Columns

| Key | Type | Notes |
|---|---|---|
| `key` | string | Stable machine name used by mappings and the REST output. |
| `label` | string | What the screen shows. Defaults to the key. |
| `type` | string | One of the `ColumnTypes` values. Defaults to `text`. |
| `width` | int or null | Pixel width from the sheet, when known. |
| `hidden` | bool | Whether the mapping hides the column. |

## Cells

A cell is always an object with these keys:

| Key | Type | Notes |
|---|---|---|
| `v` | string, number, bool or null | Raw cached value. Never a formula. Floats must be finite. |
| `f` | string | Text exactly as the sheet shows it, for example `€1,200.00` or `Mon 09:30`. |
| `s` | string or null | Style id such as `s1`, or null for no style. |
| `link` | string | Optional. Only `http`, `https`, `mailto` and `tel` survive. |
| `c` | string | Optional ISO currency code, for example `EUR`. Used when the cell also has a number. |

Rules:

- Formulas are never stored. PhpSpreadsheet's cached result is the value, and
  the formatted text is what the sheet would print.
- No objects, arrays, `NAN` or `INF` inside `v`.
- A missing `f` is filled from `v` so renderers always have text.
- Strings go through `Sanitiser` before storage where the reader creates them.

## Styles

Only differences from a spreadsheet default are stored, so a plain table has
an empty `styles` map and every cell has `"s": null`.

```text
font.family      string, omitted for Calibri
font.size        number, omitted for 11
font.bold        bool
font.italic      bool
font.underline   "single" or "double"
font.strike      bool
font.colour      #RRGGBB
background       #RRGGBB
align.horizontal left, right, center, justify
align.vertical   top, middle, bottom
align.wrap       bool
align.indent     int
borders.<side>   style, width (px), colour, side is top/right/bottom/left
```

Colours are normalised from ARGB to `#RRGGBB`. PhpSpreadsheet resolves theme
colours and tints before the registry sees them. `StyleRegistry` de-duplicates
identical styles and fails with `ImportException` once the style cap is hit.

## Limits

| Limit | Default | Filter | Override |
|---|---|---|---|
| Cells | 50,000 | `cokama_import_max_cells` | `new TableData( $data, array( 'max_cells' => 100000 ) )` |
| Columns | 200 | `cokama_import_max_columns` | `max_columns` |
| Styles | 255 | `cokama_import_max_styles` | `max_styles` |

A cell counts as one grid position, so a 100 by 500 sheet is 50,000 cells.
Readers prune trailing empty rows and columns before the check, and stop
early with a friendly `ImportException` when the file cannot fit.

## Reading and writing

```php
use Cokama\Import\Model\TableData;

$table = TableData::from_array( $cached );  // validates and normalises
$row_count = $table->row_count();
$cell = $table->get_cell( 0, 1 );           // zero based row and column
$all = $table->to_array();                  // JSON safe again
```

`get_cell()` returns null when the position is outside the table. `data_rows()`
skips `header_rows` by default. `signature()` returns a stable hash of the
column keys and labels, which drives the last good data check when a feed
changes shape.

## Compatibility promises

- Existing keys keep their meaning within schema 1.
- New optional keys may be added inside schema 1. Consumers must ignore keys
  they do not know.
- Any breaking change increments `schema`, and old cache entries are rejected
  rather than misread.
