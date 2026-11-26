# OSTimer Developer Guide

This guide is for people who build, change or extend the OSTimer module (`mod_ostimer`). For what the module does and how to install it, see the [README](../README.md).

## Contents

- [Repository layout](#repository-layout)
- [Requirements](#requirements)
- [Building a package](#building-a-package)
- [Testing](#testing)
- [How the module works](#how-the-module-works)
- [Template overrides and styling](#template-overrides-and-styling)
- [Settings reference](#settings-reference)
- [Languages and date formats](#languages-and-date-formats)
- [Debugging](#debugging)
- [Releasing a new version](#releasing-a-new-version)
- [Coding conventions](#coding-conventions)
- [Known issues](#known-issues)

## Repository layout

| Path | Purpose |
| --- | --- |
| `src/mod_ostimer.xml` | Joomla manifest: version, settings form, file list, and the `<alledia>` block the build and installer read |
| `src/mod_ostimer.php` | Module entry point. Loads the framework and runs the module class |
| `src/include.php` | Loads the Joomlashack framework and registers the `Alledia\OSTimer` autoloader |
| `src/helper.php` | `ModOstimerHelper::getAjax()`, the `com_ajax` endpoint for the visitor's-local-time feature |
| `src/library/Alledia/OSTimer/` | Namespaced classes: `AbstractModule`, `DateTime`, `Free\Joomla\Module` |
| `src/tmpl/default.php` | The default layout |
| `src/media/css/` | `style.css` and `style.min.css`, installed to `media/mod_ostimer/css` |
| `src/language/` | Language files for en-GB, es-ES and nl-NL |
| `src/script.installer.php` | Install/update script |
| `build.xml`, `build.dist.properties` | Phing configuration for ShackBuilder |
| `composer.json` | Package metadata ShackBuilder reads, and the `test`, `lint` and `analyse` scripts |
| `codeception.yml`, `tests/` | Codeception unit tests and their fixtures |
| `phpstan.neon.dist`, `tests/phpstan/` | PHPStan configuration and stubs |
| `packages/` | Build output (ignored by git) |

## Requirements

- PHP 7.4 to 8.5 with the `intl`, `json` and `simplexml` extensions.
- Joomla 3.10 to 6.x.
- The **Joomlashack framework** library (`allediaframework`) installed on the site. The packaged module installs it automatically.
- To build packages: ShackBuilder 5, which needs [Phing](https://www.phing.info/) 3.1 and PHP 8.4, and local copies of the Joomlashack build projects listed below. Run `composer install` once in the ShackBuilder checkout.
- To run the tests: PHP 8.2 or later with the `intl` and `pdo_sqlite` extensions, Composer, and a Joomla checkout. See [Testing](#testing).

The installer enforces the minimums: `<targetplatform>` (Joomla) and `<phpminimum>` in the manifest's `<alledia>` block are "this version or later" checks. There is no maximum. Leave `target-platform` in `composer.json` at `.*`, because ShackBuilder resets it on every build.

Each Joomla version supports only part of that PHP range, so the combinations in practice are:

| Joomla | PHP |
| --- | --- |
| 3.10 | 7.4 to 8.0 |
| 4.x | 7.4 to 8.x |
| 5.x | 8.1 and later |
| 6.x | 8.3 and later |

### Writing code that works on every supported version

- Get request input with `Alledia\Framework\Factory::getInput()`. `$app->input` raises a deprecation notice on Joomla 6, and `getInput()` doesn't exist on Joomla 3.
- Use `Joomla\CMS\*` (or `Alledia\Framework\*`) classes, never the `J*` aliases such as `JFactory`. Joomla 6 only loads those aliases when the Backward Compatibility 6 plugin's class-aliases option is on, which is off by default.
- Don't pass `null` to PHP string functions; PHP 8.1 and later report it as deprecated.
- The settings form uses Joomla 4 field layouts. On Joomla 3.10, `joomla.form.field.radio.switcher` is a core transition layout that renders as a button group, and list fields ignore `layout`, so `list-fancy-select` has no effect. These layouts would break on Joomla 3.9, which is why 3.10 is the minimum. The framework's field classes (`Alledia\Framework\Joomla\Form\Field\*`) can supply Joomla 3 layouts (`<layout>_j3.php`), but only for fields that extend them; this form uses core field types.
- Still working but deprecated in Joomla 6: `Factory::getDocument()` and `Document::addScriptDeclaration()` (to be removed in Joomla 7), and `$db->getQuery(true)` (use `createQuery()` once Joomla 3 support is dropped).
- The test suite runs against Joomla 3.10, 4, 5 and 6, so run it against more than one before a release.

## Building a package

Packages are built with Phing through Joomlashack's **ShackBuilder** project. `build.xml` in this repo is only a small client that loads ShackBuilder's own build file.

1. Copy the sample properties file:

   ```sh
   cp build.dist.properties build.properties
   ```

2. Edit `build.properties` (it is ignored by git) and set the paths below. The `project.Shack*.path` properties can instead be set once for the whole machine in ShackBuilder's `global.properties`; any set in `build.properties` override the global values.

   | Property | Value |
   | --- | --- |
   | `builder.path` | Path to your ShackBuilder checkout (required) |
   | `project.ShackFramework.path` | Path to ShackFramework |
   | `project.ShackInstaller.path` | Path to ShackInstaller |
   | `project.ShackExtensionSupport.path` | Path to ShackExtensionSupport |
   | `project.ShackDefaultFiles.path` | Path to ShackDefaultFiles |

   Optional: `builder.debug=1` keeps the intermediate `packages/tmp` folder and writes the build properties to `package.properties`, and `project.movePackage=1` with `project.movePackageTo=<folder>` moves the finished package elsewhere.

3. Run the build from the repo root:

   ```sh
   phing
   ```

   The installable package is written to `packages/`.

### What the build adds

The manifest's `<alledia>` block tells the build what to bundle:

- **ShackFramework** is packaged as the `allediaframework` library.
- **ShackExtensionSupport** is packaged as the `osmylicensesmanager` system plugin.
- **ShackDefaultFiles** and **ShackInstaller** supply files that are listed in the manifest but not stored in this repo, such as the `form/` and `views/` folders, `media/images/`, and `library/Installer/` (which `script.installer.php` requires).

Because of this, `src/` can't be zipped and installed directly. Always install a built package. To try a change on a site, install the built zip through **System → Install → Extensions**.

## Testing

The test tools live in `tests/composer.json`, separate from the module's own `composer.json`. Each script below installs them into `tests/vendor` the first time it runs. They need PHP 8.2 or later with the `intl` and `pdo_sqlite` extensions.

The tests and PHPStan load real Joomla and framework classes, so they need the same checkouts as the build, plus a Joomla checkout. Each path is read from an environment variable, then from `build.properties`, then from ShackBuilder's `global.properties`:

| Environment variable | Property | Checkout |
| --- | --- | --- |
| `JOOMLA_PATH` | `project.Joomla.path` | A Joomla site or source checkout (3.10 to 6.x) |
| `SHACKFRAMEWORK_PATH` | `project.ShackFramework.path` | ShackFramework |
| `SHACKINSTALLER_PATH` | `project.ShackInstaller.path` | ShackInstaller |
| `SHACKDEFAULTFILES_PATH` | `project.ShackDefaultFiles.path` | ShackDefaultFiles |

Run these from the repository root:

| Command | What it does |
| --- | --- |
| `composer test` | Runs the Codeception unit tests |
| `composer analyse` | Runs PHPStan (level 5) on `src` against the Joomla checkout |
| `composer lint` | Checks `src` and `tests` against PSR-12 (`composer lint:fix` fixes what it can) |
| `composer lint:compat` | Checks that `src` runs on PHP 7.4 and later (PHPCompatibility) |
| `composer check` | Runs lint, lint:compat, analyse and test, stopping at the first failure |

To run one test class or one test:

```sh
php tests/vendor/bin/codecept run Unit ModuleTest
php tests/vendor/bin/codecept run Unit ModuleTest:testCountdownBeforeTheEvent
```

To test or analyse against another Joomla version, set `JOOMLA_PATH`:

```sh
JOOMLA_PATH=/path/to/joomla3 composer test
JOOMLA_PATH=/path/to/joomla3 composer analyse
```

The suite and PHPStan pass on Joomla 3.10, 4, 5 and 6, with PHP 8.2 to 8.5. Run both against Joomla 3.10 and the newest Joomla release before a release. The tests can't run on PHP 7.4 to 8.1, so `composer lint:compat` covers those versions.

Any PHP error or deprecation fails a test. The exceptions are deprecations raised inside the Joomla checkout that the module can't cause, such as implicitly nullable parameters or the PDO methods Joomla's SQLite driver calls; see `ModuleTestCase::ignoreJoomlaDeprecations()`. Deprecations about how Joomla is called, such as passing `null`, still fail, because the module can cause them.

`tests/composer.json` pins `psr/container` to 1.x. Joomla 4 and 5's dependency injection container can't load alongside 2.x.

### What the tests cover

- **`ModuleTest`** renders the module with the default layout: the day count and its singular form, the live and static countdowns, the last day with and without "0 Days", expired events (end text, default text, hidden), the date with each timezone label, saved dates with a time, the site language, the event's timezone, the title, the link, the visitor's-local-time script and its request, the stylesheet, the wrapper classes, the number color, the Pro image setting, two modules on one page, and the `mod_ostimer.php` entry point.
- **`DateTimeTest`** checks every shipped date and time format, names in the site language, the AM/PM case for `%p`, `%P` and `%r` in each language, that the time is shown in the date's own timezone, and `getJSUTCArray()`.
- **`AjaxHelperTest`** calls `ModOstimerHelper::getAjax()` with the request the module's script sends: the browser's timezone, the offset fallbacks, the timezone label, the debug log, and invalid or missing input.
- **`ManifestTest`** checks that every file and folder the manifest lists exists, in `src` or in the repos ShackBuilder pulls in. It also checks that the manifest agrees with `composer.json` and the PHPStan settings, the installer class name, every field type and `showon` condition, that every setting the code reads is in the form (or is a Pro setting), that the format options are language keys, and the update server URL.
- **`LanguageTest`** checks that the `.ini` files parse, have no duplicate keys, use the module's prefix, and have the same keys in every language. It also checks that every string the manifest and code use is defined, that the date and time formats only use tokens `DateTime` converts, and that each countdown unit has one `%s`.

### How the module tests run

Tests that need Joomla extend `Tests\Support\ModuleTestCase`. `tests/bootstrap.php` builds a site folder in `tests/_output/site` with `modules/mod_ostimer` linked to `src`, so the framework and `ModuleHelper` find the manifest and layouts where they would on a site. Each test gets:

- a `TestApplication` and `TestDocument` (in `tests/Support/Fixtures`) that record messages and scripts;
- a language that translates with the module's own `.ini` file; call `$this->setLanguage('es-ES')` to switch;
- an in-memory SQLite database with an empty `#__extensions` table, for the framework's extension lookup;
- recorded calls instead of real output for `HTMLHelper::_('jquery.framework')`, `('stylesheet')` and `('image')`, in `$this->htmlCalls`.

`$this->createModule($params)` creates the module the way `mod_ostimer.php` does, `$this->eventAt($time, $params)` builds the settings for an event at a given time, `$this->render($module)` returns its output, and `$this->getEvent($module)` returns the data the layout receives.

PHPStan analyses `src` only. `tests/phpstan/paths.php` points it at the framework, ShackInstaller and Joomla checkouts, and the `stubs*.php` files declare the legacy class names Joomla only creates at runtime. Layouts are allowed to use the module's protected members, because they run inside its `init()` method.

## How the module works

### Startup

1. Joomla runs `src/mod_ostimer.php`.
2. It includes `src/include.php`, which loads `JPATH_SITE/libraries/allediaframework/include.php` and registers the autoloader for `Alledia\OSTimer`. If the framework is missing, the module stops and shows an error in the administrator only.
3. `AbstractModule::getInstance($module)` picks the module class:
   - `Alledia\OSTimer\Pro\Joomla\Module` if that class exists (the Pro edition),
   - otherwise `Alledia\OSTimer\Free\Joomla\Module`.
4. `init()` is called on the instance.

The Free class is empty. All behavior lives in `AbstractModule`, which extends the framework's `AbstractFlexibleModule`, so the Pro edition can override any part. Put shared behavior in `AbstractModule`, not in the Free class.

### Building the event

`AbstractModule::init()`:

1. Reads the settings and builds the event time from `ev_date`, `ev_h`, `ev_min` and `timezone`.
2. Calls `checkEventDisplay()`. If the event has passed and **Show after expired** is off, the module renders nothing.
3. Fills `$this->event` (see below), formats the display date, works out the countdown text and link, and loads `style.min.css` when **Load CSS** is on.
4. Calls `parent::init()`, which renders the selected layout.

The layout gets these values from `$this->event`:

| Property | Type | Contents |
| --- | --- | --- |
| `instanceId` | int | Running count of OSTimer modules on the page. Used in element ids |
| `datetime` | `Alledia\OSTimer\DateTime` | The event time in the configured timezone |
| `date` | ?string | Formatted event date, or a "Finding your local time..." placeholder when the local-time option is on |
| `timestamp` | int | The event time as a Unix timestamp |
| `seconds` | int | Seconds from now until the event (negative after it) |
| `visitorClock` | bool | True when the output may be cached, so the live countdown uses the visitor's clock. See [Live countdown](#live-countdown) |
| `title` | ?string | Event title, or null when the title is hidden |
| `textEnd` | string | Text shown when the countdown ends |
| `days` | string | Whole days remaining, signed |
| `expired` | bool | True when the event has passed |
| `JS_enable` | bool | True when the live JavaScript countdown is used |
| `DetailCount` | ?string | HTML for the hours/minutes part: the end text, the JS placeholder span, or a static "x Hrs. y Mins." string |
| `detailLink` | ?string | HTML link to the event, if configured |
| `image` | ?string | Image path from the `ev_image` setting. The Free manifest has no field for this setting |

`$this->showDay` is true when the event hasn't passed and there is at least one day left, or zero days left with **Show zero day** on.

### Live countdown

When **Show hours and minutes** and **JavaScript effect** are both on and the event hasn't passed, the layout calls `$this->printCountDownJS()`. That prints an inline script (plain JavaScript, no jQuery) that counts down to a fixed end time, `endTime`, and updates each time the displayed second changes. It writes into:

- `#clockJS{instanceId}`: hours, minutes and seconds (inside `DetailCount`), then the end text
- `#clockDayJS{instanceId}`: the day count, cleared when the countdown ends

Which clock the countdown follows is decided by `AbstractModule::useVisitorClock()`. In the free edition it depends on whether the output can be cached, as worked out by `AbstractModule::isOutputCached()`:

- **Not cached: server time.** `endTime` is the page-load time plus `event->seconds`, the seconds left by the server's clock when the page was built. A visitor whose computer clock is wrong still sees the right countdown.
- **Cached: visitor's clock.** A cached copy can be shown long after it was built, so the seconds left when it was built would be wrong. `endTime` is the event's own time (`event->timestamp`), measured against the visitor's clock. The day count in the HTML is corrected on the first tick.

The output counts as cached when either of these is on:

- **Joomla's module cache:** the module's **Caching** option is "Use global" and global caching is on in the Global Configuration. This is the same test Joomla's module renderer uses; with a `cachemode` of `id` or `safeuri` Joomla leaves caching to the module, which OSTimer doesn't do.
- **The System - Page Cache plugin** is enabled.

The Pro edition overrides `useVisitorClock()` with a **Countdown Clock** setting (`ev_clock`): Server, Visitor, or Automatic, which is the behavior described above.

Unit labels come from the `MOD_OSTIMER_TRANSLATE_*` language strings.

### Visitor's local time (AJAX)

When **Show in user's local time** (`ev_user`) is on, the date isn't formatted on the server. Instead, `init()` adds a jQuery script that loads it after the page loads:

```
index.php?option=com_ajax&module=ostimer&format=raw
```

Request parameters:

| Parameter | Value |
| --- | --- |
| `time` | Event time, as `Y-m-d H:i e` |
| `display` | Date and time format (strftime-style) |
| `tz` | PHP format character for the timezone label (`e`, `P` or `T`), or empty |
| `date` | The browser's `Date().toString()` |
| `offset` | The browser's `getTimezoneOffset()` in minutes |
| `tzid` | The browser's IANA timezone from `Intl`, if available |
| `debug` | The module's debug setting |

`com_ajax` calls `ModOstimerHelper::getAjax()` in `src/helper.php`. It finds the visitor's timezone in this order:

1. The `tzid` value, if PHP knows it and its current offset matches `offset`.
2. The first zone in PHP's timezone abbreviation list with the same offset.
3. A fixed `GMT±hh:mm` zone.

The response replaces the contents of `.ostimer-mod-{moduleId} .countdown_displaydate`.

### Date formatting

Date and time formats are stored as strftime-style strings (for example `%B %d, %Y`). `Alledia\OSTimer\DateTime::localeFormat()` converts them to ICU patterns and formats them with `IntlDateFormatter` in the current site language. Some tokens have no exact ICU equivalent; they are marked in the `$icuFormat` map in `DateTime.php`. ICU has no AM/PM token with a fixed case, so `replaceMeridiem()` replaces `%p` with the language's marker in upper case and `%P` with it in lower case (`%r` is expanded to `%I:%M:%S %p` first). If `intl` is missing, it falls back to `strftime()`, which is deprecated as of PHP 8.1.

### Installer

`src/script.installer.php` extends ShackInstaller's `AbstractScript`. On update, it converts the old separate `ev_d`, `ev_m` and `ev_y` settings into the single `ev_date` setting for every OSTimer module.

Files and folders removed in a release go in the `<obsolete>` section of the manifest so the installer deletes them on update.

## Template overrides and styling

Site templates can override the layout by copying `src/tmpl/default.php` to:

```
templates/<your-template>/html/mod_ostimer/<layout>.php
```

Override layouts appear in the module's **Layout** setting. Inside a layout, `$this` is the module object, so you can use `$this->event`, `$this->params`, `$this->showDay` and the helper methods.

Keep these in an override, or features stop working:

- `<?php echo $this->getModuleClasses(); ?>` on the outer element. It outputs `countdown{suffix} ostimer-wrapper ostimer-{layout} ostimer-mod-{moduleId}`, and the AJAX script finds the module by `ostimer-mod-{moduleId}`.
- An element with class `countdown_displaydate` if the local-time option is used.
- The `clockDayJS{instance}` element and `echo $event->DetailCount`, plus the call to `$this->printCountDownJS()`, if the live countdown is used.

`printCountDounJS()` (misspelled) still works in old overrides but shows a deprecation warning. Use `printCountDownJS()`.

### CSS classes

| Class | Element |
| --- | --- |
| `.countdown` | Outer wrapper (plus the module class suffix) |
| `.countdown_image` | Event image |
| `.countdown_title` | Event title |
| `.countdown_displaydate` | Event date |
| `.countdown_daycount` | Day count |
| `.countdown_hourcount` | Hours/minutes, or the end text, when the day count isn't shown |
| `.countdown_link` | Event link |

The number color setting is written as an inline `color` style on `.countdown_daycount` and `.countdown_hourcount`.

The module loads only `media/css/style.min.css`. If you edit `style.css`, update `style.min.css` to match.

## Settings reference

All settings are in `src/mod_ostimer.xml`.

| Setting | Tab | Default | Effect |
| --- | --- | --- | --- |
| `ev_dtitle` | Module | Yes | Show the event title |
| `ev_tit` | Module | | Event title |
| `ev_ddate` | Module | Yes | Show the event date |
| `ev_user` | Module | No | Show the date in the visitor's timezone (AJAX) |
| `ev_ddate_format` | Module | US | Date format; the value is a language key such as `MOD_OSTIMER_DATE_FORMAT_US` |
| `ev_date` | Module | | Event date |
| `ev_h`, `ev_min` | Module | 12, 00 | Event hour and minute |
| `timezone` | Module | UTC | Timezone the event date and time are in |
| `ev_dtime_format` | Module | No time | Time format; the value is a language key |
| `layout` | Layout | default | Layout file |
| `ev_dhour` | Layout | Yes | Show hours and minutes |
| `ev_js` | Layout | Yes | Live JavaScript countdown (only when `ev_dhour` is on) |
| `loadcss` | Layout | Yes | Load the module stylesheet |
| `show_zero_day` | Layout | Yes | Show "0 Days" on the last day |
| `show_timezone` | Layout | None | Add a timezone label: identifier (`e`), GMT offset (`P`) or abbreviation (`T`) |
| `show_after_expired` | Layout | Show | Keep showing the module after the event |
| `ev_color` | Layout | `#2B7CBE` | Color of the numbers |
| `ev_dlink`, `ev_tlink`, `ev_l`, `ev_ltitle` | Layout | Yes, `_self` | Event link: show it, target window, URL, link text |
| `ev_endtime` | Custom Text | Time's Up | Text shown when the countdown ends |
| `debug` | Advanced | Disabled | Add diagnostic output to the AJAX response |
| `moduleclass_sfx`, `cache` | Advanced | | Standard Joomla module settings |

## Languages and date formats

Language files are in `src/language/<tag>/`:

- `en-GB.mod_ostimer.ini`: front-end and settings strings
- `en-GB.mod_ostimer.sys.ini`: strings for the extension manager and menus

Spanish (`es-ES`) and Dutch (`nl-NL`) are also included. Add new strings to every language file.

Notes for translators:

- The date and time formats (`MOD_OSTIMER_DATE_FORMAT_*`, `MOD_OSTIMER_TIME_FORMAT_*`) are strftime-style strings, so each language can set its own order. The matching `*_LABEL` strings are example dates shown in the settings list.
- The unit labels `MOD_OSTIMER_TRANSLATE_DAY`, `_HOUR`, `_MINUTE` and `_SECOND` each have a `_1` form for exactly one, and `%s` marks where the number goes. On the server they go through Joomla's `Text::plural()`, so a language's own plural rules apply. The live JavaScript countdown only knows "1" versus "anything else".

## Debugging

Set **Debug** to Enabled on the module's Advanced tab. When the local-time option is on, the AJAX response then starts with a red box listing the values used to pick the visitor's timezone: the event time, the browser's date, offset and timezone id, which timezone method succeeded (`TZOK`, `TZFOUND`, `GMTOK`) or failed, and the server's local and UTC times.

To see this, check the network request to `index.php?option=com_ajax&module=ostimer` in the browser's developer tools, or look at the date area of the module.

## Releasing a new version

1. Run `composer check`, and `composer test` and `composer analyse` against Joomla 3.10 as well.
2. Update `<version>` and `<creationDate>` in `src/mod_ostimer.xml`.
3. Add any removed files or folders to `<obsolete>` in the manifest.
4. Commit with the message `Release vX.Y.Z`.
5. Build the package with `phing`.

## Coding conventions

- Every PHP file starts with the Joomlashack GPL header block and `defined('_JEXEC') or die();`.
- Code follows PSR-12; check it with `composer lint`. Keep the `phpcs:disable`/`enable` comments around `defined('_JEXEC')` in files that declare classes. Classes that Joomla requires to be global (`ModOstimerHelper`, `mod_ostimerInstallerScript`) turn off the relevant checks the same way.
- Put new classes under `src/library/Alledia/OSTimer/` in the `Alledia\OSTimer` namespace so the autoloader finds them.
- Code must run on every PHP version from 7.4 to 8.5. `composer lint:compat` checks this.

## Known issues

- **Caching the module can't detect.** The live countdown switches to the visitor's clock when Joomla's module cache or the System - Page Cache plugin is on (see [Live countdown](#live-countdown)). Other caches, such as a CDN, a reverse proxy or a third-party page cache extension, can't be detected, so a countdown served from them starts from the seconds left when the page was built. The Pro edition's **Countdown Clock** setting can force the visitor's clock for sites behind one. Without the live countdown (**JavaScript effect** off), any cached copy shows the hours and minutes, and the day count, from when it was built.
- **Translators: use `%Y` for the year.** `%G` is the ISO week-numbering year, which differs from the calendar year for a few days around 1 January (31 December 2029 is in week 1 of 2030). `DateTimeTest::testYearAroundNewYear` checks the shipped formats.
- **`ev_image`.** The code reads an `ev_image` setting, but only the Pro edition's manifest has a field for it.
- **Without `intl`.** The `strftime()` fallback is deprecated from PHP 8.1, so sites without `intl` get deprecation notices on PHP 8.1 and later. PHP 9 is expected to remove `strftime()`.
