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

namespace digitalastronaut\craftmultidatepicker\models;

use Craft;
use craft\base\Model;
use craft\helpers\DateTimeHelper;

use DateTime;

/**
 * Class MultiDateEntry
 *
 * One entry in a Multi Date Picker field's value: either a single date, or a
 * date range with a start and end.
 *
 * @author      Digitalastronaut
 * @package     MultiDatePicker
 * @since       v0.1.0-beta
 */
class MultiDateEntry extends Model
{
    public const TYPE_SINGLE = 'single';
    public const TYPE_RANGE = 'range';

    public string $type = self::TYPE_SINGLE;
    public ?DateTime $date = null;
    public ?DateTime $start = null;
    public ?DateTime $end = null;

    /**
     * @var bool Whether the field this entry belongs to has its "Include time"
     * setting on. Set by the field class, not user input — controls label()
     * and toArray()'s formatting/storage granularity, not validated as a
     * regular attribute.
     */
    public bool $includeTime = false;

    /**
     * @param array $config
     */
    public function __construct($config = [])
    {
        foreach (['date', 'start', 'end'] as $attribute) {
            if (!empty($config[$attribute]) && !$config[$attribute] instanceof DateTime) {
                // Our own JS posts bare "Y-m-d"/"Y-m-d H:i" strings with no
                // timezone, so without assumeSystemTimeZone, toDateTime()
                // treats them as UTC — shifting the displayed time by the
                // site's UTC offset once "Include time" is on.
                $config[$attribute] = DateTimeHelper::toDateTime($config[$attribute], true) ?: null;
            }
        }

        parent::__construct($config);
    }

    /**
     * @return bool
     */
    public function isRange(): bool
    {
        return $this->type === self::TYPE_RANGE;
    }

    /**
     * The date(s) this entry should be checked against for min/max date
     * bounds — both ends of a range, or the single date.
     *
     * @return DateTime[]
     */
    public function getDatesForBoundsCheck(): array
    {
        return $this->isRange() ? array_filter([$this->start, $this->end]) : array_filter([$this->date]);
    }

    /**
     * @return array
     */
    protected function defineRules(): array
    {
        return [
            [['type'], 'in', 'range' => [self::TYPE_SINGLE, self::TYPE_RANGE]],
            [['date'], 'required', 'when' => fn(self $model) => !$model->isRange()],
            [['start', 'end'], 'required', 'when' => fn(self $model) => $model->isRange()],
            [['end'], 'validateEndIsAfterStart'],
        ];
    }

    /**
     * @param string $attribute
     * @return void
     */
    public function validateEndIsAfterStart(string $attribute): void
    {
        if ($this->isRange() && $this->start && $this->end && $this->end < $this->start) {
            $this->addError($attribute, Craft::t('multi-date-picker', '“End” must be on or after “Start”.'));
        }
    }

    /**
     * @return string
     */
    public function label(): string
    {
        if ($this->isRange()) {
            $label = sprintf('%s – %s', $this->formatOne($this->start), $this->formatOne($this->end));
            $duration = $this->durationLabel();

            return $duration !== '' ? sprintf('%s (%s)', $label, $duration) : $label;
        }

        return $this->formatOne($this->date);
    }

    /**
     * @param DateTime|null $date
     * @return string
     */
    private function formatOne(?DateTime $date): string
    {
        $formatter = Craft::$app->getFormatter();

        return $this->includeTime ? $formatter->asDatetime($date, 'short') : $formatter->asDate($date, 'short');
    }

    /**
     * A short duration suffix for a range entry ("2d", "1h", "2m") — the
     * single largest whole unit the range spans. Date-only ranges (no time)
     * count both the start and end day, since "10 – 11 Jan" reads as a
     * 2-day range, not a 1-day one; time-bearing ranges use the exact
     * elapsed interval instead.
     *
     * @return string
     */
    private function durationLabel(): string
    {
        if ($this->start === null || $this->end === null) {
            return '';
        }

        $interval = $this->start->diff($this->end);

        if (!$this->includeTime) {
            return sprintf('%dd', $interval->days + 1);
        }

        if ($interval->days > 0) {
            return sprintf('%dd', $interval->days);
        }

        if ($interval->h > 0) {
            return sprintf('%dh', $interval->h);
        }

        return sprintf('%dm', max($interval->i, 1));
    }

    /**
     * @return string
     */
    private function storageFormat(): string
    {
        return $this->includeTime ? 'Y-m-d H:i' : 'Y-m-d';
    }

    /**
     * @return array
     */
    public function toArray(array $fields = [], array $expand = [], $recursive = true): array
    {
        $format = $this->storageFormat();

        return $this->isRange()
            ? [
                'type' => self::TYPE_RANGE,
                'start' => $this->start?->format($format),
                'end' => $this->end?->format($format),
            ]
            : [
                'type' => self::TYPE_SINGLE,
                'date' => $this->date?->format($format),
            ];
    }
}
