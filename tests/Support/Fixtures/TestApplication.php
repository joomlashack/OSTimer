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

namespace Tests\Support\Fixtures;

use Joomla\CMS\Language\Language;
use Joomla\Input\Input;

/**
 * Stands in for the site application. It has only the methods the module, the
 * framework and Joomla's helpers call, which keeps it the same on every Joomla
 * version.
 */
class TestApplication
{
    /**
     * @var string[][]
     */
    public array $messages = [];

    /**
     * Global configuration
     *
     * @var array
     */
    public array $config = ['caching' => 0];

    /**
     * @var Language
     */
    protected Language $language;

    /**
     * @var Input
     */
    protected Input $input;

    /**
     * @var TestDocument
     */
    protected TestDocument $document;

    /**
     * @param Language     $language
     * @param TestDocument $document
     * @param array        $request The request variables
     */
    public function __construct(Language $language, TestDocument $document, array $request = [])
    {
        $this->language = $language;
        $this->document = $document;
        $this->input    = new Input($request);
    }

    /**
     * @return Language
     */
    public function getLanguage(): Language
    {
        return $this->language;
    }

    /**
     * Used by Alledia\Framework\Factory::getInput() when the application has it
     *
     * @return Input
     */
    public function getInput(): Input
    {
        return $this->input;
    }

    /**
     * @param array $request
     *
     * @return void
     */
    public function setRequest(array $request): void
    {
        $this->input = new Input($request);
    }

    /**
     * @return TestDocument
     */
    public function getDocument(): TestDocument
    {
        return $this->document;
    }

    /**
     * ModuleHelper::getLayoutPath() looks for overrides in the active template
     *
     * @param bool $params True for the template object, false for its name
     *
     * @return object|string
     */
    public function getTemplate(bool $params = false)
    {
        if ($params) {
            return (object)[
                'template'    => 'testtemplate',
                'parent'      => '',
                'inheritable' => false,
            ];
        }

        return 'testtemplate';
    }

    /**
     * @param string $name
     * @param mixed  $default
     *
     * @return mixed
     */
    public function get(string $name, $default = null)
    {
        return $this->config[$name] ?? $default;
    }

    /**
     * @param string $identifier
     *
     * @return bool
     */
    public function isClient(string $identifier): bool
    {
        return $identifier === 'site';
    }

    /**
     * @return string
     */
    public function getName(): string
    {
        return 'site';
    }

    /**
     * @param string $message
     * @param string $type
     *
     * @return void
     */
    public function enqueueMessage(string $message, string $type = 'message'): void
    {
        $this->messages[] = ['message' => $message, 'type' => $type];
    }
}
