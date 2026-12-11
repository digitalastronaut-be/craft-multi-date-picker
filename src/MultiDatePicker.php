<?php
/**
 * Multi Date Picker plugin for Craft CMS
 *
 * Adds a field type for picking multiple single dates and date ranges on a
 * single element field.
 *
 * @link      https://digitalastronaut.be
 * @copyright Copyright (c) 2026 Digitalastronaut
 */

namespace digitalastronaut\craftmultidatepicker;

use craft\base\Plugin;

/**
 * Class MultiDatePicker
 *
 * @method static MultiDatePicker getInstance()
 * @author      Digitalastronaut
 * @package     MultiDatePicker
 * @since       v0.1.0-beta
 */
class MultiDatePicker extends Plugin
{
    use PluginTrait;

    public string $schemaVersion = '1.0.0';

    /**
     * @return void
     */
    public function init(): void
    {
        parent::init();

        $this->registerEvents();
    }
}
