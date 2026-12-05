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

use Piwik\ArchiveProcessor\Rules;
use Piwik\Common;
use Piwik\Config;
use Piwik\Db;
use Piwik\Development;
use Piwik\Url;

class PerformanceCheck
{
    public const OK = 'ok';
    public const NOTE = 'note';
    public const ATTENTION = 'attention';

    public function getChecks(): array
    {
        return self::evaluate($this->getFacts());
    }

    public function getFacts(): array
    {
        $config = Config::getInstance();
        $general = $config->General;
        $backend = (string) ($config->Cache['backend'] ?? '');

        return [
            'browser_archiving' => Rules::isBrowserTriggerEnabled(),
            'range_in_request' => !empty($general['archiving_range_force_on_browser_request']),
            'segments_enforced' => !empty($general['browser_archiving_disabled_enforce']),
            'realtime_segments' => (int) Db::fetchOne(
                'SELECT COUNT(*) FROM ' . Common::prefixTable('segment') . ' WHERE deleted = 0 AND auto_archive = 0'
            ),
            'config_cache' => !empty($GLOBALS['ENABLE_CONFIG_PHP_CACHE']),
            // The config cache is only written for a hostname that is one of the trusted hosts.
            'host_trusted' => in_array(
                Url::getHostSanitized(Url::getHost(false)),
                (array) ($general['trusted_hosts'] ?? []),
                true
            ),
            'cache_backends' => $backend === 'chained' ? (array) ($config->ChainedCache['backends'] ?? []) : [$backend],
            'opcache' => function_exists('opcache_get_status') && !empty(@opcache_get_status(false)['opcache_enabled']),
            'development' => Development::isEnabled(),
            'log_level' => strtoupper((string) ($config->log['log_level'] ?? '')),
        ];
    }

    /**
     * @param array $facts as getFacts() returns them
     * @return array<string, array{status: string, value: bool|int|string}> by the name of the check
     */
    public static function evaluate(array $facts): array
    {
        $segmentsInRequest = $facts['realtime_segments'] > 0 && ($facts['browser_archiving'] || !$facts['segments_enforced']);
        $configCache = self::NOTE;
        if ($facts['config_cache']) {
            $configCache = $facts['host_trusted'] ? self::OK : self::ATTENTION;
        }

        return [
            'BrowserArchiving' => [
                'status' => $facts['browser_archiving'] ? self::ATTENTION : self::OK,
                'value' => $facts['browser_archiving'],
            ],
            'RangeArchiving' => [
                'status' => $facts['range_in_request'] ? self::NOTE : self::OK,
                'value' => $facts['range_in_request'],
            ],
            'SegmentsInRequest' => [
                'status' => $segmentsInRequest ? self::ATTENTION : self::OK,
                'value' => $segmentsInRequest ? $facts['realtime_segments'] : 0,
            ],
            'ConfigCache' => ['status' => $configCache, 'value' => $facts['config_cache']],
            'CacheBackend' => [
                'status' => in_array('redis', $facts['cache_backends'], true) ? self::OK : self::NOTE,
                'value' => implode(', ', $facts['cache_backends']),
            ],
            'Opcache' => ['status' => $facts['opcache'] ? self::OK : self::ATTENTION, 'value' => $facts['opcache']],
            'DevelopmentMode' => [
                'status' => $facts['development'] ? self::ATTENTION : self::OK,
                'value' => $facts['development'],
            ],
            'LogLevel' => [
                'status' => in_array($facts['log_level'], ['DEBUG', 'VERBOSE'], true) ? self::ATTENTION : self::OK,
                'value' => $facts['log_level'],
            ],
        ];
    }
}
