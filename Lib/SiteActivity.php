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

use Piwik\Common;
use Piwik\Db;

class SiteActivity
{
    private const DAY = 86400;
    public const SILENT_AFTER_DAYS = 7;

    public function getStatus(): array
    {
        $sites = Db::fetchAll('SELECT idsite, name, main_url FROM ' . Common::prefixTable('site') . ' ORDER BY idsite');
        $lastVisits = Db::fetchAll(
            'SELECT idsite, MAX(visit_last_action_time) AS last_visit FROM ' . Common::prefixTable('log_visit') . ' GROUP BY idsite'
        );

        return self::summarize($sites, array_column($lastVisits, 'last_visit', 'idsite'), time());
    }

    /**
     * Sorts the websites by how long ago their last visit was: within a day, within the days after
     * which a website counts as silent, longer ago, or no visit in the raw data at all.
     *
     * @param array[] $sites with idsite, name and main_url
     * @param array<int, string> $lastVisits UTC time of the last visit, by website
     */
    public static function summarize(array $sites, array $lastVisits, int $now): array
    {
        $result = ['total' => count($sites), 'active' => 0, 'quiet' => 0, 'silent' => 0, 'no_data' => 0, 'waiting' => [], 'without_data' => []];
        foreach ($sites as $site) {
            if (empty($lastVisits[$site['idsite']])) {
                $result['no_data']++;
                $result['without_data'][] = $site;
                continue;
            }

            $seconds = max(0, $now - strtotime($lastVisits[$site['idsite']] . ' UTC'));
            if ($seconds <= self::DAY) {
                $result['active']++;
                continue;
            }

            $isSilent = $seconds > self::SILENT_AFTER_DAYS * self::DAY;
            $result[$isSilent ? 'silent' : 'quiet']++;
            $result['waiting'][] = $site + ['last_visit' => $lastVisits[$site['idsite']], 'seconds' => $seconds, 'is_silent' => $isSilent];
        }
        usort($result['waiting'], fn ($a, $b) => $b['seconds'] <=> $a['seconds']);

        return $result;
    }
}
