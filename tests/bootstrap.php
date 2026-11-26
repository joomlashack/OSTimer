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

// phpcs:disable PSR1.Files.SideEffects

use Tests\Support\Paths;

require_once __DIR__ . '/Support/Paths.php';

$joomla = Paths::joomla();
$site   = Paths::output() . '/site';

// Extension and Joomla files exit unless loaded from within Joomla
define('_JEXEC', 1);
define('JDEBUG', false);
define('JPATH_PLATFORM', $joomla . '/libraries');
define('JPATH_LIBRARIES', $joomla . '/libraries');

define('JPATH_ROOT', $site);
define('JPATH_BASE', JPATH_ROOT);
define('JPATH_SITE', JPATH_ROOT);
define('JPATH_ADMINISTRATOR', JPATH_ROOT . '/administrator');
define('JPATH_PLUGINS', JPATH_ROOT . '/plugins');
define('JPATH_THEMES', JPATH_ROOT . '/templates');
define('JPATH_CACHE', Paths::output() . '/cache');

/*
 * A site folder with the module installed, the way the framework and Joomla look
 * for it: the manifest in modules/mod_ostimer, layouts in its tmpl folder, and
 * the framework library that src/include.php loads.
 */
if (is_dir($site . '/modules') == false) {
    mkdir($site . '/modules', 0777, true);
}
if (is_link($site . '/modules/mod_ostimer') == false) {
    symlink(Paths::root() . '/src', $site . '/modules/mod_ostimer');
}
if (is_dir($site . '/libraries/allediaframework') == false) {
    mkdir($site . '/libraries/allediaframework', 0777, true);
}
/*
 * The framework's real include.php also loads its own vendor packages, which
 * would clash with the test tools. Its classes are autoloaded below instead.
 */
file_put_contents(
    $site . '/libraries/allediaframework/include.php',
    "<?php\n\ndefined('ALLEDIA_FRAMEWORK_LOADED') || define('ALLEDIA_FRAMEWORK_LOADED', 1);\n\nreturn true;\n"
);

/*
 * The module extends Joomla classes, so they load from a Joomla checkout. Joomla's
 * own composer autoloader would also bring in its copy of PHPUnit, which Codeception
 * runs on, so only the Joomla namespaces are registered, after the test autoloader.
 */
$joomlaNamespaces = array_filter(
    require $joomla . '/libraries/vendor/composer/autoload_psr4.php',
    function (string $namespace): bool {
        return strpos($namespace, 'Joomla\\') === 0;
    },
    ARRAY_FILTER_USE_KEY
);
$joomlaNamespaces += ['Joomla\\CMS\\' => [$joomla . '/libraries/src']];

spl_autoload_register(function (string $class) use ($joomlaNamespaces) {
    foreach ($joomlaNamespaces as $namespace => $paths) {
        if (strpos($class, $namespace) === 0) {
            $file = str_replace('\\', '/', substr($class, strlen($namespace))) . '.php';
            foreach ($paths as $path) {
                if (is_file($path . '/' . $file)) {
                    require_once $path . '/' . $file;

                    return;
                }
            }
        }
    }
});

/*
 * Before Joomla 6, StringHelper calls the utf8_* functions that joomla/string loads
 * through composer's files autoload. Only those files are loaded, for the same
 * reason as above.
 */
$joomlaFiles = is_file($joomla . '/libraries/vendor/composer/autoload_files.php')
    ? require $joomla . '/libraries/vendor/composer/autoload_files.php'
    : [];
foreach ($joomlaFiles as $file) {
    if (strpos(str_replace('\\', '/', $file), '/joomla/string/') !== false) {
        require_once $file;
    }
}

// ShackFramework, which the package installs as a library
$framework = Paths::framework() . '/src/Framework/';
spl_autoload_register(function (string $class) use ($framework) {
    if (strpos($class, 'Alledia\\Framework\\') === 0) {
        $file = $framework . str_replace('\\', '/', substr($class, strlen('Alledia\\Framework\\'))) . '.php';
        if (is_file($file)) {
            require_once $file;
        }
    }
});

if (Paths::joomlaVersion() < 4) {
    /*
     * Joomla 3's database layer is the legacy JDatabase* classes and its helpers use
     * JFactory and JPath. Those, and the aliases between the J* names and
     * Joomla\CMS, come from Joomla's own loader, set up the way
     * libraries/import.legacy.php and libraries/cms.php do.
     */
    require_once JPATH_PLATFORM . '/loader.php';

    JLoader::setup();
    JLoader::registerPrefix('J', JPATH_PLATFORM . '/legacy');
    JLoader::registerPrefix('J', JPATH_PLATFORM . '/cms', false, true);

    require_once JPATH_PLATFORM . '/classmap.php';
} elseif (Paths::joomlaVersion() == 4) {
    /*
     * Joomla 4 always loads its J* class aliases, the way libraries/bootstrap.php
     * does. Its HTMLHelper finds HTMLHelper::link() and the other built-in helpers
     * through the JHtml alias. Joomla 5 and later moved the aliases to a plugin.
     */
    require_once JPATH_PLATFORM . '/loader.php';

    JLoader::setup();

    require_once JPATH_PLATFORM . '/classmap.php';
}

// Registers the module's library autoloader, the same as on a site
if ((require Paths::root() . '/src/include.php') == false) {
    fwrite(STDERR, "src/include.php failed to load the framework\n");
    exit(1);
}
