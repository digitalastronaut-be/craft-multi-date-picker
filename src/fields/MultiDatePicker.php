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

namespace digitalastronaut\craftmultidatepicker\fields;

use Craft;
use craft\base\ElementInterface;
use craft\base\Field;
use craft\base\PreviewableFieldInterface;
use craft\gql\GqlEntityRegistry;
use craft\helpers\DateTimeHelper;
use craft\helpers\Json;
use craft\web\assets\timepicker\TimepickerAsset;

use DateTime;
use digitalastronaut\craftmultidatepicker\models\MultiDateEntry;
use digitalastronaut\craftmultidatepicker\models\MultiDateValue;

use digitalastronaut\craftmultidatepicker\web\assets\cp\CpAsset;
use GraphQL\Type\Definition\ObjectType;
use GraphQL\Type\Definition\Type;

use yii\db\Schema;

/**
 * Class MultiDatePicker
 *
 * A field type that lets editors pick any number of single dates and date
 * ranges on one field.
 *
 * @author      Digitalastronaut
 * @package     MultiDatePicker
 * @since       v0.1.0-beta
 */
class MultiDatePicker extends Field implements PreviewableFieldInterface
{
    /**
     * Only single dates are allowed — no ranges.
     */
    public const RANGES_DISALLOW = 'disallow';

    /**
     * Editors can add either single dates or ranges.
     */
    public const RANGES_ALLOW = 'allow';

    /**
     * Every entry must be a range — no single dates.
     */
    public const RANGES_REQUIRE = 'require';

    /**
     * @var string One of the self::RANGES_* constants.
     */
    public string $ranges = self::RANGES_ALLOW;

    /**
     * @var bool Whether each entry should capture a time in addition to the date.
     */
    public bool $includeTime = false;

    /**
     * @var DateTime|null The minimum selectable date.
     */
    public ?DateTime $minDate = null;

    /**
     * @var DateTime|null The maximum selectable date.
     */
    public ?DateTime $maxDate = null;

    /**
     * @var int|null The maximum number of entries (single dates + ranges) allowed, or null for no limit.
     */
    public ?int $maxEntries = null;

    /**
     * @param array $config
     */
    public function __construct($config = [])
    {
        // BC: `allowRanges` (bool) was replaced by `ranges` (self::RANGES_*)
        // so existing projects' already-saved settings don't crash on load.
        if (array_key_exists('allowRanges', $config)) {
            if (!isset($config['ranges'])) {
                $config['ranges'] = $config['allowRanges'] ? self::RANGES_ALLOW : self::RANGES_DISALLOW;
            }

            unset($config['allowRanges']);
        }

        foreach (['minDate', 'maxDate'] as $attribute) {
            if (!empty($config[$attribute]) && !$config[$attribute] instanceof DateTime) {
                $config[$attribute] = DateTimeHelper::toDateTime($config[$attribute], true) ?: null;
            }
        }

        parent::__construct($config);
    }

    /**
     * @return array
     */
    public function attributeLabels(): array
    {
        return array_merge(parent::attributeLabels(), [
            'ranges' => Craft::t('multi-date-picker', 'Ranges'),
            'includeTime' => Craft::t('multi-date-picker', 'Include time'),
            'minDate' => Craft::t('multi-date-picker', 'Minimum date'),
            'maxDate' => Craft::t('multi-date-picker', 'Maximum date'),
            'maxEntries' => Craft::t('multi-date-picker', 'Max entries'),
        ]);
    }

    /**
     * @return array
     */
    protected function defineRules(): array
    {
        $rules = parent::defineRules();
        $rules[] = [['ranges'], 'in', 'range' => [self::RANGES_DISALLOW, self::RANGES_ALLOW, self::RANGES_REQUIRE]];
        $rules[] = [['includeTime'], 'boolean'];
        $rules[] = [['maxEntries'], 'integer', 'min' => 1];
        $rules[] = [['maxDate'], 'validateMaxDateAfterMinDate'];

        return $rules;
    }

    /**
     * @param string $attribute
     * @return void
     */
    public function validateMaxDateAfterMinDate(string $attribute): void
    {
        if ($this->minDate && $this->maxDate && $this->maxDate < $this->minDate) {
            $this->addError($attribute, Craft::t('multi-date-picker', '“Maximum date” must be on or after “Minimum date”.'));
        }
    }

    /**
     * @return string|null
     */
    public function getSettingsHtml(): ?string
    {
        return Craft::$app->getView()->renderTemplate('multi-date-picker/_settings.twig', [
            'field' => $this,
        ]);
    }

    /**
     * @return string
     */
    public static function displayName(): string
    {
        return Craft::t('multi-date-picker', 'Multi Date Picker');
    }

    /**
     * @return string
     */
    public static function icon(): string
    {
        return 'calendar';
    }

    /**
     * @return string
     */
    public static function phpType(): string
    {
        return sprintf('\\%s|null', MultiDateValue::class);
    }

    /**
     * @return string
     */
    public static function dbType(): string
    {
        return Schema::TYPE_JSON;
    }

    /**
     * @param mixed $value
     * @param ElementInterface|null $element
     * @return MultiDateValue
     */
    public function normalizeValue(mixed $value, ?ElementInterface $element): mixed
    {
        if ($value instanceof MultiDateValue) {
            return $value;
        }

        if (is_string($value) && $value !== '') {
            $value = Json::decodeIfJson($value);
        }

        if (!is_array($value)) {
            return new MultiDateValue();
        }

        $entries = [];

        foreach ($value as $entryConfig) {
            if (is_array($entryConfig)) {
                $entries[] = new MultiDateEntry($entryConfig + ['includeTime' => $this->includeTime]);
            }
        }

        return new MultiDateValue($entries);
    }

    /**
     * @param mixed $value
     * @param ElementInterface|null $element
     * @return mixed
     */
    public function serializeValue(mixed $value, ?ElementInterface $element): mixed
    {
        if (!$value instanceof MultiDateValue) {
            return parent::serializeValue($value, $element);
        }

        return $value->jsonSerialize();
    }

    /**
     * @param mixed $value
     * @param ElementInterface $element
     * @return bool
     */
    public function isValueEmpty(mixed $value, ElementInterface $element): bool
    {
        return !$value instanceof MultiDateValue || $value->isEmpty();
    }

    /**
     * @return array
     */
    public function getElementValidationRules(): array
    {
        return ['validateEntries'];
    }

    /**
     * @param ElementInterface $element
     * @return void
     */
    public function validateEntries(ElementInterface $element): void
    {
        $value = $element->getFieldValue($this->handle);

        if (!$value instanceof MultiDateValue) {
            return;
        }

        if ($this->maxEntries !== null && count($value) > $this->maxEntries) {
            $element->addError($this->handle, Craft::t('multi-date-picker', 'Cannot have more than {max, plural, =1{one date} other{# dates}}.', [
                'max' => $this->maxEntries,
            ]));
        }

        $formatter = Craft::$app->getFormatter();

        foreach ($value->getEntries() as $entry) {
            if ($this->ranges === self::RANGES_DISALLOW && $entry->isRange()) {
                $element->addError($this->handle, Craft::t('multi-date-picker', 'Date ranges aren’t allowed for this field.'));
            }

            if ($this->ranges === self::RANGES_REQUIRE && !$entry->isRange()) {
                $element->addError($this->handle, Craft::t('multi-date-picker', 'Only date ranges are allowed for this field.'));
            }

            foreach ($entry->getDatesForBoundsCheck() as $date) {
                if ($this->minDate && $date < $this->minDate) {
                    $element->addError($this->handle, Craft::t('multi-date-picker', 'Dates can’t be before {date}.', [
                        'date' => $formatter->asDate($this->minDate, 'short'),
                    ]));
                }

                if ($this->maxDate && $date > $this->maxDate) {
                    $element->addError($this->handle, Craft::t('multi-date-picker', 'Dates can’t be after {date}.', [
                        'date' => $formatter->asDate($this->maxDate, 'short'),
                    ]));
                }
            }

            if (!$entry->validate()) {
                foreach ($entry->getFirstErrors() as $error) {
                    $element->addError($this->handle, $error);
                }
            }
        }
    }

    /**
     * @param mixed $value
     * @param ElementInterface|null $element
     * @param bool $inline
     * @return string
     */
    protected function inputHtml(mixed $value, ?ElementInterface $element, bool $inline): string
    {
        if (!$value instanceof MultiDateValue) {
            $value = $this->normalizeValue($value, $element);
        }

        $view = Craft::$app->getView();
        $view->registerAssetBundle(CpAsset::class);

        if ($this->includeTime) {
            $view->registerAssetBundle(TimepickerAsset::class);
        }

        // Craft::t()/|t() cover the server-rendered chips, but the "add
        // date" HUD and its labels are built client-side by
        // MultiDatePickerInput.js, which calls Craft.t() — that only
        // resolves to a translation if the strings are explicitly exposed
        // to JS first.
        $view->registerTranslations('multi-date-picker', [
            'This is a date range',
            'Date',
            'Start date',
            'End date',
            'Time',
            'Add',
            'Remove',
            'Date is required.',
            '“End” must be on or after “Start”.',
        ]);

        return $view->renderTemplate('multi-date-picker/_input.twig', [
            'id' => $this->getInputId(),
            'name' => $this->handle,
            'value' => $value,
            'field' => $this,
        ]);
    }

    /**
     * @param mixed $value
     * @param ElementInterface $element
     * @return string
     */
    public function getPreviewHtml(mixed $value, ElementInterface $element): string
    {
        if (!$value instanceof MultiDateValue || $value->isEmpty()) {
            return '';
        }

        $labels = array_map(fn(MultiDateEntry $entry) => $entry->label(), $value->getEntries());

        return implode(', ', $labels);
    }

    /**
     * @param mixed $value
     * @param ElementInterface|null $element
     * @return string
     */
    public function previewPlaceholderHtml(mixed $value, ?ElementInterface $element): string
    {
        return $this->getPreviewHtml(
            $value instanceof MultiDateValue && !$value->isEmpty() ? $value : new MultiDateValue([new MultiDateEntry(['date' => 'now', 'includeTime' => $this->includeTime])]),
            $element ?? new \craft\elements\Entry(),
        );
    }

    /**
     * @return Type|array
     */
    public function getContentGqlType(): Type|array
    {
        $typeName = 'MultiDatePickerEntry';

        $entryType = GqlEntityRegistry::getOrCreate($typeName, fn(): ObjectType => new ObjectType([
            'name' => $typeName,
            'fields' => [
                'type' => Type::string(),
                'date' => Type::string(),
                'start' => Type::string(),
                'end' => Type::string(),
            ],
        ]));

        return Type::listOf($entryType);
    }
}
