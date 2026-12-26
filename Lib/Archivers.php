<?php

/**
 * The Extra Tools plugin for Matomo.
 *
 * Copyright (C) Digitalist Open Cloud <cloud@digitalist.com>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program.  If not, see <https://www.gnu.org/licenses/>.
 */

namespace Piwik\Plugins\ExtraTools\Lib;

use Piwik\Archive\ArchiveInvalidator;
use Piwik\Common;
use Piwik\Db;

class Archivers
{
    private static $rawPrefix = 'archive_invalidations';

    /** @var array<string, string|false> */
    private $segmentNames = [];

    protected function getTable()
    {
        return Common::prefixTable(self::$rawPrefix);
    }

    /**
     * Tells what an invalidation is for, from its name: "done", followed by the hash of a
     * segment if it is for one, and by "." and a plugin if it is for one plugin only.
     *
     * @return string eg, "All visits", "Returning visitors" or "Returning visitors (Goals)"
     */
    public function getLabel(string $name): string
    {
        if (!preg_match('/^done([0-9a-f]{32})?(?:\.(.+))?$/', $name, $parts)) {
            return $name;
        }

        $hash = $parts[1] ?? '';
        $label = 'All visits';
        if ($hash !== '') {
            // The segment may have been deleted since.
            $label = $this->getSegmentName($hash) ?: $hash;
        }

        return empty($parts[2]) ? $label : "$label ({$parts[2]})";
    }

    /**
     * @return string|false the name of the segment, or false if there is none with the hash
     */
    private function getSegmentName(string $hash)
    {
        if (!array_key_exists($hash, $this->segmentNames)) {
            try {
                $this->segmentNames[$hash] = Db::get()->fetchOne('SELECT `name` FROM ' . Common::prefixTable('segment') . ' WHERE `hash` = ?', [$hash]);
            } catch (\Exception $e) {
                $this->segmentNames[$hash] = false;
            }
        }

        return $this->segmentNames[$hash];
    }

    /**
     * @param int $limit the number of invalidations to return, oldest first; 0 for all of them
     * @return array[]
     */
    public function getAllInvalidations(int $limit = 0)
    {
        $sql = "SELECT * FROM " . $this->getTable() . " ORDER BY `ts_invalidated`";
        if ($limit > 0) {
            $sql .= " LIMIT $limit";
        }

        return Db::get()->fetchAll($sql);
    }

    public function countInvalidations(): int
    {
        return (int) Db::get()->fetchOne("SELECT COUNT(*) FROM " . $this->getTable());
    }

    /**
     * @return array{total: int, oldest: ?string, in_progress: int, oldest_started: ?string} times in UTC
     */
    public function getSummary(): array
    {
        $row = Db::get()->fetchRow(
            'SELECT COUNT(*) AS total, MIN(ts_invalidated) AS oldest, COALESCE(SUM(`status` = ?), 0) AS in_progress,
                    MIN(IF(`status` = ?, ts_started, NULL)) AS oldest_started
               FROM ' . $this->getTable(),
            [ArchiveInvalidator::INVALIDATION_STATUS_IN_PROGRESS, ArchiveInvalidator::INVALIDATION_STATUS_IN_PROGRESS]
        );

        return [
            'total' => (int) $row['total'],
            'oldest' => $row['oldest'],
            'in_progress' => (int) $row['in_progress'],
            'oldest_started' => $row['oldest_started'],
        ];
    }

    /**
     * Counts the invalidations for each value of a column, the most first.
     *
     * @param string $column idsite, period or name
     * @return array[] with value, count and oldest, the UTC time of the one that has waited longest
     */
    public function getCountsBy(string $column, int $limit): array
    {
        if (!in_array($column, ['idsite', 'period', 'name'], true)) {
            throw new \InvalidArgumentException("Invalidations cannot be counted by $column");
        }

        $rows = Db::get()->fetchAll(
            "SELECT `$column` AS value, COUNT(*) AS `count`, MIN(ts_invalidated) AS oldest FROM " . $this->getTable()
            . " GROUP BY `$column` ORDER BY `count` DESC, `$column` LIMIT " . $limit
        );

        return array_map(fn ($row) => ['count' => (int) $row['count']] + $row, $rows);
    }
}
