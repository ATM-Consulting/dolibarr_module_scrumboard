# Compatibility report — scrumboard — Dolibarr 25

- **Version:** 2.8.5 → 2.8.6
- **Branch:** `FIX/COMPATV25`, based on `2.8`
- **Date:** 2026-12-22

## Checklist

Numbers are the ids of the Doliboard compliance checklist.

| # | Breaking change | Status | Evidence / fix |
|---|---|---|---|
| 145 | Webportal hooks renamed | N/A | No webportal hook |
| 147 | TakePOS hook renamed | N/A | `completeAjaxReturnArray` not used |
| 148 | Trigger `BILL_SUPPLIER_CANCELED` renamed | N/A | Not used |
| 149 | `getRights()` / `hasUserWritePermissionOnField()` renamed | N/A | Not used on business objects |
| 150 | `img_object()` no longer adds `object_` | **Fixed** | Dolibarr 25 `img_object()` no longer adds the `object_` prefix: `img/module.svg` added for the module list. The board only calls `img_picto('object_…')`, unchanged |
| 151 | `^` picto prefix removed | N/A | Not used |
| 152 | MathPHP removed | N/A | Not used |
| 153 | Smartphone menu manager removed | N/A | Not used |
| 154 | Creation date columns renamed | N/A | `date_c` in `scrum.php` is a property of the core `Task`, no SQL |
| 157 | Lists: draggable columns | N/A | No list with a column selector |
| 158 | MCP tools (AI assistant) | N/A | No REST API. `doActions` only handles the time spent on a draft project, it blocks nothing |
| 159 | Core `note.php` pages removed | N/A | No link to a core note page |
| 160 | Core `*_extrafields.php` pages unified | N/A | No link to a core extrafields page |
| 161 | `savekanbanfield.php` removed | N/A | Not used |
| 162 | Contracts API `subprice_excl_tax` | N/A | Not used |
| 164 | `#id-right` is the scroll area | N/A | No sticky element, no scroll listener |
| 165 | MCP: no data about natural persons | N/A | No MCP tool declared |
| 166 | PHP 8.5 | **Fixed** | `class/techatm.class.php` regenerated from the team skeleton, `(double)` casts replaced by `(float)`, trigger class based on `DolibarrTriggers`, properties of `ScrumboardColumn` and `TStory` declared, `dictionnaries` of the descriptor renamed `dictionaries` (the core reads both) |
| Extra | `$dolibarr_allow_download_external_modules` renamed | N/A | Not used |
| Extra | CSRF token | N/A | Every form and every action link carries a token |
| Extra | `Societe::$code_compta` | N/A | Not used |

## Checks

| Check | Result |
|---|---|
| `php -l` with PHP 8.5 | 0 error, 0 deprecation |
| PHPCompatibility 7.1-8.5 | 0 finding on the changed code |
| Classes loaded on Dolibarr 25.0.0-beta with PHP 8.5 | 0 alert |

## Notes

- `phpmin` raised from 7.0 to 7.1: the regenerated `TechATM` class uses nullable types.
- No test suite. Pages were not opened in a browser on Dolibarr 25.
