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

use craft\events\RegisterComponentTypesEvent;
use craft\services\Fields;

use digitalastronaut\craftmultidatepicker\fields\MultiDatePicker as MultiDatePickerField;

use yii\base\Event;

/**
 * Class PluginTrait
 *
 * @author      Digitalastronaut
 * @package     MultiDatePicker
 * @since       v0.1.0-beta
 */
trait PluginTrait
{
    /**
     * @return void
     */
    protected function registerEvents(): void
    {
        $this->registerFieldTypes();
    }

    /**
     * @return void
     */
    protected function registerFieldTypes(): void
    {
        Event::on(
            Fields::class,
            Fields::EVENT_REGISTER_FIELD_TYPES,
            function(RegisterComponentTypesEvent $event) {
                $event->types[] = MultiDatePickerField::class;
            }
        );
    }
}
