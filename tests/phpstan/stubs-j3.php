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

// phpcs:ignoreFile

/*
 * Joomla 3 names its own return types with the J* class aliases, which it only
 * creates at runtime, and has no Joomla\Database package for ShackInstaller's
 * \JDatabaseDriver|DatabaseDriver property. These stand in for them when
 * analysing against Joomla 3. PHPStan scans this file but never runs it.
 */

namespace {
    class JDocument extends Joomla\CMS\Document\Document
    {
    }

    class JLanguage extends Joomla\CMS\Language\Language
    {
    }
}

namespace Joomla\Database {
    abstract class DatabaseDriver extends \JDatabaseDriver
    {
    }
}
