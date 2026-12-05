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

class PhpCache
{
    /**
     * Reads the caches of the PHP process that answers the request. Another server, and the
     * command line, have caches of their own.
     */
    public function getStatus(): array
    {
        $hasApcu = function_exists('apcu_enabled') && apcu_enabled();

        return self::summarize(
            function_exists('opcache_get_status') ? @opcache_get_status(false) : false,
            $hasApcu ? @apcu_cache_info(true) : false,
            $hasApcu ? @apcu_sma_info(true) : false
        ) + ['host' => (string) gethostname()];
    }

    /**
     * @param array|false $opcache what opcache_get_status() returns
     * @param array|false $apcu what apcu_cache_info() returns
     * @param array|false $apcuMemory what apcu_sma_info() returns
     * @return array{opcache: ?array, apcu: ?array}
     */
    public static function summarize($opcache, $apcu, $apcuMemory): array
    {
        return [
            'opcache' => empty($opcache['opcache_enabled']) ? null : self::summarizeOpcache($opcache),
            'apcu' => is_array($apcu) && is_array($apcuMemory) ? self::summarizeApcu($apcu, $apcuMemory) : null,
        ];
    }

    private static function summarizeOpcache(array $opcache): array
    {
        $memory = $opcache['memory_usage'] ?? [];
        $statistics = $opcache['opcache_statistics'] ?? [];
        $strings = $opcache['interned_strings_usage'] ?? [];
        $jit = $opcache['jit'] ?? [];

        $used = (int) ($memory['used_memory'] ?? 0);
        $wasted = (int) ($memory['wasted_memory'] ?? 0);
        $hits = (int) ($statistics['hits'] ?? 0);
        $misses = (int) ($statistics['misses'] ?? 0);
        $jitSize = (int) ($jit['buffer_size'] ?? 0);

        return [
            'hits' => $hits,
            'misses' => $misses,
            'hit_rate' => self::rate($hits, $hits + $misses),
            'used_memory' => $used,
            // Memory of scripts that were replaced. It is only freed by a restart of the cache.
            'wasted_memory' => $wasted,
            'total_memory' => $used + $wasted + (int) ($memory['free_memory'] ?? 0),
            'memory_rate' => self::rate($used + $wasted, $used + $wasted + (int) ($memory['free_memory'] ?? 0)),
            'scripts' => (int) ($statistics['num_cached_scripts'] ?? 0),
            'keys' => (int) ($statistics['num_cached_keys'] ?? 0),
            'max_keys' => (int) ($statistics['max_cached_keys'] ?? 0),
            'keys_rate' => self::rate((int) ($statistics['num_cached_keys'] ?? 0), (int) ($statistics['max_cached_keys'] ?? 0)),
            'memory_restarts' => (int) ($statistics['oom_restarts'] ?? 0),
            'keys_restarts' => (int) ($statistics['hash_restarts'] ?? 0),
            'manual_restarts' => (int) ($statistics['manual_restarts'] ?? 0),
            'strings_memory' => (int) ($strings['used_memory'] ?? 0),
            'strings_total_memory' => (int) ($strings['buffer_size'] ?? 0),
            'strings_rate' => self::rate((int) ($strings['used_memory'] ?? 0), (int) ($strings['buffer_size'] ?? 0)),
            'jit' => empty($jit['on']) || !$jitSize ? null : [
                'used_memory' => $jitSize - (int) ($jit['buffer_free'] ?? 0),
                'total_memory' => $jitSize,
                'memory_rate' => self::rate($jitSize - (int) ($jit['buffer_free'] ?? 0), $jitSize),
            ],
            'start_time' => (int) ($statistics['start_time'] ?? 0),
        ];
    }

    private static function summarizeApcu(array $apcu, array $memory): array
    {
        $hits = (int) ($apcu['num_hits'] ?? 0);
        $misses = (int) ($apcu['num_misses'] ?? 0);
        $total = (int) (($memory['seg_size'] ?? 0) * ($memory['num_seg'] ?? 0));
        $used = $total - (int) ($memory['avail_mem'] ?? 0);

        return [
            'hits' => $hits,
            'misses' => $misses,
            'hit_rate' => self::rate($hits, $hits + $misses),
            'entries' => (int) ($apcu['num_entries'] ?? 0),
            'used_memory' => $used,
            'total_memory' => $total,
            'memory_rate' => self::rate($used, $total),
            // Times the cache was emptied because it was full.
            'expunges' => (int) ($apcu['expunges'] ?? 0),
            'start_time' => (int) ($apcu['start_time'] ?? 0),
        ];
    }

    private static function rate(int $part, int $whole): ?float
    {
        return $whole > 0 ? min(1, $part / $whole) : null;
    }
}
