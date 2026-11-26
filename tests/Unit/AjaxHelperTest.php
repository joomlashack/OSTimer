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

use DateTime;
use DateTimeZone;
use ModOstimerHelper;
use ReflectionProperty;
use Tests\Support\ModuleTestCase;
use Tests\Support\Paths;

/**
 * ModOstimerHelper::getAjax() is what com_ajax calls to show the event date in the
 * visitor's timezone. The request carries what the module's script sends.
 */
class AjaxHelperTest extends ModuleTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        require_once Paths::root() . '/src/helper.php';

        // Each request is a new PHP process on a site, so the log starts empty
        $log = new ReflectionProperty(ModOstimerHelper::class, 'log');
        $log->setValue(null, []);
    }

    public function testUsesTheBrowserTimezone(): void
    {
        $output = $this->request([
            'tzid'   => 'Europe/Amsterdam',
            'offset' => $this->browserOffset('Europe/Amsterdam'),
        ]);

        // 13:23 in New York is 19:23 in Amsterdam, summer time in both
        $this->assertSame('July 04, 2030 19:23 CEST', $output);
    }

    public function testUnknownTimezoneIdFallsBackToTheOffset(): void
    {
        $output = $this->request([
            'tzid'   => 'Not/A_Zone',
            'offset' => -330,
            'tz'     => 'P',
        ]);

        $this->assertSame('July 04, 2030 22:53 +05:30', $output);
    }

    public function testMismatchedTimezoneIdFallsBackToTheOffset(): void
    {
        // The browser's clock says UTC+9 whatever its timezone id says
        $output = $this->request([
            'tzid'   => 'Europe/Amsterdam',
            'offset' => -540,
            'tz'     => 'P',
        ]);

        $this->assertSame('July 05, 2030 02:23 +09:00', $output);
    }

    /**
     * No timezone is 17 minutes from UTC
     *
     * @dataProvider gmtProvider
     */
    public function testOffsetWithoutATimezoneUsesGmt(int $offset, string $expected): void
    {
        $output = $this->request([
            'tzid'   => '',
            'offset' => $offset,
            'tz'     => 'P',
            'debug'  => 1,
        ]);

        $this->assertStringEndsWith('</div>' . $expected, $output);
        $this->assertStringContainsString('<li>GMTOK: ', $output);
    }

    /**
     * Browser offsets are minutes behind UTC
     *
     * @return array[]
     */
    public function gmtProvider(): array
    {
        return [
            'east' => [-17, 'July 04, 2030 17:40 +00:17'],
            'west' => [17, 'July 04, 2030 17:06 -00:17'],
        ];
    }

    public function testNoTimezoneLabel(): void
    {
        $output = $this->request([
            'tzid'   => 'Europe/Amsterdam',
            'offset' => $this->browserOffset('Europe/Amsterdam'),
            'tz'     => '',
        ]);

        $this->assertSame('July 04, 2030 19:23', $output);
    }

    public function testDebugLog(): void
    {
        $output = $this->request([
            'tzid'   => 'Europe/Amsterdam',
            'offset' => $this->browserOffset('Europe/Amsterdam'),
            'debug'  => 1,
        ]);

        $this->assertStringStartsWith('<div class="alert-error"', $output);
        $this->assertStringContainsString('<li>TZOK: Europe/Amsterdam</li>', $output);
        $this->assertStringEndsWith('</div>July 04, 2030 19:23 CEST', $output);
    }

    public function testInvalidEventTime(): void
    {
        $this->assertSame('', $this->request(['time' => 'not a date']));
    }

    public function testInvalidEventTimeIsLogged(): void
    {
        $output = $this->request(['time' => 'not a date', 'debug' => 1]);

        $this->assertStringStartsWith('<div class="alert-error"', $output);
        $this->assertStringContainsString('<li>ERROR: ', $output);
    }

    public function testMissingParameters(): void
    {
        $this->app->setRequest(['option' => 'com_ajax', 'module' => 'ostimer', 'format' => 'raw']);

        $this->assertSame('', ModOstimerHelper::getAjax());
    }

    /**
     * Calls the helper with the request the module's script sends for an event on
     * Thursday 4 July 2030 at 13:23 in New York
     *
     * @param array $request Overrides
     *
     * @return string
     */
    protected function request(array $request): string
    {
        $this->app->setRequest(array_merge(
            [
                'option'  => 'com_ajax',
                'module'  => 'ostimer',
                'format'  => 'raw',
                'time'    => '2030-07-04 13:23 America/New_York',
                'display' => '%B %d, %Y %H:%M',
                'tz'      => 'T',
                'date'    => 'Thu Jul 04 2030 19:23:00 GMT+0200',
                'debug'   => 0,
            ],
            $request
        ));

        return ModOstimerHelper::getAjax();
    }

    /**
     * What JavaScript's Date.getTimezoneOffset() returns in that timezone today:
     * minutes behind UTC
     *
     * @param string $timezone
     *
     * @return int
     */
    protected function browserOffset(string $timezone): int
    {
        return (int)(-(new DateTimeZone($timezone))->getOffset(new DateTime()) / 60);
    }
}
