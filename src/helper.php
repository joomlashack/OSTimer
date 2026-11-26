<?php

/**
 * @package   OSTimer
 * @contact   www.joomlashack.com, help@joomlashack.com
 * @copyright 2017-2026 Joomlashack.com. All rights reserved
 * @license   https://www.gnu.org/licenses/gpl.html GNU/GPL
 *
 * This file is part of OSTimer.
 *
 * OSTimer is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 2 of the License, or
 * (at your option) any later version.
 *
 * OSTimer is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with OSTimer.  If not, see <https://www.gnu.org/licenses/>.
 */

use Alledia\Framework\Factory;
use Alledia\OSTimer\DateTime;

// phpcs:disable PSR1.Files.SideEffects.FoundWithSymbols
defined('_JEXEC') or die();
// phpcs:enable PSR1.Files.SideEffects.FoundWithSymbols

// phpcs:disable PSR1.Classes.ClassDeclaration.MissingNamespace
abstract class ModOstimerHelper
{
    /**
     * @var string[]
     */
    protected static array $log = [];

    /**
     * @return string
     * @throws Exception
     */
    public static function getAjax(): string
    {
        try {
            if ((include 'include.php') == false) {
                return '';
            }

            $input = Factory::getInput();

            $event         = $input->getString('time', '');
            $now           = $input->getString('date');
            $tzId          = $input->getString('tzid');
            $offsetMinutes = $input->getInt('offset', 0);
            $offsetSeconds = 0 - ($offsetMinutes * 60); // Javascript reports offset in inverse minutes

            $eventTime = new DateTime($event);

            static::logEntry('event', $eventTime->format('c (e)'));
            static::logEntry('jsnow', $now);
            static::logEntry('jsoffset', (string)$offsetMinutes);
            static::logEntry('jstzid', $tzId);

            $userTimezone = static::createTimezone($offsetSeconds, $tzId);

            if ($userTimezone instanceof DateTimeZone) {
                $eventTime->setTimezone($userTimezone);
            }
            static::logEntry('Event', $eventTime->format('c (e)'));

            $format   = $input->getString('display', '');
            $tzFormat = $input->getString('tz');

            $dateString = $eventTime->localeFormat($format);
            if ($tzFormat) {
                $dateString .= ' ' . str_replace('_', ' ', $eventTime->format($tzFormat));
            }

            return static::renderLog() . $dateString;
        } catch (Throwable $error) {
            static::logEntry('error', $error->getMessage());
        }

        return static::renderLog();
    }

    /**
     * Create a DateTimeZone object using either a timezone id
     * (e.g. America/New_York) or GMT offset. Note that we are
     * ignoring Timezone names and abbreviations (e.g. Eastern Standard Time
     * or EST) because the data tables have been found to be unreliable for
     * our purposes here.
     *
     * @param int     $offset   GMT offset seconds (west < 0, east > 0)
     * @param ?string $tzString Recognized Intl Timezone ID
     *
     * @return ?DateTimeZone
     */
    protected static function createTimezone(int $offset = 0, ?string $tzString = null): ?DateTimeZone
    {
        try {
            // We need a reference DateTime to check the offset of the created DateTimeZone
            $now = new DateTime();

            if ($tzString) {
                // Attempt to create by Intl Timezone ID
                try {
                    if (in_array($tzString, timezone_identifiers_list())) {
                        $timezone = new DateTimeZone($tzString);
                        if ($timezone->getOffset($now) == $offset) {
                            static::logEntry('tzok', $tzString);

                            return $timezone;
                        }
                    }
                } catch (Throwable $error) {
                    static::logEntry('tzerror', $error->getMessage());
                }
            }
            static::logEntry('tzfail', $tzString);

            // Look for the first timezone that will give us the specified GMT offset
            $tzList = timezone_abbreviations_list();
            foreach ($tzList as $codes) {
                foreach ($codes as $tzData) {
                    if ($tzId = $tzData['timezone_id']) {
                        $tzOffset = $tzData['offset'];
                        if ($tzOffset == $offset) {
                            try {
                                $timezone = new DateTimeZone($tzId);
                                if ($timezone->getOffset($now) == $offset) {
                                    static::logEntry('tzfound', $tzId);

                                    return $timezone;
                                }
                                static::logEntry('tzreject', $tzId);
                            } catch (Exception $error) {
                                static::logEntry('tzbad', $tzId);
                            }
                        }
                    }
                }
            }

            // Still nothing! Use the offset to create a GMT+hh:mm type timezone
            $offsetMinutes = intdiv(abs($offset), 60);

            $gmtString = sprintf(
                'GMT%s%02d:%02d',
                $offset < 0 ? '-' : '+',
                intdiv($offsetMinutes, 60),
                $offsetMinutes % 60
            );

            try {
                $timezone = new DateTimeZone($gmtString);
                static::logEntry('gmtok', $gmtString);

                return $timezone;
            } catch (Exception $error) {
                static::logEntry('gmtfail', $gmtString);
            }
        } catch (Exception $error) {
            static::logEntry('error', $error->getMessage());
        }

        return null;
    }

    /**
     * @return string
     */
    protected static function renderLog(): string
    {
        try {
            if (Factory::getInput()->getInt('debug') && static::$log) {
                static::logEntry('Server', date('c (e)'));
                static::logEntry('utc', gmdate('c (e)'));

                return sprintf(
                    '<div class="alert-error" style="text-align: left;"><ul><li>%s</li></ul></div>',
                    join('</li><li>', static::$log)
                );
            }
        } catch (Throwable $error) {
            // ignore
        }

        return '';
    }

    /**
     * @param string  $label
     * @param ?string $text
     */
    protected static function logEntry(string $label, ?string $text = null)
    {
        if ($text) {
            static::$log[] = sprintf('%s: %s', strtoupper($label), $text);
        } else {
            static::$log[] = sprintf('<i class="icon-info"></i>%s', $label);
        }
    }
}
