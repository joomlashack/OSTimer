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

use Alledia\OSTimer\Free\Joomla\Module;
use DateTime;
use DateTimeZone;
use Tests\Support\ModuleTestCase;
use Tests\Support\Paths;

/**
 * Renders the module with the default layout. Countdown tests use events relative
 * to the current time; date display tests use a fixed event in 2030.
 */
class ModuleTest extends ModuleTestCase
{
    /**
     * A Thursday, during daylight saving time in New York
     */
    protected const FIXED_EVENT = '2030-07-04 13:23';

    public function testFreeEditionIsLoaded(): void
    {
        $this->assertInstanceOf(Module::class, $this->createModule());
    }

    public function testCountdownBeforeTheEvent(): void
    {
        $module = $this->createModule($this->eventAt($this->fromNow('+3 days +2 hours'), ['ev_tit' => 'Launch']));
        $output = $this->render($module);
        $event  = $this->getEvent($module);

        $this->assertFalse($event->expired);
        $this->assertSame('3', $event->days);
        $this->assertEqualsWithDelta(3 * 86400 + 7200, $event->seconds, 61);

        $this->assertStringContainsString('<span class="countdown_title">Launch</span>', $output);
        $this->assertMatchesRegularExpression(
            sprintf(
                '#<span class="countdown_daycount"[^>]*>\s*<span id="clockDayJS%d">\s*3 Days\s*</span>#',
                $event->instanceId
            ),
            $output
        );
        $this->assertStringContainsString('<span id="clockJS' . $event->instanceId . '"></span>', $output);
        $this->assertFalse($event->visitorClock);
        $this->assertMatchesRegularExpression(
            '/let endTime\s*=\s*Date\.now\(\) \+ ' . $event->seconds . ' \* 1000,/',
            $output
        );
    }

    public function testOneDayIsSingular(): void
    {
        $output = $this->render($this->createModule($this->eventAt($this->fromNow('+1 day +2 hours'))));

        $this->assertMatchesRegularExpression('#<span id="clockDayJS\d+">\s*1 Day\s*</span>#', $output);
    }

    public function testCountdownScript(): void
    {
        $output = $this->render($this->createModule($this->eventAt(
            $this->fromNow('+3 days'),
            ['ev_endtime' => "It's over"]
        )));

        $this->assertStringContainsString('finishMessage = "It\'s over"', $output);
        $this->assertStringContainsString('"day":["%s Days","%s Day"]', $output);
        $this->assertStringContainsString('"second":["%s Secs.","%s Sec."]', $output);
    }

    /**
     * A cached copy can be shown long after it was built, so the seconds left when
     * it was built are wrong. The script then counts to the event's own time
     * instead, by the visitor's clock. The Pro edition's Countdown Clock option
     * (ev_clock) overrides this, so the free edition ignores it.
     *
     * @dataProvider clockProvider
     */
    public function testClock(array $params, int $globalCaching, array $plugins, bool $visitorClock): void
    {
        $this->app->config['caching'] = $globalCaching;
        $this->setEnabledPlugins($plugins);

        $module = $this->createModule($this->eventAt($this->fromNow('+3 days'), $params));
        $output = $this->render($module);
        $event  = $this->getEvent($module);

        $this->assertSame($visitorClock, $event->visitorClock);

        $endTime = $visitorClock
            ? 'let endTime       = ' . ($event->timestamp * 1000) . ','
            : 'let endTime       = Date.now() + ' . $event->seconds . ' * 1000,';
        $this->assertStringContainsString($endTime, $output);
    }

    /**
     * Module settings, global caching, enabled plugins, whether the visitor's clock is used
     *
     * @return array[]
     */
    public function clockProvider(): array
    {
        return [
            'no caching'                  => [[], 0, [], false],
            'module cache'                => [['cache' => 1], 1, [], true],
            'module cache, global off'    => [['cache' => 1], 0, [], false],
            'module set to no caching'    => [['cache' => 0], 1, [], false],
            'module caches by itself'     => [['cache' => 1, 'cachemode' => 'id'], 1, [], false],
            'page cache'                  => [[], 0, ['system/cache'], true],
            'page cache and module cache' => [['cache' => 1], 1, ['system/cache'], true],
            'other plugins'               => [[], 0, ['system/sef', 'content/cache'], false],
            'pro setting is ignored'      => [['ev_clock' => 'server'], 0, ['system/cache'], true],
        ];
    }

    /**
     * The end text is a setting, so it can hold anything a JavaScript string can't
     */
    public function testEndTextCannotBreakTheScript(): void
    {
        $output = $this->render($this->createModule($this->eventAt(
            $this->fromNow('+3 days'),
            ['ev_endtime' => "Line one\nLine two</script><b>"]
        )));

        $this->assertStringContainsString('finishMessage = "Line one\\nLine two<\\/script><b>"', $output);
        $this->assertSame(1, substr_count($output, '</script>'));
    }

    public function testStaticCountdownWithoutJavascript(): void
    {
        $output = $this->render($this->createModule($this->eventAt(
            $this->fromNow('+3 days +2 hours +30 minutes'),
            ['ev_js' => 0]
        )));

        $this->assertStringNotContainsString('<script', $output);
        $this->assertStringNotContainsString('clockJS', $output);
        $this->assertMatchesRegularExpression('/\b2 Hrs\. (29|30) Mins\./', $output);
    }

    public function testHoursAndMinutesHidden(): void
    {
        $output = $this->render($this->createModule($this->eventAt(
            $this->fromNow('+3 days +2 hours'),
            ['ev_dhour' => 0]
        )));

        $this->assertStringNotContainsString('<script', $output);
        $this->assertStringNotContainsString('clockJS', $output);
        $this->assertStringNotContainsString('Hrs.', $output);
        $this->assertMatchesRegularExpression('#<span id="clockDayJS\d+">\s*3 Days\s*</span>#', $output);
    }

    public function testLastDayShowsZeroDays(): void
    {
        $module = $this->createModule($this->eventAt($this->fromNow('+2 hours')));
        $output = $this->render($module);

        $this->assertSame('0', $this->getEvent($module)->days);
        $this->assertMatchesRegularExpression('#<span id="clockDayJS\d+">\s*0 Days\s*</span>#', $output);
    }

    public function testLastDayWithoutZeroDay(): void
    {
        $output = $this->render($this->createModule($this->eventAt(
            $this->fromNow('+2 hours'),
            ['show_zero_day' => 0]
        )));

        $this->assertStringNotContainsString('countdown_daycount', $output);
        $this->assertMatchesRegularExpression(
            '#<span class="countdown_hourcount"[^>]*>\s*<span id="clockJS\d+"></span>#',
            $output
        );
    }

    public function testExpiredEventShowsEndText(): void
    {
        $module = $this->createModule($this->eventAt($this->fromNow('-1 day -1 hour'), ['ev_endtime' => 'All done']));
        $output = $this->render($module);
        $event  = $this->getEvent($module);

        $this->assertTrue($event->expired);
        $this->assertSame('-1', $event->days);
        $this->assertStringNotContainsString('id="clockJS', $output);
        // There's nothing left to count down
        $this->assertStringNotContainsString('<script', $output);
        $this->assertStringNotContainsString('countdown_daycount', $output);
        $this->assertMatchesRegularExpression(
            '#<span class="countdown_hourcount"[^>]*>\s*All done\s*</span>#',
            $output
        );
    }

    public function testExpiredEventDefaultEndText(): void
    {
        $output = $this->render($this->createModule($this->eventAt($this->fromNow('-1 hour'))));

        $this->assertMatchesRegularExpression(
            '#<span class="countdown_hourcount"[^>]*>\s*Time\'s Up\s*</span>#',
            $output
        );
    }

    public function testExpiredEventHidden(): void
    {
        $output = $this->render($this->createModule($this->eventAt(
            $this->fromNow('-1 hour'),
            ['show_after_expired' => 0]
        )));

        $this->assertSame('', $output);
    }

    /**
     * @dataProvider timezoneLabelProvider
     */
    public function testDisplayDate(string $label, string $expected): void
    {
        $output = $this->render($this->createModule($this->eventAt($this->fixedEvent(), [
            'ev_ddate_format' => 'MOD_OSTIMER_DATE_FORMAT_LC3',
            'ev_dtime_format' => 'MOD_OSTIMER_TIME_FORMAT_12H_UPPER',
            'show_timezone'   => $label,
        ])));

        $this->assertStringContainsString('<span class="countdown_displaydate">' . $expected . '</span>', $output);
    }

    /**
     * @return string[][]
     */
    public function timezoneLabelProvider(): array
    {
        return [
            'none'         => ['', 'Thursday, July 04, 2030 01:23 PM'],
            'identifier'   => ['e', 'Thursday, July 04, 2030 01:23 PM America/New York'],
            'GMT offset'   => ['P', 'Thursday, July 04, 2030 01:23 PM -04:00'],
            'abbreviation' => ['T', 'Thursday, July 04, 2030 01:23 PM EDT'],
        ];
    }

    public function testTimezoneLabelNeedsATime(): void
    {
        $output = $this->render($this->createModule($this->eventAt($this->fixedEvent(), [
            'ev_ddate_format' => 'MOD_OSTIMER_DATE_FORMAT_LC1',
            'show_timezone'   => 'T',
        ])));

        $this->assertStringContainsString('<span class="countdown_displaydate">July 04, 2030</span>', $output);
    }

    public function testDefaultDateFormat(): void
    {
        $output = $this->render($this->createModule($this->eventAt($this->fixedEvent())));

        $this->assertStringContainsString('<span class="countdown_displaydate">07/04/2030</span>', $output);
    }

    public function testSavedDateWithTime(): void
    {
        // The calendar field's UTC filter saves the date with a time
        $params            = $this->eventAt($this->fixedEvent());
        $params['ev_date'] = '2030-07-04 00:00:00';

        $module = $this->createModule($params);
        $this->render($module);

        $this->assertSame(
            '2030-07-04 13:23 America/New_York',
            $this->getEvent($module)->datetime->format('Y-m-d H:i e')
        );
    }

    public function testDateHidden(): void
    {
        $output = $this->render($this->createModule($this->eventAt($this->fixedEvent(), ['ev_ddate' => 0])));

        $this->assertStringNotContainsString('countdown_displaydate', $output);
    }

    public function testSiteLanguage(): void
    {
        $this->setLanguage('es-ES');

        $output = $this->render($this->createModule($this->eventAt($this->fromNow('+3 days +2 hours'), [
            'ev_ddate_format' => 'MOD_OSTIMER_DATE_FORMAT_LC3',
        ])));

        $this->assertMatchesRegularExpression('#<span id="clockDayJS\d+">\s*3 Días\s*</span>#u', $output);
        $this->assertMatchesRegularExpression(
            '#<span class="countdown_displaydate">(lunes|martes|miércoles|jueves|viernes|sábado|domingo), #u',
            $output
        );
    }

    public function testEventTimezone(): void
    {
        $utc   = $this->createModule($this->eventAt(new DateTime(static::FIXED_EVENT, new DateTimeZone('UTC'))));
        $tokyo = $this->createModule($this->eventAt(new DateTime(static::FIXED_EVENT, new DateTimeZone('Asia/Tokyo'))));

        $this->render($utc);
        $this->render($tokyo);

        // The same wall-clock time comes 9 hours sooner in Tokyo
        $this->assertEqualsWithDelta(
            $this->getEvent($utc)->seconds - 9 * 3600,
            $this->getEvent($tokyo)->seconds,
            2
        );
    }

    public function testTitleHidden(): void
    {
        $module = $this->createModule($this->eventAt(
            $this->fromNow('+3 days'),
            ['ev_tit' => 'Launch', 'ev_dtitle' => 0]
        ));
        $output = $this->render($module);

        $this->assertNull($this->getEvent($module)->title);
        $this->assertStringNotContainsString('countdown_title', $output);
    }

    public function testLink(): void
    {
        $output = $this->render($this->createModule($this->eventAt($this->fromNow('+3 days'), [
            'ev_l'      => 'https://example.com/event',
            'ev_ltitle' => 'Details',
            'ev_tlink'  => '_blank',
        ])));

        $this->assertMatchesRegularExpression(
            '#<span class="countdown_link"><a href="https://example.com/event"[^>]*>Details</a></span>#',
            $output
        );
        $this->assertStringContainsString('target="_blank"', $output);
        $this->assertStringContainsString('title="Details"', $output);
    }

    public function testLinkTextDefaultsToTheUrl(): void
    {
        $output = $this->render($this->createModule($this->eventAt($this->fromNow('+3 days'), [
            'ev_l' => 'https://example.com/event',
        ])));

        $this->assertStringContainsString('>https://example.com/event</a>', $output);
        $this->assertStringContainsString('target="_self"', $output);
    }

    public function testLinkHidden(): void
    {
        $output = $this->render($this->createModule($this->eventAt($this->fromNow('+3 days'), [
            'ev_l'     => 'https://example.com/event',
            'ev_dlink' => 0,
        ])));

        $this->assertStringNotContainsString('countdown_link', $output);
    }

    public function testLocalTimeIsLoadedWithAjax(): void
    {
        $output = $this->render($this->createModule($this->eventAt($this->fixedEvent(), [
            'ev_user'         => 1,
            'ev_ddate_format' => 'MOD_OSTIMER_DATE_FORMAT_LC1',
            'ev_dtime_format' => 'MOD_OSTIMER_TIME_FORMAT_24H',
            'show_timezone'   => 'T',
        ]), 303));

        $this->assertStringContainsString(
            '<span class="countdown_displaydate">Finding your local time...</span>',
            $output
        );
        $this->assertCount(1, $this->htmlCalls['jquery.framework'] ?? []);
        $this->assertCount(1, $this->document->scripts);

        $script = $this->document->scripts[0];
        $this->assertStringContainsString(
            "jQuery('.ostimer-mod-303 .countdown_displaydate').load('index.php', ajaxData)",
            $script
        );

        $this->assertSame(1, preg_match('/var ajaxData = (\{.*?}),/', $script, $match));
        $this->assertSame(
            [
                'option'  => 'com_ajax',
                'module'  => 'ostimer',
                'format'  => 'raw',
                'time'    => '2030-07-04 13:23 America/New_York',
                'display' => '%B %d, %Y %H:%M',
                'tz'      => 'T',
                'date'    => null,
                'offset'  => null,
                'debug'   => 0,
            ],
            json_decode($match[1], true)
        );
    }

    public function testNoScriptsWithoutJavascriptFeatures(): void
    {
        $output = $this->render($this->createModule($this->eventAt($this->fromNow('+3 days'), ['ev_js' => 0])));

        $this->assertStringNotContainsString('<script', $output);
        $this->assertSame([], $this->document->scripts);
        $this->assertArrayNotHasKey('jquery.framework', $this->htmlCalls);
    }

    public function testStylesheet(): void
    {
        $this->render($this->createModule($this->eventAt($this->fromNow('+3 days'), ['loadcss' => 1])));

        $this->assertSame(
            [['mod_ostimer/style.min.css', ['relative' => true]]],
            $this->htmlCalls['stylesheet'] ?? []
        );
    }

    public function testStylesheetOff(): void
    {
        $this->render($this->createModule($this->eventAt($this->fromNow('+3 days'), ['loadcss' => 0])));

        $this->assertArrayNotHasKey('stylesheet', $this->htmlCalls);
    }

    public function testWrapperClasses(): void
    {
        $output = $this->render($this->createModule(
            $this->eventAt($this->fromNow('+3 days'), ['moduleclass_sfx' => ' highlight', 'layout' => '_:default']),
            202
        ));

        $this->assertStringStartsWith(
            '<div class="countdown highlight ostimer-wrapper ostimer-default ostimer-mod-202">',
            $output
        );
    }

    public function testNumberColor(): void
    {
        $output = $this->render($this->createModule($this->eventAt(
            $this->fromNow('+3 days'),
            ['ev_color' => '#ff0000']
        )));

        $this->assertStringContainsString('<span class="countdown_daycount" style="color: #ff0000;">', $output);
    }

    /**
     * ev_image is a Pro setting that shares this layout. With the title hidden, the
     * image's alt text is empty, not null.
     */
    public function testImageWithoutTitle(): void
    {
        $output = $this->render($this->createModule($this->eventAt($this->fromNow('+3 days'), [
            'ev_image'  => 'images/launch.png',
            'ev_tit'    => 'Launch',
            'ev_dtitle' => 0,
        ])));

        $this->assertSame([['images/launch.png', '']], $this->htmlCalls['image'] ?? []);
        $this->assertStringContainsString('<img src="images/launch.png" alt="">', $output);
    }

    public function testEachModuleHasItsOwnCountdown(): void
    {
        $first  = $this->createModule($this->eventAt($this->fromNow('+3 days')), 401);
        $second = $this->createModule($this->eventAt($this->fromNow('+5 days')), 402);

        $firstOutput  = $this->render($first);
        $secondOutput = $this->render($second);

        $firstId  = $this->getEvent($first)->instanceId;
        $secondId = $this->getEvent($second)->instanceId;

        $this->assertSame($firstId + 1, $secondId);
        $this->assertStringContainsString('id="clockJS' . $firstId . '"', $firstOutput);
        $this->assertStringContainsString('})(' . $firstId . ');', $firstOutput);
        $this->assertStringContainsString('id="clockJS' . $secondId . '"', $secondOutput);
        $this->assertStringContainsString('})(' . $secondId . ');', $secondOutput);
    }

    public function testEntryPoint(): void
    {
        $output = (function (object $module): string {
            ob_start();
            include Paths::root() . '/src/mod_ostimer.php';

            return ob_get_clean();
        })((object)[
            'id'     => 501,
            'module' => 'mod_ostimer',
            'params' => json_encode($this->eventAt($this->fromNow('+3 days'))),
        ]);

        $this->assertStringContainsString('ostimer-mod-501', $output);
        $this->assertSame([], $this->app->messages);
    }

    /**
     * @param string $modify A relative time, such as '+3 days'
     *
     * @return DateTime
     */
    protected function fromNow(string $modify): DateTime
    {
        return (new DateTime('now', new DateTimeZone('UTC')))->modify($modify);
    }

    /**
     * @return DateTime
     */
    protected function fixedEvent(): DateTime
    {
        return new DateTime(static::FIXED_EVENT, new DateTimeZone('America/New_York'));
    }
}
