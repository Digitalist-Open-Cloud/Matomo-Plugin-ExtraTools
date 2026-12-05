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

namespace Piwik\Plugins\ExtraTools;

use Piwik\Config;
use Piwik\CronArchive;
use Piwik\Metrics\Formatter;
use Piwik\Option;
use Piwik\Piwik;
use Piwik\Plugin\ControllerAdmin;
use Piwik\Plugin\Manager;
use Piwik\Plugins\ExtraTools\Lib\Accounts;
use Piwik\Plugins\ExtraTools\Lib\Archivers;
use Piwik\Plugins\ExtraTools\Lib\DatabaseQueries;
use Piwik\Plugins\ExtraTools\Lib\PerformanceCheck;
use Piwik\Plugins\ExtraTools\Lib\PhpCache;
use Piwik\Plugins\ExtraTools\Lib\RedisCache;
use Piwik\Plugins\ExtraTools\Lib\SiteActivity;
use Piwik\Site;

/**
 *
 */
class Controller extends ControllerAdmin
{
    private const MAX_INVALIDATIONS_SHOWN = 500;
    private const MAX_GROUPS_SHOWN = 10;
    private const MAX_ROWS_SHOWN = 200;

    public function index()
    {
        Piwik::checkUserHasSomeViewAccess();

        $pages = ['Documentation' => 'docs'];
        if (Piwik::hasUserSuperUserAccess()) {
            $pages += [
                'PhpInfo' => 'phpinfo',
                'Invalidations' => 'invalidatedarchives',
                'RedisCache' => 'rediscache',
                'PhpCache' => 'phpcache',
                'Performance' => 'performance',
                'DatabaseQueries' => 'databasequeries',
                'Websites' => 'websites',
                'Accounts' => 'accounts',
            ];
        }

        return $this->renderTemplate('index', ['pages' => $pages]);
    }
    public function docs()
    {
        Piwik::checkUserHasSomeViewAccess();
        $info = "ExtraTools Docs";
        return $this->renderTemplate('docs', array(
            'info' => $info
        ));
    }


    public function phpinfo()
    {
        Piwik::checkUserHasSuperUserAccess();
        $api = new API();
        // Get phpinfo
        $info = $api->getPhpInfo();
        return $this->renderTemplate('phpinfo', array(
            'info' => $info
        ));
    }
    public function invalidatedarchives()
    {
        // The list covers every website.
        Piwik::checkUserHasSuperUserAccess();
        $result = [];
        $list = new Archivers();
        foreach ($list->getAllInvalidations(self::MAX_INVALIDATIONS_SHOWN) as $out) {
            $out['name'] = $list->getLabel($out['name']);
            $out['period'] = array_flip(Piwik::$idPeriods)[$out['period']] ?? $out['period'];

            $result[] = $out;
        }

        $summary = $list->getSummary();
        $periods = array_flip(Piwik::$idPeriods);
        $finished = (int) Option::get(CronArchive::OPTION_ARCHIVING_FINISHED_TS);
        $recoveryTimeout = (int) Config::getInstance()->General['archive_failure_recovery_timeout'];

        return $this->renderTemplate('invalidatedarchives', array(
            'archivers' => $result,
            'total' => $summary['total'],
            'totalPretty' => (new Formatter())->getPrettyNumber($summary['total']),
            'oldest' => $this->ago($summary['oldest']),
            'inProgress' => $summary['in_progress'],
            'longestRunning' => $this->ago($summary['oldest_started']),
            'isStuck' => $summary['oldest_started'] && time() - strtotime($summary['oldest_started'] . ' UTC') > $recoveryTimeout,
            'lastArchiving' => $finished ? $this->duration(time() - $finished) : '',
            'groups' => [
                'ExtraTools_InvalidationsBySite' => $this->shares(
                    $list->getCountsBy('idsite', self::MAX_GROUPS_SHOWN),
                    fn ($idSite) => $this->getSiteName((int) $idSite)
                ),
                'ExtraTools_InvalidationsByPeriod' => $this->shares(
                    $list->getCountsBy('period', self::MAX_GROUPS_SHOWN),
                    fn ($period) => $periods[$period] ?? $period
                ),
                'ExtraTools_InvalidationsBySegment' => $this->shares(
                    $list->getCountsBy('name', self::MAX_GROUPS_SHOWN),
                    fn ($name) => $list->getLabel($name)
                ),
            ],
        ));
    }

    public function phpcache()
    {
        Piwik::checkUserHasSuperUserAccess();

        return $this->renderTemplate('phpcache', ['cache' => $this->prettify((new PhpCache())->getStatus())]);
    }

    public function performance()
    {
        Piwik::checkUserHasSuperUserAccess();

        return $this->renderTemplate('performance', ['checks' => (new PerformanceCheck())->getChecks()]);
    }

    public function databasequeries()
    {
        // The queries hold data of every website.
        Piwik::checkUserHasSuperUserAccess();

        $database = (new DatabaseQueries())->getStatus();
        $database['longest_pretty'] = $this->duration($database['longest']);
        foreach ($database['queries'] as &$query) {
            $query['seconds_pretty'] = $this->duration($query['seconds']);
            $query['share'] = $database['longest'] ? $query['seconds'] / $database['longest'] * 100 : 0;
        }

        return $this->renderTemplate('databasequeries', ['database' => $database]);
    }

    public function websites()
    {
        Piwik::checkUserHasSuperUserAccess();

        $websites = (new SiteActivity())->getStatus();
        foreach ($websites['waiting'] as &$site) {
            $site['ago'] = $this->duration($site['seconds']);
        }

        return $this->renderTemplate('websites', [
            'websites' => $websites,
            'silentAfterDays' => SiteActivity::SILENT_AFTER_DAYS,
            'maxShown' => self::MAX_ROWS_SHOWN,
        ]);
    }

    public function accounts()
    {
        Piwik::checkUserHasSuperUserAccess();

        $accounts = (new Accounts())->getStatus();
        foreach (['super_users' => 'last_seen', 'inactive' => 'last_seen', 'tokens_to_review' => 'last_used'] as $list => $time) {
            foreach ($accounts[$list] as &$row) {
                $row['ago'] = $this->ago($row[$time]);
            }
            unset($row);
        }

        return $this->renderTemplate('accounts', [
            'accounts' => $accounts,
            'hasTwoFactor' => Manager::getInstance()->isPluginActivated('TwoFactorAuth'),
            'inactiveAfterDays' => Accounts::INACTIVE_AFTER_DAYS,
            'maxShown' => self::MAX_ROWS_SHOWN,
        ]);
    }

    public function rediscache()
    {
        Piwik::checkUserHasSuperUserAccess();

        $view = ['isUsed' => RedisCache::isUsed(), 'error' => '', 'cache' => null];
        if ($view['isUsed']) {
            try {
                $cache = (new RedisCache())->getStatus();
                $formatter = new Formatter();
                foreach (['hits', 'misses', 'keys', 'expired_keys', 'evicted_keys', 'clients', 'commands_per_second'] as $count) {
                    $cache[$count . '_pretty'] = $formatter->getPrettyNumber($cache[$count]);
                }
                $cache['used_memory_pretty'] = $formatter->getPrettySizeFromBytes($cache['used_memory']);
                $cache['max_memory_pretty'] = $formatter->getPrettySizeFromBytes($cache['max_memory']);
                $cache['uptime_pretty'] = $formatter->getPrettyTimeFromSeconds($cache['uptime'], true);
                $view['cache'] = $cache;
            } catch (\Throwable $e) {
                $view['error'] = $e->getMessage();
            }
        }

        return $this->renderTemplate('rediscache', $view);
    }

    private function duration(int $seconds): string
    {
        return (new Formatter())->getPrettyTimeFromSeconds($seconds, true, true);
    }

    /**
     * @return string how long ago a UTC time was, or nothing if there is no time
     */
    private function ago(?string $time): string
    {
        return $time ? $this->duration(max(0, time() - strtotime($time . ' UTC'))) : '';
    }

    private function getSiteName(int $idSite): string
    {
        try {
            return Site::getNameFor($idSite) . " ($idSite)";
        } catch (\Exception $e) {
            // The website was deleted.
            return (string) $idSite;
        }
    }

    /**
     * @param array[] $counts as Archivers::getCountsBy() returns them
     * @return array[] with a label, the count, its share of the largest count in percent, and the age of the oldest
     */
    private function shares(array $counts, callable $label): array
    {
        $formatter = new Formatter();
        $largest = max(array_column($counts, 'count') ?: [1]);

        return array_map(fn ($row) => [
            'label' => $label($row['value']),
            'count' => $formatter->getPrettyNumber($row['count']),
            'share' => $row['count'] / $largest * 100,
            'oldest' => $this->ago($row['oldest']),
        ], $counts);
    }

    /**
     * Adds what a template shows for the numbers of a cache: a "_pretty" size for memory, a
     * "_percent" for a rate, "uptime_pretty" for a start time, and a "_pretty" number otherwise.
     */
    private function prettify(array $data): array
    {
        $formatter = new Formatter();
        foreach ($data as $key => $value) {
            if (is_array($value)) {
                $data[$key] = $this->prettify($value);
            } elseif (substr($key, -5) === '_rate') {
                $data[$key . '_percent'] = $value === null ? 0 : round($value * 100, 1);
            } elseif ($key === 'start_time') {
                $data['uptime_pretty'] = $this->duration(max(0, time() - $value));
            } elseif (substr($key, -7) === '_memory') {
                $data[$key . '_pretty'] = $formatter->getPrettySizeFromBytes($value);
            } elseif (is_int($value)) {
                $data[$key . '_pretty'] = $formatter->getPrettyNumber($value);
            }
        }

        return $data;
    }
}
