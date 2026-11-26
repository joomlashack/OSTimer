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

namespace Tests\Support;

use Alledia\OSTimer\AbstractModule;
use Codeception\Test\Unit;
use DateTime;
use JDatabaseDriverSqlite;
use Joomla\CMS\Factory;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Language;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Version;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\Sqlite\SqliteDriver;
use Joomla\DI\Container;
use ReflectionProperty;
use Tests\Support\Fixtures\TestApplication;
use Tests\Support\Fixtures\TestDocument;

/**
 * Runs the module outside Joomla, against real Joomla and framework classes. Each
 * test gets a fresh application, document and in-memory database, and the
 * HTMLHelper calls that need a real page are recorded instead of run.
 */
abstract class ModuleTestCase extends Unit
{
    /**
     * HTMLHelper keys that are recorded in $htmlCalls instead of run
     */
    protected const HTML_STUBS = ['jquery.framework', 'stylesheet', 'image'];

    /**
     * @var TestApplication
     */
    protected TestApplication $app;

    /**
     * @var TestDocument
     */
    protected TestDocument $document;

    /**
     * The arguments of each recorded HTMLHelper call, by key
     *
     * @var array[]
     */
    protected array $htmlCalls = [];

    /**
     * @var string[][]
     */
    protected static array $strings = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->ignoreJoomlaDeprecations();

        $this->document = new TestDocument();
        $this->app      = new TestApplication($this->createLanguage('en-GB'), $this->document);

        Factory::$application = $this->app;
        Factory::$language    = $this->app->getLanguage();
        Factory::$document    = $this->document;

        $this->createDatabase();
        $this->setEnabledPlugins([]);

        foreach (static::HTML_STUBS as $key) {
            HTMLHelper::register($key, function (...$args) use ($key) {
                $this->htmlCalls[$key][] = $args;

                return $key === 'image' ? sprintf('<img src="%s" alt="%s">', $args[0], $args[1]) : null;
            });
        }
    }

    protected function tearDown(): void
    {
        Factory::$application = null;
        Factory::$language    = null;
        Factory::$document    = null;
        Factory::$database    = null;

        if (Version::MAJOR_VERSION >= 4) {
            Factory::$container = null;
        }

        foreach (static::HTML_STUBS as $key) {
            HTMLHelper::unregister($key);
        }

        $plugins = new ReflectionProperty(PluginHelper::class, 'plugins');
        $plugins->setValue(null, null);

        restore_error_handler();

        parent::tearDown();
    }

    /**
     * Sets the plugins PluginHelper reports as enabled, instead of reading them from
     * #__extensions
     *
     * @param string[] $plugins As group/element, such as system/cache
     *
     * @return void
     */
    protected function setEnabledPlugins(array $plugins): void
    {
        $loaded = [];
        foreach ($plugins as $id => $plugin) {
            [$type, $name] = explode('/', $plugin);

            $loaded[] = (object)[
                'id'     => $id + 1,
                'type'   => $type,
                'name'   => $name,
                'params' => '{}',
            ];
        }

        $property = new ReflectionProperty(PluginHelper::class, 'plugins');
        $property->setValue(null, $loaded);
    }

    /**
     * Switches the site language for the rest of the test
     *
     * @param string $tag
     *
     * @return void
     */
    protected function setLanguage(string $tag): void
    {
        $language = $this->createLanguage($tag);
        $config   = $this->app->config;

        $this->app         = new TestApplication($language, $this->document);
        $this->app->config = $config;

        Factory::$application = $this->app;
        Factory::$language    = $language;
    }

    /**
     * A Language that translates with the module's own strings for that language
     *
     * @param string $tag
     *
     * @return Language
     */
    protected function createLanguage(string $tag): Language
    {
        $strings = static::getStrings($tag);

        /** @var Language $language */
        $language = $this->makeEmpty(Language::class, [
            '_'                 => function ($string) use ($strings) {
                return $strings[strtoupper((string)$string)] ?? $string;
            },
            'hasKey'            => function ($key) use ($strings) {
                return isset($strings[strtoupper((string)$key)]);
            },
            // Joomla's en-GB plural rules
            'getPluralSuffixes' => function ($count) {
                if ($count == 0) {
                    return ['0'];
                }

                return $count == 1 ? ['ONE', '1'] : ['OTHER', 'MORE'];
            },
            'getTag'            => $tag,
            'getPaths'          => [],
            'load'              => true,
        ]);

        return $language;
    }

    /**
     * Creates the module the way mod_ostimer.php does, from a row of #__modules
     *
     * @param array $params The module settings
     * @param int   $id
     *
     * @return AbstractModule
     */
    protected function createModule(array $params = [], int $id = 101): AbstractModule
    {
        $module = (object)[
            'id'        => $id,
            'title'     => 'Countdown',
            'module'    => 'mod_ostimer',
            'position'  => 'sidebar-right',
            'content'   => '',
            'showtitle' => 1,
            'menuid'    => 0,
            'style'     => '',
            'params'    => json_encode($params),
        ];

        $instance = AbstractModule::getInstance($module);
        $this->assertInstanceOf(AbstractModule::class, $instance);

        return $instance;
    }

    /**
     * Runs the module and returns what it printed
     *
     * @param AbstractModule $module
     *
     * @return string
     */
    protected function render(AbstractModule $module): string
    {
        ob_start();
        try {
            $module->init();
        } finally {
            $output = ob_get_clean();
        }

        return $output;
    }

    /**
     * The settings for an event at the given time, in the time's timezone. The
     * module only stores minutes, so seconds are dropped.
     *
     * @param DateTime $time
     * @param array    $params Other settings
     *
     * @return array
     */
    protected function eventAt(DateTime $time, array $params = []): array
    {
        return array_merge(
            [
                'ev_date'  => $time->format('Y-m-d'),
                'ev_h'     => $time->format('G'),
                'ev_min'   => $time->format('i'),
                'timezone' => $time->getTimezone()->getName(),
                'loadcss'  => 0,
            ],
            $params
        );
    }

    /**
     * The event data the module passes to its layout
     *
     * @param AbstractModule $module
     *
     * @return object
     */
    protected function getEvent(AbstractModule $module): object
    {
        $property = new ReflectionProperty(AbstractModule::class, 'event');

        return $property->getValue($module);
    }

    /**
     * The module's strings for a language, as Joomla reads them
     *
     * @param string $tag
     *
     * @return string[]
     */
    protected static function getStrings(string $tag): array
    {
        if (isset(static::$strings[$tag]) == false) {
            $file = sprintf('%1$s/src/language/%2$s/%2$s.mod_ostimer.ini', Paths::root(), $tag);

            static::$strings[$tag] = is_file($file) ? parse_ini_file($file) : [];
        }

        return static::$strings[$tag];
    }

    /**
     * The framework's extension classes look the module up in #__extensions. It
     * isn't there, the same as before the first save of its options.
     *
     * @return void
     */
    protected function createDatabase(): void
    {
        $options = [
            'driver'   => 'sqlite',
            'database' => ':memory:',
            'prefix'   => 'jos_',
        ];

        // Not JDatabaseDriver::getInstance(), which would share one database between tests
        $db = Version::MAJOR_VERSION < 4
            ? new JDatabaseDriverSqlite($options)
            : new SqliteDriver($options);

        $db->setQuery(
            'CREATE TABLE #__extensions ('
            . 'extension_id INTEGER PRIMARY KEY, name TEXT, type TEXT, element TEXT, folder TEXT,'
            . ' enabled INTEGER, params TEXT)'
        )->execute();

        Factory::$database = $db;

        if (Version::MAJOR_VERSION >= 4) {
            // Alledia\Framework\Factory::getDatabase() reads it from the container
            $container = new Container();
            $container->set('DatabaseDriver', $db);
            $container->set(DatabaseInterface::class, $db);

            Factory::$container = $container;
        }
    }

    /**
     * Codeception turns every deprecation into a test failure. Older Joomla releases
     * predate deprecations newer PHP versions added for how code is written, such as
     * implicitly nullable parameters, and the module can't fix those, so they are
     * ignored when raised in the Joomla checkout. Deprecations about how Joomla is
     * called, such as passing null, still fail, because the module can cause them.
     *
     * Joomla's SQLite driver, which only the tests use, calls PDO methods PHP 8.5
     * deprecated, so those are ignored too.
     *
     * @return void
     */
    protected function ignoreJoomlaDeprecations(): void
    {
        $joomla   = realpath(Paths::joomla()) . '/';
        $previous = null;

        $declarations = '/^(?:'
            . 'Return type of '
            . '|.* implements the Serializable interface'
            . '|.*Implicitly marking parameter \$\w+ as nullable'
            . '|Non-canonical cast'
            . '|Creation of dynamic property '
            . '|Method PDO::sqlite\w+\(\) is deprecated'
            . ')/';

        $previous = set_error_handler(
            function (
                int $level,
                string $message,
                string $file = '',
                int $line = 0
            ) use (
                &$previous,
                $joomla,
                $declarations
            ) {
                if (
                    ($level & E_DEPRECATED)
                    && str_starts_with((string)realpath($file), $joomla)
                    && preg_match($declarations, $message)
                ) {
                    return true;
                }

                return $previous ? $previous($level, $message, $file, $line) : false;
            }
        );
    }
}
