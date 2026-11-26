<?php

/**
 * @package   OSTimer
 * @contact   www.joomlashack.com, help@joomlashack.com
 * @copyright 2026 Joomlashack.com. All rights reserved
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

namespace Tests\Unit;

use Alledia\OSTimer\DateTime;
use DateTimeZone;
use IntlDateFormatter;
use Tests\Support\ModuleTestCase;

/**
 * DateTime::localeFormat() converts the strftime-style formats in the language
 * files to ICU patterns and formats them in the site language
 */
class DateTimeTest extends ModuleTestCase
{
    /**
     * @dataProvider englishFormatProvider
     */
    public function testShippedEnglishFormats(string $key, string $expected): void
    {
        $format = static::getStrings('en-GB')[$key];

        $this->assertSame($expected, $this->createDate('2030-07-04 13:23')->localeFormat($format));
    }

    /**
     * Every format option in the settings, for Thursday 4 July 2030, 13:23
     *
     * @return string[][]
     */
    public function englishFormatProvider(): array
    {
        return [
            ['MOD_OSTIMER_DATE_FORMAT_US', '07/04/2030'],
            ['MOD_OSTIMER_DATE_FORMAT_INT', '04/07/2030'],
            ['MOD_OSTIMER_DATE_FORMAT_LC1', 'July 04, 2030'],
            ['MOD_OSTIMER_DATE_FORMAT_LC2', 'Jul 04, 2030'],
            ['MOD_OSTIMER_DATE_FORMAT_LC3', 'Thursday, July 04, 2030'],
            ['MOD_OSTIMER_DATE_FORMAT_LC4', 'Thursday, Jul 04, 2030'],
            ['MOD_OSTIMER_DATE_FORMAT_LC5', '2030. July 4, Thursday'],
            ['MOD_OSTIMER_TIME_FORMAT_12H_UPPER', '01:23 PM'],
            ['MOD_OSTIMER_TIME_FORMAT_12H_LOWER', '01:23 pm'],
            ['MOD_OSTIMER_TIME_FORMAT_24H', '13:23'],
        ];
    }

    /**
     * Monday 31 December 2029 is in ISO week 1 of 2030, so a format using the ISO
     * week-numbering year (%G) would show 2030
     *
     * @dataProvider allLanguagesProvider
     */
    public function testYearAroundNewYear(string $tag): void
    {
        $this->setLanguage($tag);

        $date = $this->createDate('2029-12-31 13:23');
        foreach (static::getStrings($tag) as $key => $format) {
            if (preg_match('/^MOD_OSTIMER_DATE_FORMAT_[A-Z0-9]+$/', $key)) {
                $this->assertStringContainsString('2029', $date->localeFormat($format), $tag . ' ' . $key);
            }
        }
    }

    public function testNamesAreInTheSiteLanguage(): void
    {
        $date = $this->createDate('2030-07-04 13:23');

        $this->setLanguage('es-ES');
        $this->assertSame('jueves, julio 04, 2030', $date->localeFormat('%A, %B %d, %Y'));

        $this->setLanguage('nl-NL');
        $this->assertSame('donderdag, juli 04, 2030', $date->localeFormat('%A, %B %d, %Y'));
    }

    /**
     * ICU's AM/PM marker has a language-dependent case, en-GB's is lower case. %p
     * must still be upper case and %P lower case.
     *
     * @dataProvider meridiemProvider
     */
    public function testMeridiemCase(string $time, string $format, string $expected): void
    {
        $this->assertSame($expected, $this->createDate('2030-07-04 ' . $time)->localeFormat($format));
    }

    /**
     * @return string[][]
     */
    public function meridiemProvider(): array
    {
        return [
            'morning %p'   => ['09:05', '%I:%M %p', '09:05 AM'],
            'morning %P'   => ['09:05', '%I:%M %P', '09:05 am'],
            'afternoon %p' => ['13:23', '%I:%M %p', '01:23 PM'],
            'afternoon %P' => ['13:23', '%I:%M %P', '01:23 pm'],
            '%r'           => ['13:23', '%r', '01:23:00 PM'],
            'no space'     => ['13:23', '%l:%M%P', '1:23pm'],
            'both'         => ['13:23', '%p %P', 'PM pm'],
        ];
    }

    /**
     * @dataProvider languageProvider
     */
    public function testMeridiemCaseInOtherLanguages(string $tag): void
    {
        $this->setLanguage($tag);

        $formatter = new IntlDateFormatter($tag, IntlDateFormatter::NONE, IntlDateFormatter::NONE);
        $formatter->setPattern('a');

        $date   = $this->createDate('2030-07-04 13:23');
        $marker = $formatter->format($date->getTimestamp());

        $this->assertSame('01:23 ' . mb_strtoupper($marker), $date->localeFormat('%I:%M %p'));
        $this->assertSame('01:23 ' . mb_strtolower($marker), $date->localeFormat('%I:%M %P'));
    }

    /**
     * @return string[][]
     */
    public function languageProvider(): array
    {
        return ['es-ES' => ['es-ES'], 'nl-NL' => ['nl-NL']];
    }

    /**
     * @return string[][]
     */
    public function allLanguagesProvider(): array
    {
        return ['en-GB' => ['en-GB']] + $this->languageProvider();
    }

    public function testShowsTheTimeInTheDatesTimezone(): void
    {
        $default = date_default_timezone_get();

        try {
            date_default_timezone_set('America/Los_Angeles');

            $date = $this->createDate('2030-07-04 13:23', 'Asia/Tokyo');
            $this->assertSame('July 04, 2030 13:23', $date->localeFormat('%B %d, %Y %H:%M'));
        } finally {
            date_default_timezone_set($default);
        }
    }

    public function testTextWithoutTokensIsUnchanged(): void
    {
        $this->assertSame('', $this->createDate('2030-07-04 13:23')->localeFormat(''));
        $this->assertSame('100%', $this->createDate('2030-07-04 13:23')->localeFormat('100%%'));
    }

    public function testJavascriptUtcArray(): void
    {
        // 13:23 in New York in July is 17:23 UTC. JavaScript months start at 0.
        $this->assertSame(['2030', 6, '04', '17', '23'], $this->createDate('2030-07-04 13:23')->getJSUTCArray());
    }

    /**
     * @param string $time
     * @param string $timezone
     *
     * @return DateTime
     */
    protected function createDate(string $time, string $timezone = 'America/New_York'): DateTime
    {
        return new DateTime($time, new DateTimeZone($timezone));
    }
}
