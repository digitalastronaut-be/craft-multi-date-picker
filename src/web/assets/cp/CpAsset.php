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

namespace digitalastronaut\craftmultidatepicker\web\assets\cp;

use craft\web\AssetBundle;
use craft\web\assets\cp\CpAsset as CraftCpAsset;

/**
 * Class CpAsset
 *
 * Plain (unbundled) CP asset bundle for the field's chips + add-date HUD —
 * the JS is small vanilla Garnish code with no build step needed.
 *
 * @author      Digitalastronaut
 * @package     MultiDatePicker
 * @since       v0.1.0-beta
 */
class CpAsset extends AssetBundle
{
    /**
     * @return void
     */
    public function init(): void
    {
        $this->sourcePath = __DIR__ . '/dist';
        $this->depends = [CraftCpAsset::class];
        $this->js = ['MultiDatePickerInput.js'];
        $this->css = ['multi-date-picker.css'];

        parent::init();
    }
}
