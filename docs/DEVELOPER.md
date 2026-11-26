# OSTimer Developer Guide

This guide is for people who build, change or extend the OSTimer module (`mod_ostimer`). For what the module does and how to install it, see the [README](../README.md).

## Contents

- [Repository layout](#repository-layout)
- [Requirements](#requirements)
- [Building a package](#building-a-package)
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
| `packages/` | Build output (ignored by git) |

## Requirements

- PHP 7.4 to 8.5 with the `intl`, `json` and `simplexml` extensions.
- Joomla 3.10 to 6.x.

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
- Still working but deprecated in Joomla 6: `Document::addScriptDeclaration()` (to be removed in Joomla 7) and `$db->getQuery(true)` (use `createQuery()` once Joomla 3 support is dropped).
- The **Joomlashack framework** library (`allediaframework`) installed on the site. The packaged module installs it automatically.
- To build packages: [Phing](https://www.phing.info/) and local copies of the Joomlashack build projects listed below.

## Building a package

Packages are built with Phing through Joomlashack's **ShackBuilder** project. `build.xml` in this repo is only a small client that loads ShackBuilder's own build file.

1. Copy the sample properties file:

   ```sh
   cp build.dist.properties build.properties
   ```

2. Edit `build.properties` (it is ignored by git) and set:

   | Property | Value |
   | --- | --- |
   | `builder.path` | Path to your ShackBuilder checkout (required) |
   | `project.ShackFramework.path` | Path to ShackFramework |
   | `project.ShackInstaller.path` | Path to ShackInstaller |
   | `project.ShackExtensionSupport.path` | Path to ShackExtensionSupport |
   | `project.ShackDefaultFiles.path` | Path to ShackDefaultFiles |

   Optional: `builder.phplint=1` checks all PHP in the assembled package, and `project.movePackage=1` with `project.movePackageTo=<folder>` moves the finished package elsewhere.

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

Because of this, `src/` can't be zipped and installed directly. Always install a built package.

There is no automated test suite. Check changes by installing the built package on a Joomla test site.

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
| `seconds` | int | Seconds from now until the event (negative after it) |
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

When **Show hours and minutes** and **JavaScript effect** are both on, the layout calls `$this->printCountDownJS()`. That prints an inline script (plain JavaScript, no jQuery) which counts down once a second from `event->seconds`. It writes into:

- `#clockJS{instanceId}`: hours, minutes and seconds (inside `DetailCount`)
- `#clockDayJS{instanceId}`: the day count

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

Date and time formats are stored as strftime-style strings (for example `%B %d, %G`). `Alledia\OSTimer\DateTime::localeFormat()` converts them to ICU patterns and formats them with `IntlDateFormatter` in the current site language. Some tokens have no exact ICU equivalent; they are marked in the `$icuFormat` map in `DateTime.php`. ICU has no AM/PM token with a fixed case, so `replaceMeridiem()` replaces `%p` with the language's marker in upper case and `%P` with it in lower case (`%r` is expanded to `%I:%M:%S %p` first). If `intl` is missing, it falls back to `strftime()`, which is deprecated as of PHP 8.1.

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

1. Update `<version>` and `<creationDate>` in `src/mod_ostimer.xml`.
2. Add any removed files or folders to `<obsolete>` in the manifest.
3. Commit with the message `Release vX.Y.Z`.
4. Build the package with `phing`.

## Coding conventions

- Every PHP file starts with the Joomlashack GPL header block and `defined('_JEXEC') or die();`.
- Code follows the PSR coding standards and is checked with PHP_CodeSniffer. Classes that Joomla requires to be global (`ModOstimerHelper`, `mod_ostimerInstallerScript`) turn off the relevant checks with `phpcs:disable` comments.
- Put new classes under `src/library/Alledia/OSTimer/` in the `Alledia\OSTimer` namespace so the autoloader finds them.
- Code must run on every PHP version from 7.4 to 8.5. Lint with each version you have, e.g. `php -l`.

## Known issues

- **Year around New Year.** The supplied date formats use `%G`, which is the ISO week-numbering year, not the calendar year. For a few days around 1 January the shown year can be off by one (for example, 31 December 2029 shows as 2030). Using `%Y` in the format strings would fix this.
- **Caching.** The seconds remaining are worked out on the server and written into the page. If the page or module output is cached, the countdown starts from the cached time and runs ahead or behind.
- **`ev_image`.** The code reads an `ev_image` setting, but the Free manifest has no field for it.
- **Without `intl`.** The `strftime()` fallback is deprecated from PHP 8.1, so sites without `intl` get deprecation notices on PHP 8.1 and later. PHP 9 is expected to remove `strftime()`.
