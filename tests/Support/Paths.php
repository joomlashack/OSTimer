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

/**
 * Finds the external checkouts the tests and PHPStan need. Each one is looked up
 * in an environment variable, then in build.properties, then in ShackBuilder's
 * global.properties, the same as the build.
 */
class Paths
{
    /**
     * @var ?string[]
     */
    protected static ?array $properties = null;

    /**
     * @return string
     */
    public static function root(): string
    {
        return dirname(__DIR__, 2);
    }

    /**
     * @return string
     */
    public static function output(): string
    {
        return static::root() . '/tests/_output';
    }

    /**
     * @return string
     */
    public static function framework(): string
    {
        return static::find(
            'SHACKFRAMEWORK_PATH',
            'project.ShackFramework.path',
            '/src/include.php',
            'ShackFramework'
        );
    }

    /**
     * Supplies library/Installer and views to the package
     *
     * @return string
     */
    public static function installer(): string
    {
        return static::find(
            'SHACKINSTALLER_PATH',
            'project.ShackInstaller.path',
            '/src/library/Installer',
            'ShackInstaller'
        );
    }

    /**
     * Supplies form/fields/customfooter.php and media/images to the package
     *
     * @return string
     */
    public static function defaultFiles(): string
    {
        return static::find(
            'SHACKDEFAULTFILES_PATH',
            'project.ShackDefaultFiles.path',
            '/src',
            'ShackDefaultFiles'
        );
    }

    /**
     * @return string
     */
    public static function joomla(): string
    {
        return static::find(
            'JOOMLA_PATH',
            'project.Joomla.path',
            '/libraries/src/Factory.php',
            'Joomla'
        );
    }

    /**
     * The major version of the Joomla checkout, read without loading Joomla
     *
     * @return int
     */
    public static function joomlaVersion(): int
    {
        $version = file_get_contents(static::joomla() . '/libraries/src/Version.php');

        return preg_match('/MAJOR_VERSION\s*=\s*(\d+)/', $version, $match) ? (int)$match[1] : 0;
    }

    /**
     * @param string $envName
     * @param string $property
     * @param string $check    Path inside the checkout that must exist
     * @param string $title
     *
     * @return string The checkout folder, without a trailing slash
     */
    protected static function find(string $envName, string $property, string $check, string $title): string
    {
        $path = getenv($envName) ?: (static::getProperties()[$property] ?? '');
        $path = rtrim($path, '/');

        if ($path === '' || file_exists($path . $check) == false) {
            fwrite(
                STDERR,
                sprintf(
                    "%s not found at %s\nSet %s or %s in build.properties\n",
                    $title,
                    $path . $check,
                    $envName,
                    $property
                )
            );
            exit(1);
        }

        return $path;
    }

    /**
     * @return string[]
     */
    protected static function getProperties(): array
    {
        if (static::$properties === null) {
            static::$properties = static::parse(static::root() . '/build.properties');

            if (isset(static::$properties['builder.path'])) {
                static::$properties += static::parse(
                    rtrim(static::$properties['builder.path'], '/') . '/global.properties'
                );
            }
        }

        return static::$properties;
    }

    /**
     * @param string $file
     *
     * @return string[]
     */
    protected static function parse(string $file): array
    {
        if (is_file($file)) {
            return parse_ini_file($file, false, INI_SCANNER_RAW) ?: [];
        }

        return [];
    }
}
