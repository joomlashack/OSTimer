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
use Codeception\Test\Unit;
use ReflectionProperty;
use Tests\Support\Paths;

/**
 * The .ini files are loaded with the module, the .sys.ini files by the installer
 * and the module manager. en-GB is the reference language.
 */
class LanguageTest extends Unit
{
    protected const PREFIX = 'MOD_OSTIMER';

    public function testEveryLanguageFileParses(): void
    {
        $files = $this->getFiles();

        $this->assertCount(6, $files);
        foreach ($files as $file) {
            $this->assertIsArray(parse_ini_file($file, false, INI_SCANNER_RAW), $file);
        }
    }

    public function testNoDuplicateKeys(): void
    {
        foreach ($this->getFiles() as $file) {
            preg_match_all('/^\s*([A-Z0-9_]+)\s*=/m', file_get_contents($file), $matches);

            $duplicates = array_keys(array_filter(array_count_values($matches[1]), function ($count) {
                return $count > 1;
            }));
            $this->assertSame([], $duplicates, basename($file));
        }
    }

    public function testKeysUseTheModulePrefix(): void
    {
        foreach ($this->getFiles() as $file) {
            foreach (array_keys($this->parse($file)) as $key) {
                $this->assertStringStartsWith(static::PREFIX, $key, basename($file));
            }
        }
    }

    public function testEveryLanguageHasTheSameKeys(): void
    {
        foreach (['ini', 'sys.ini'] as $type) {
            $reference = array_keys($this->loadStrings('en-GB', $type));

            foreach ($this->getLanguages() as $tag) {
                $keys = array_keys($this->loadStrings($tag, $type));

                $this->assertSame([], array_values(array_diff($reference, $keys)), $tag . ' ' . $type . ' is missing');
                $this->assertSame([], array_values(array_diff($keys, $reference)), $tag . ' ' . $type . ' has extra');
            }
        }
    }

    public function testManifestStrings(): void
    {
        $runtime = $this->loadStrings('en-GB', 'ini');
        $system  = $this->loadStrings('en-GB', 'sys.ini');

        preg_match_all(
            '/\b' . static::PREFIX . '[A-Z0-9_]*\b/',
            file_get_contents(Paths::root() . '/src/mod_ostimer.xml'),
            $matches
        );

        $this->assertNotEmpty($matches[0]);
        $this->assertSame([], array_values(array_diff(array_unique($matches[0]), array_keys($runtime))));

        // Shown in the module manager and installer, before the .ini file is loaded
        foreach ([static::PREFIX, static::PREFIX . '_DESCRIPTION'] as $key) {
            $this->assertArrayHasKey($key, $system);
        }
    }

    public function testCodeStrings(): void
    {
        $strings = $this->loadStrings('en-GB', 'ini');

        $code = '';
        foreach ($this->getSourceFiles() as $file) {
            $code .= file_get_contents($file);
        }
        preg_match_all('/\b' . static::PREFIX . '_[A-Z0-9_]*/', $code, $matches);

        $this->assertNotEmpty($matches[0]);
        $this->assertSame([], array_values(array_diff(array_unique($matches[0]), array_keys($strings))));
    }

    /**
     * The date and time formats are strftime-style. Each token must be one that
     * DateTime::localeFormat() converts, or it shows up on the page as typed.
     */
    public function testFormatsOnlyUseSupportedTokens(): void
    {
        $property  = new ReflectionProperty(DateTime::class, 'icuFormat');
        $supported = array_merge(array_keys($property->getDefaultValue()), ['%p', '%P', '%r']);

        foreach ($this->getLanguages() as $tag) {
            foreach ($this->getFormats($tag) as $key => $format) {
                preg_match_all('/%./', $format, $tokens);

                $this->assertSame([], array_values(array_diff($tokens[0], $supported)), $tag . ' ' . $key);
            }
        }
    }

    public function testEveryFormatHasALabel(): void
    {
        foreach ($this->getLanguages() as $tag) {
            $strings = $this->loadStrings($tag, 'ini');

            foreach (array_keys($this->getFormats($tag)) as $key) {
                $this->assertArrayHasKey($key . '_LABEL', $strings, $tag);
            }
        }
    }

    /**
     * Filled in with the count, by Text::plural() on the server and by the
     * countdown script in the browser
     */
    public function testCountdownUnitsHaveOnePlaceholder(): void
    {
        foreach ($this->getLanguages() as $tag) {
            $strings = $this->loadStrings($tag, 'ini');

            foreach (['DAY', 'HOUR', 'MINUTE', 'SECOND'] as $unit) {
                foreach (['', '_1'] as $suffix) {
                    $key = static::PREFIX . '_TRANSLATE_' . $unit . $suffix;

                    $this->assertSame(1, substr_count($strings[$key] ?? '', '%s'), $tag . ' ' . $key);
                }
            }
        }
    }

    /**
     * The date and time format strings, without their labels
     *
     * @param string $tag
     *
     * @return string[]
     */
    protected function getFormats(string $tag): array
    {
        $formats = array_filter(
            $this->loadStrings($tag, 'ini'),
            function (string $value, string $key): bool {
                return preg_match('/_(DATE|TIME)_FORMAT_[A-Z0-9_]+$/', $key)
                    && preg_match('/_(LABEL|DESC|NONE)$/', $key) == false;
            },
            ARRAY_FILTER_USE_BOTH
        );

        $this->assertNotEmpty($formats, $tag);

        return $formats;
    }

    /**
     * @return string[]
     */
    protected function getFiles(): array
    {
        return glob(Paths::root() . '/src/language/*/*.ini');
    }

    /**
     * @return string[]
     */
    protected function getLanguages(): array
    {
        return array_map('basename', glob(Paths::root() . '/src/language/*', GLOB_ONLYDIR));
    }

    /**
     * @return string[]
     */
    protected function getSourceFiles(): array
    {
        $files = glob(Paths::root() . '/src/{*.php,tmpl/*.php}', GLOB_BRACE);

        $library = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator(Paths::root() . '/src/library', \FilesystemIterator::SKIP_DOTS)
        );
        foreach ($library as $file) {
            $files[] = $file->getPathname();
        }

        return $files;
    }

    /**
     * @param string $tag
     * @param string $type ini or sys.ini
     *
     * @return string[]
     */
    protected function loadStrings(string $tag, string $type): array
    {
        return $this->parse(sprintf('%1$s/src/language/%2$s/%2$s.mod_ostimer.%3$s', Paths::root(), $tag, $type));
    }

    /**
     * @param string $file
     *
     * @return string[]
     */
    protected function parse(string $file): array
    {
        return parse_ini_file($file, false, INI_SCANNER_RAW);
    }
}
