# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Project

OSTimer (`mod_ostimer`) is a Joomla **site module** by Joomlashack that displays a countdown to a configured event. This repo is the **Free** variant (`<variant>FREE</variant>` in the manifest). PHP >= 7.4 with the `intl`, `json` and `simplexml` extensions (see `composer.json`); Supported: Joomla 3.10–6.x and PHP 7.4–8.5 (manifest `<targetplatform>3.10` / `<phpminimum>7.4` are minimum-only checks in ShackInstaller). Code must stay version-agnostic: use `Alledia\Framework\Factory::getInput()` rather than `$app->input`/`getInput()`, never `J*` class aliases, and avoid passing null to PHP string functions. See "Writing code that works on every supported version" in `docs/DEVELOPER.md`.

External code (framework, installer, Joomla 3–6 core) is not in this repo; PhpStorm's include paths in `.idea/php.xml` point to it, e.g. `../../Builders/AllediaFramework`, `../../Builders/ShackInstaller`, `../../Builders/ShackDefaultFiles` and `~/Documents/Common/joomla.{3,4,5}` / `Joomla.6`.

Full developer documentation (settings reference, template override requirements, AJAX parameters, known issues) is in `docs/DEVELOPER.md`. Keep it in sync when changing behavior, settings or the build.

## Build

Packages are built with Phing via Joomlashack's external **ShackBuilder** project:

```sh
cp build.dist.properties build.properties   # then set builder.path and project.*.path
phing                                       # default target "build"; output goes to packages/
```

`build.xml` is only a thin client that imports `${builder.path}/src/build.xml`. The build pulls in related extensions from sibling repos configured in `build.properties` (ShackInstaller, ShackDefaultFiles, ShackFramework, ShackExtensionSupport) according to the `<alledia>` block in `src/mod_ostimer.xml`. Some folders listed in the manifest's `<files>`/`<media>` (e.g. `form`, `views`, `media/images`, `library/Installer`) are not in this repo; they are supplied by those included projects at build time.

Releases are a commit that bumps `<version>` and `<creationDate>` in `src/mod_ostimer.xml`.

## Testing

The test tools are in `tests/composer.json`, installed into `tests/vendor` by the root `composer.json` scripts. They need PHP 8.2+ with `intl` and `pdo_sqlite`, plus checkouts found through env vars or `build.properties`/ShackBuilder's `global.properties`: `JOOMLA_PATH` (`project.Joomla.path`), `SHACKFRAMEWORK_PATH`, `SHACKINSTALLER_PATH`, `SHACKDEFAULTFILES_PATH` (`project.Shack*.path`).

```sh
composer check         # lint, lint:compat, analyse, test; stops at the first failure
composer test          # Codeception unit suite
composer analyse       # PHPStan level 5 on src
composer lint          # PSR-12 on src and tests (lint:fix to repair)
composer lint:compat   # PHPCompatibility, PHP 7.4+, on src
php tests/vendor/bin/codecept run Unit ModuleTest:testCountdownBeforeTheEvent   # one test
JOOMLA_PATH=~/Documents/Common/joomla.3 composer test                          # another Joomla version
```

- The suite and PHPStan pass on Joomla 3.10, 4, 5 and 6 with PHP 8.2–8.5. Check Joomla 3.10 and the newest version after changing `src`.
- Codeception turns every PHP deprecation into a failure. `ModuleTestCase::ignoreJoomlaDeprecations()` only lets through specific deprecations raised inside the Joomla checkout. Never widen it to anything the module's own code could cause.
- `tests/bootstrap.php` links `tests/_output/site/modules/mod_ostimer` to `src` and stubs the framework's `include.php`; Joomla 3 gets its legacy loader, Joomla 4 its class aliases, and Joomla 3–5 joomla/string's `utf8_*` files. `ModuleTestCase` supplies the application, document, language, SQLite `#__extensions` and recorded `HTMLHelper` calls; see "How the module tests run" in `docs/DEVELOPER.md`.
- `tests/composer.json` pins `psr/container` ^1.1. With 2.x, Joomla 4 and 5's DI container fatals on load.
- Countdown tests use events relative to now; drop seconds-sensitive assumptions (an event at exactly "+3 days" shows 2 days once seconds are truncated).

## Architecture

- **Dependency on the Joomlashack framework**: `src/include.php` loads `JPATH_SITE/libraries/allediaframework/include.php` (ShackFramework, installed as a related library) and registers the `Alledia\OSTimer` autoloader for `src/library/Alledia/OSTimer`. Every entry point (`mod_ostimer.php`, `helper.php` ajax) bails out if this include fails.
- **Free/Pro class resolution**: `AbstractModule::getInstance()` instantiates `Alledia\OSTimer\Pro\Joomla\Module` if it exists, otherwise `Alledia\OSTimer\Free\Joomla\Module`. The Free class is empty; all logic lives in `AbstractModule` (extends the framework's `AbstractFlexibleModule`) so a Pro build can override it. Keep shared behavior in `AbstractModule`.
- **Rendering**: `AbstractModule::init()` reads module params, builds `$this->event` (an stdClass consumed by `src/tmpl/default.php`), then `parent::init()` renders the layout. The template calls `$this->printCountDownJS()`, which emits inline vanilla JS that counts down to a fixed `endTime`: server time (page load + seconds left) normally, the event's timestamp by the visitor's clock when `isOutputCached()` detects Joomla's module cache or the System - Page Cache plugin. `useVisitorClock()` makes that choice; OSTimer-Pro overrides it with its `ev_clock` setting (Server/Visitor/Automatic), so keep the hook. Multiple instances on a page are distinguished by a static `$instance` counter (`clockJS{n}` / `clockDayJS{n}` element ids) and the `ostimer-mod-{moduleId}` CSS class.
- **User-timezone display (AJAX)**: when the `ev_user` param is on, the date is loaded client-side via `com_ajax` (`module=ostimer`, `format=raw`), hitting `ModOstimerHelper::getAjax()` in `src/helper.php`. It converts the event time to the browser's timezone, resolved from the JS `Intl` tz id, falling back to matching the GMT offset, then to a `GMT±hh:mm` zone. With the module's `debug` param on, a diagnostic log is prepended to the response.
- **Date formatting**: `Alledia\OSTimer\DateTime::localeFormat()` accepts legacy `strftime`-style formats (as stored in params/language strings such as `MOD_OSTIMER_DATE_FORMAT_US`) and translates them to ICU patterns for `IntlDateFormatter`, falling back to `strftime` only when `intl` is missing.
- **Installer**: `src/script.installer.php` extends ShackInstaller's `AbstractScript`; on update it migrates legacy `ev_d`/`ev_m`/`ev_y` params into `ev_date`. Files/folders removed between versions go in the manifest's `<obsolete>` section.
- **Params** are defined in `src/mod_ostimer.xml` (`ev_*` naming); language strings in `src/language/{en-GB,es-ES,nl-NL}/`. CSS ships as both `media/css/style.css` and `style.min.css` (only the `.min` file is loaded), so update both.

## Conventions

- Every PHP file starts with the standard Joomlashack GPL docblock header and `defined('_JEXEC') or die();`.
- `src` and `tests` must pass `composer lint` (PSR-12) and `src` must pass `composer lint:compat`. Keep the `phpcs:disable`/`enable` comments around `defined('_JEXEC')` in class files and around the non-namespaced classes (`ModOstimerHelper`, `mod_ostimerInstallerScript`). Put `use` statements before `defined('_JEXEC')`, or PHPStan won't resolve docblock types.
- Layouts run inside the module's `init()`; use `$event->instanceId`, not `static::$instance`, in layouts.
