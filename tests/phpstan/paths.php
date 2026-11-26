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

use Tests\Support\Paths;

require_once __DIR__ . '/../Support/Paths.php';

/*
 * The external checkouts the source needs for class discovery, found the same
 * way as for the unit tests
 */
$joomla = Paths::joomla();

$scanFiles = [
    Paths::joomlaVersion() < 4 ? __DIR__ . '/stubs-j3.php' : __DIR__ . '/stubs.php',
];

return [
    'parameters' => [
        'scanDirectories' => array_values(array_filter(
            [
                Paths::framework() . '/src/Framework',
                Paths::installer() . '/src/library',
                $joomla . '/libraries/src',
                $joomla . '/libraries/vendor',
                // Joomla 3 only
                $joomla . '/libraries/joomla',
                $joomla . '/libraries/legacy',
            ],
            'is_dir'
        )),
        'scanFiles'       => $scanFiles,
    ],
];
