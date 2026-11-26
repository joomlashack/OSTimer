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

use Codeception\Test\Unit;
use SimpleXMLElement;
use Tests\Support\Paths;

/**
 * Checks the module manifest against the source, composer.json and the PHPStan
 * settings, the way ShackBuilder and the Joomla installer read them
 */
class ManifestTest extends Unit
{
    /**
     * Core Joomla field types the manifest uses
     */
    protected const CORE_FIELDS = [
        'calendar',
        'color',
        'list',
        'modulelayout',
        'number',
        'radio',
        'text',
        'textarea',
        'timezone',
        'url',
    ];

    /**
     * Settings the code reads that only the Pro edition's form has
     */
    protected const PRO_SETTINGS = ['ev_image'];

    /**
     * Settings Joomla's module renderer reads, which modules don't put in their form
     */
    protected const JOOMLA_SETTINGS = ['cachemode'];

    /**
     * @var ?SimpleXMLElement
     */
    protected static ?SimpleXMLElement $manifest = null;

    public function testListedFilesExist(): void
    {
        $manifest = $this->getManifest();

        $missing = [];
        foreach ([$manifest->files, $manifest->media] as $files) {
            $folder = trim((string)$files['folder'], '/');
            foreach ($files->children() as $entry) {
                $path = ltrim($folder . '/' . $entry, '/');
                if ($this->sourceExists($path) == false) {
                    $missing[] = $path;
                }
            }
        }

        $this->assertSame([], $missing, 'Not in src, ShackInstaller or ShackDefaultFiles');
    }

    public function testInstallerScriptExists(): void
    {
        $this->assertFileExists(Paths::root() . '/src/' . $this->getManifest()->scriptfile);
    }

    public function testComposerMatchesManifest(): void
    {
        $manifest = $this->getManifest();
        $composer = $this->getComposer();
        $extra    = $composer['extra'];

        $entry = $manifest->xpath('files/filename[@module]')[0];

        $this->assertSame('module', (string)$manifest['type']);
        $this->assertSame('joomla-module', $composer['type']);
        $this->assertSame($extra['client'], (string)$manifest['client']);
        $this->assertSame($extra['element'], (string)$entry['module']);
        $this->assertSame($extra['element'] . '.php', (string)$entry);
        $this->assertSame($extra['element'], (string)$manifest->name);
        $this->assertSame($extra['element-short'], (string)$manifest->alledia->element);
        $this->assertSame('mod_' . $extra['element-short'], $extra['element']);
        $this->assertSame($extra['package-license'], (string)$manifest->alledia->license);
        $this->assertSame(strtoupper($extra['package-license']), (string)$manifest->variant);
        $this->assertSame('>=' . $manifest->alledia->phpminimum, $composer['require']['php']);
    }

    /**
     * The supported versions are documented as Joomla 3.10 and later, PHP 7.4 and
     * later. ShackInstaller treats both as minimums.
     */
    public function testMinimumVersions(): void
    {
        $manifest = $this->getManifest();

        $this->assertSame('3.10', (string)$manifest->alledia->targetplatform);
        $this->assertSame('7.4', (string)$manifest->alledia->phpminimum);

        // PHPStan analyses for the same PHP versions
        $this->assertMatchesRegularExpression(
            '/^\s+min: 70400$/m',
            file_get_contents(Paths::root() . '/phpstan.neon.dist')
        );
    }

    public function testInstallerClassMatchesManifest(): void
    {
        $manifest = $this->getManifest();
        $class    = (string)$manifest->xpath('files/filename[@module]')[0]['module'] . 'InstallerScript';

        $this->assertMatchesRegularExpression(
            '/^class ' . $class . ' extends AbstractScript$/mi',
            file_get_contents(Paths::root() . '/src/' . $manifest->scriptfile)
        );
    }

    public function testVersion(): void
    {
        $manifest = $this->getManifest();

        // As ShackBuilder's set-version writes it: 3.1.2, or 3.1.2a1, 3.1.2b1, 3.1.2rc1
        $this->assertMatchesRegularExpression('/^\d+\.\d+\.\d+((a|b|rc)\d+)?$/', (string)$manifest->version);
        $this->assertNotFalse(strtotime((string)$manifest->creationDate), 'creationDate');
    }

    public function testFieldTypesExist(): void
    {
        $missing = [];
        foreach ($this->getManifest()->xpath('config//field[@type]') as $field) {
            $type = strtolower((string)$field['type']);
            if (in_array($type, static::CORE_FIELDS) == false) {
                // Loaded from addfieldpath, which the build fills from ShackDefaultFiles
                $file = 'form/fields/' . $type . '.php';
                if ($this->sourceExists($file) == false) {
                    $missing[] = $type;
                }
            }
        }

        $this->assertSame([], $missing);
    }

    public function testFieldPathIsTheModuleFolder(): void
    {
        $this->assertSame(
            '/modules/mod_ostimer/form/fields',
            (string)$this->getManifest()->config['addfieldpath']
        );
    }

    public function testFieldNamesAreUnique(): void
    {
        $names = $this->getFieldNames();

        $this->assertSame([], array_keys(array_filter(array_count_values($names), function ($count) {
            return $count > 1;
        })));
    }

    public function testShowonRefersToExistingFields(): void
    {
        $fields = [];
        foreach ($this->getManifest()->xpath('config/fields/fieldset/field[@name]') as $field) {
            $fields[(string)$field['name']] = $field;
        }

        $missing = [];
        foreach ($this->getManifest()->xpath('config//field[@showon]') as $field) {
            foreach (preg_split('/\[(?:AND|OR)]/', (string)$field['showon']) as $condition) {
                [$name, $value] = explode(':', $condition, 2);
                if (isset($fields[$name]) == false) {
                    $missing[] = $field['name'] . ' shows on ' . $name;
                    continue;
                }

                $options = [];
                foreach ($fields[$name]->option as $option) {
                    $options[] = (string)$option['value'];
                }
                if ($options && in_array($value, $options) == false) {
                    $missing[] = $field['name'] . ' shows on ' . $condition;
                }
            }
        }

        $this->assertSame([], $missing);
    }

    /**
     * The module reads these with $params->get(). Settings the code uses must be in
     * the form, or no one can change them.
     */
    public function testCodeSettingsAreInTheForm(): void
    {
        preg_match_all(
            '/params->get\(\s*\'([a-z_]+)\'/',
            file_get_contents(Paths::root() . '/src/library/Alledia/OSTimer/AbstractModule.php'),
            $matches
        );

        $this->assertNotEmpty($matches[1]);
        $this->assertSame(
            [],
            array_values(array_diff(
                array_unique($matches[1]),
                $this->getFieldNames(),
                static::PRO_SETTINGS,
                static::JOOMLA_SETTINGS
            ))
        );
    }

    /**
     * Each value is a language key that holds a strftime-style format
     */
    public function testFormatOptionsAreLanguageKeys(): void
    {
        $strings = parse_ini_file(Paths::root() . '/src/language/en-GB/en-GB.mod_ostimer.ini');

        foreach (['ev_ddate_format', 'ev_dtime_format'] as $name) {
            $field = $this->getManifest()->xpath(sprintf('config//field[@name="%s"]', $name))[0];

            foreach ($field->option as $option) {
                $value = (string)$option['value'];
                if ($value !== '') {
                    $this->assertStringContainsString('%', $strings[$value] ?? '', $name . ' ' . $value);
                }
            }
        }
    }

    public function testObsoleteItemsBelongToThisModule(): void
    {
        foreach ($this->getManifest()->xpath('alledia/obsolete//folder | alledia/obsolete//file') as $path) {
            $this->assertStringContainsString('mod_ostimer', (string)$path);
        }
    }

    public function testUpdateServerIsForThisPackage(): void
    {
        $extra  = $this->getComposer()['extra'];
        $server = trim((string)$this->getManifest()->updateservers->server);

        $this->assertMatchesRegularExpression(
            sprintf(
                '#^https://.+/%s/stable/%s/?$#',
                preg_quote($extra['package-license'], '#'),
                preg_quote($extra['element'], '#')
            ),
            $server
        );
    }

    /**
     * @return string[]
     */
    protected function getFieldNames(): array
    {
        $names = [];
        foreach ($this->getManifest()->xpath('config/fields/fieldset/field[@name]') as $field) {
            $names[] = (string)$field['name'];
        }

        return $names;
    }

    /**
     * ShackBuilder adds ShackInstaller's src (library, views) to packages with an
     * installer script, and the ShackDefaultFiles include supplies the shared form
     * fields and media. For anything but a component, ShackDefaultFiles' admin
     * folder goes to the package root.
     *
     * @param string $path Relative to src
     *
     * @return bool
     */
    protected function sourceExists(string $path): bool
    {
        return file_exists(Paths::root() . '/src/' . $path)
            || file_exists(Paths::installer() . '/src/' . $path)
            || file_exists(Paths::defaultFiles() . '/src/' . $path)
            || file_exists(Paths::defaultFiles() . '/src/admin/' . $path);
    }

    /**
     * @return array
     */
    protected function getComposer(): array
    {
        return json_decode(file_get_contents(Paths::root() . '/composer.json'), true);
    }

    /**
     * @return SimpleXMLElement
     */
    protected function getManifest(): SimpleXMLElement
    {
        if (static::$manifest === null) {
            static::$manifest = new SimpleXMLElement(file_get_contents(Paths::root() . '/src/mod_ostimer.xml'));
        }

        return static::$manifest;
    }
}
