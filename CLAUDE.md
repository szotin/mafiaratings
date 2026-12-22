# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Project Overview

**Mafia Ratings** is a web platform for managing Mafia game tournaments, leagues, events, and player ratings at https://www.mafiaratings.com.

Local development URL: `http://127.0.0.1/projects/mafiaratings`

## Development Environment

- **Server:** EasyPHP DevServer 14.1 VC11 (required for local dev)
- **Database:** MySQL — the full schema is built from scratch by running `db/create_database.sql` (the initial pre-`alter1` base) followed by `db/alter1.sql` through the latest `db/alter*.sql` in order. This chain is **verified to build cleanly and reproduce the production schema exactly** (same 82 tables and all columns; only a few auto-generated index names differ cosmetically). `db/create_sample_db.sql` embeds an equivalent schema snapshot plus sample data for quickly seeding a local database.
- **PHP 7+**, **Java 8+** (for JS compiler)

## Build Commands

### JavaScript (Main App)
```bash
js/src/compile.bat          # Production build via Google Closure Compiler
js/src/compile-debug.bat    # Debug build
```
Edit source files in `js/src/`, run compile.bat, outputs go to `js/`. Most files are compiled
(`java -jar compiler.jar --js <name>.js --js_output_file ..\<name>.js`, which roughly halves
them); only `labels_*.js`, `game_*.js` and `seating_*.js` are copied instead, because the
compiler escapes their Cyrillic to `\uXXXX` and makes them *bigger* — that is what the comment
at the top of compile.bat is about, and it does not mean the other files are copied too. To
rebuild a single file, run its one line from inside `js/src`.

## Architecture

### Backend (PHP)
- **Root-level `*.php` files** (~202 files) are the page controllers (e.g., `club_list.php`, `tournament_view.php`).
- **`include/`** contains all reusable domain modules: `game.php`, `event.php`, `tournament.php`, `scoring.php`, `user.php`, `session.php`, `security.php`, `rules.php`, `db.php`, etc.
- **`api/get/`** — read endpoints; **`api/ops/`** — write endpoints; **`api/control/`** — admin operations. Base class in `include/api.php`.
- Database access goes through `DbQuery` class (`include/db.php`) — always use parameterized queries.
- Server environment is auto-detected in `include/server.php` (localhost = testing, otherwise production).

- **Pages of a city, a region, a country** are not separate files per tab: the lists of the whole site (`ratings.php`, `clubs.php`, `tournaments.php`, `events.php`, `games.php`, the stats pages, `photo_albums.php`, `videos.php`) extend `PlacePageBase` (`include/place.php`); given `?city=<id>` or `?country=<id>` they draw the band of the place with its tabs and fix the club/city/country filter on it (`CCCFilter::$fixed`). Only `place_main.php` and `place_cities.php` are its own (`place_cities.php` without a place is the list of all the cities, as `place_countries.php` is of the countries; `cities.php` / `countries.php` are the admin's). Without a place, a city or a country chosen in the filter of such a list gets a link to the same list on the page of the place (`CCCFilter::$place_page`). A region is a city other cities point to with `cities.area_id`.

### Permissions
Bit-flag based, defined in `include/constants.php`. Eight levels from player to superadmin. Permission checks via `include/security.php`.

### Frontend (JavaScript)
- Vanilla JS + jQuery, compiled with Google Closure Compiler.
- Source files in `js/src/`, compiled outputs in `js/`.
- Multilingual: each module has per-language files (e.g., `game_en.js`, `game_ru.js`, `game_ua.js`). Supported languages: English, Russian, Ukrainian.
- The look of the pages (from the v3 design preview): `site.css` (tokens, header, the dark title band, tabs, footer, and the restyling of the old markup inside `.site-look`), `site.js` (header dropdowns, drawer) and the self-hosted fonts in `fonts/`. Like `tabs.js`, the two are plain files at the root, loaded as they are and not compiled. `PageBase` (`include/page_base.php`) builds the header, the menu of the site (`get_main_menu()`), the band (`show_title_band()` — whatever `show_title()` prints goes on it, an entity's tabs moved to its bottom edge) and the footer. A page with a look of its own overrides `content_class()` (the game does).
- The toolbar of a list follows one pattern (described at `.tb-inline` in `site.css`): the first line says what and where - the filter by name (`card_search_field()` / `card_search_condition()` in `include/cards.php`; `game_search_*` for games), the club/city/country, the switch of the list (`card_seg()`: past/future, a result), and the dates when there is no club/city/country; the second line (`.tb-line`) says which - the dates, the types, the three-state filters at its right end. A list with a filter or two keeps them on the first line (`.tb-inline`) and has one line.

### OBS Studio Overlays
- `plugins/obs/` — the pages shown as browser sources in OBS Studio. Over the picture: `overlay.php`, and `players.php` / `gamestats.php`, which are the same drawing with one half left out. All three are built by `obs.php` and refreshed by `obs.js`; `obs.css` holds the look and `fonts/` the two self-hosted fonts.
- Between games: `between.php`, a shell that `between.js` fills by fetching one screen at a time from `screen_results.php`, `screen_standings.php`, `screen_upcoming.php`, `screen_stats.php` and `screen_title.php`. Each screen is an ordinary page that prints itself, `screens.php` holds what they share, and a screen that prints nothing is skipped. `between.css` holds the look.
- `scenes.js` switches the OBS scene from inside a source, through `window.obsstudio`.
- They poll `api/get/current_game.php` and `api/get/stream.php` on their own site by a relative URL, so the same code works on production and on a testing server with no configuration.
- `obs.js`, `between.js` and `scenes.js` are plain JavaScript loaded as they are — they are not compiled by the Closure Compiler, and they do not use jQuery.
- `streams.php` is the page where a club manager sets a table's stream up and copies the URLs of these sources; `text_broadcast.php` shows the same pages to a reader instead of a camera.

### Database Migrations
Build a fresh database by running `db/create_database.sql` (the initial base schema) and then applying `db/alter1.sql` through the latest `db/alter*.sql` in order. New migrations go in the next `db/alterNNN.sql`, etc.

This full chain is **verified to build cleanly from scratch and reproduce the production schema** (82 tables, all columns matching; a few auto-generated index names differ cosmetically). It relies on `SET FOREIGN_KEY_CHECKS=0` during the run (some tables self-reference / are created before their referents). When adding a migration, keep it replayable from scratch: make FK/index-dependent `DROP`s FK-safe, drop a column's FK before the column, don't duplicate an earlier migration, and only reference columns/tables that exist at that point.

**Whenever a migration changes the database structure** (new/dropped table, new/dropped/renamed column, new index, etc.), also update in the same changeset:
- `db/drop_all.sql` — add/remove the corresponding `DROP TABLE IF EXISTS` line.
- `db/create_sample_db.sql` — this file embeds its own full copy of the schema (`CREATE TABLE`, keys/indexes, `AUTO_INCREMENT`, foreign keys) plus a small sample dataset; keep it in sync so it keeps loading cleanly and matching production shape.

## Coding Standards

- Always use curly braces after `if`, `else`, `foreach`, `while`, etc. — even when the body is a single line:
```php
if ($condition)
{
    statement;
}
```

## Working with Claude Code on this repo

- **Never commit or deploy without an explicit user request for that specific changeset.** Finishing a task or the user saying "yes"/"да" to a fix does not authorize `git commit`, `git push`, or any deploy step — stop after the code change and wait for an explicit instruction (e.g. "commit", "deploy", "коммит", "деплой"). Authorization for one task does not carry over to another task, even later in the same session.
- **Never deploy `CLAUDE.md` to production** — it contains development-only instructions for Claude Code and is not part of the application; exclude it from any deployment file list.
- **Never deploy `create_sample_db.bat`** — it's local dev tooling (builds the sample database) and is not part of the deployed application; exclude it from any deployment file list, same as `CLAUDE.md` and anything under `db/`.
- **Build `js/` before deploying it, never copy from `js/src/`.** The pages load `js/mr.js`, which is compiler output — see the JavaScript build section above. `js/*.js` is in `.gitignore`, so a changed script never shows up in `git status` and has to be built and deployed deliberately: after editing anything in `js/src/`, run the build, then include the built `js/<name>.js` in the FTP list alongside the committed source. After building, check that the names the pages call by hand still exist in the output (`mr.optimizeSeating`, `mr.seatingOptLabels`, any `onclick="mr...."`) — property names do survive the default optimization level, but verify rather than assume.
- **Do not put `use mafia;` at the top of `db/alter*.sql`.** The production database is not called `mafia`, so the statement either targets the wrong schema or aborts the script. Which database a migration is applied to belongs to the invocation, not to the migration file.

## Localization

All user-visible strings must be wrapped in the `get_label` function. The string argument must be in English. Translations for each language are stored in `labels.php` in the corresponding directory (e.g., alongside the PHP file that uses them). Never hardcode translated strings directly — always use `get_label`.

When one English word needs different translations in different places (gender, number, a menu tab against a list), add a context after a tilde: `get_label('closed~fem')` (`'закрыта'`), `'closed~plural'` (`'закрытые'`), `'Series~singular'` (`'Серия'`). The context is part of the key, so each gets its own translation; where there is no translation (English) `get_label()` cuts it off and shows just the word. Do not use a trailing space or look-alike letters for this.

When a label is put into another one, always pass the plain word: `get_label('Unknown [0]', get_label('game'))`. The case and the gender are up to the translation of the outer label, which asks for them after a tilde in the placeholder: `'Невозможно найти [0~accusative].'`, `'Неизвестн[0~ый|ая|ое|ые] [0~nominative]'` (endings for m, f, n, plural). The forms of the words are in `include/languages/<lang>/words.php`; a new word that goes into such labels - the object name given to `Db::record()` / `Db::exec()` / `Names` included - should be added there in both languages. See `get_label()` and `label_word()` in `include/localization.php`.

## Key Domain Concepts

- **Ratings:** Players start at 1000 points. Red/black rating tracks are separate. Scoring logic in `include/scoring.php` and `include/evaluator.php`.
- **Game roles:** mafia, town, don, sheriff (defined in `include/constants.php`).
- **Hierarchy:** Leagues → Tournaments → Events → Games.
- **Rules engine:** `include/rules.php` allows per-tournament customization of game rules and scoring.
- **Branding/config:** `include/branding.php` (domain, email), `include/server.php` (environment URLs).
