[![Joomlashack](https://www.joomlashack.com/images/logo_circle_small.png)](https://www.joomlashack.com)

OSTimer
=======

## About

OSTimer is a Joomla site module that shows a countdown to an event of your choice. It is developed and maintained by [Joomlashack](https://www.joomlashack.com/joomla-extensions/ostimer/). It was originally created by Beliyadm (http://blog.pbelkov.com).

This repository holds the free edition. It is also listed on the [Joomla Extensions Directory](https://extensions.joomla.org/extension/ostimer/).

## Features

- Countdown in days, hours, minutes and seconds, updated live in the browser or shown as static text
- Event title, date and link
- Event time set in any timezone, with the option to show the date in each visitor's own local time
- Choice of date and time formats, displayed in the site's language
- Custom message when the countdown ends, or hide the module after the event
- Custom number color, optional stylesheet, and support for template layout overrides
- Translations: English, Spanish and Dutch

## Requirements

- Joomla 3.10, 4.x, 5.x or 6.x
- PHP 7.4 to 8.5 with the `intl` extension, within the PHP range your Joomla version supports

## Installation

Install the packaged module from the Joomla Extension Manager. The package also installs the Joomlashack framework library it needs.

Once installed, create a new **OSTimer** site module, set the event date, time and timezone, and assign it to a module position.

## Development

See the [Developer Guide](docs/DEVELOPER.md) for how to build packages, how the code is organized, template overrides, translations and the release process.

## License

[GNU General Public License v2 or later](http://www.gnu.org/copyleft/gpl.html)
