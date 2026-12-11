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

use ArrayIterator;
use Countable;
use IteratorAggregate;
use JsonSerializable;

/**
 * Class MultiDateValue
 *
 * A Multi Date Picker field's normalized value: an ordered list of
 * {@see MultiDateEntry} single dates and date ranges.
 *
 * @author      Digitalastronaut
 * @package     MultiDatePicker
 * @since       v0.1.0-beta
 */
class MultiDateValue implements Countable, IteratorAggregate, JsonSerializable
{
    /**
     * @var MultiDateEntry[]
     */
    private array $entries;

    /**
     * @param MultiDateEntry[] $entries
     */
    public function __construct(array $entries = [])
    {
        $this->entries = $entries;
    }

    /**
     * @return MultiDateEntry[]
     */
    public function getEntries(): array
    {
        return $this->entries;
    }

    /**
     * @return bool
     */
    public function isEmpty(): bool
    {
        return $this->entries === [];
    }

    /**
     * @return int
     */
    public function count(): int
    {
        return count($this->entries);
    }

    /**
     * @return ArrayIterator
     */
    public function getIterator(): ArrayIterator
    {
        return new ArrayIterator($this->entries);
    }

    /**
     * @return array
     */
    public function jsonSerialize(): array
    {
        return array_map(fn(MultiDateEntry $entry) => $entry->toArray(), $this->entries);
    }
}
