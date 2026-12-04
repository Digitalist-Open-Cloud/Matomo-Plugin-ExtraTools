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

use Piwik\Config;

class RedisCache
{
    /**
     * Whether Matomo's cache is stored in Redis, directly or as one of the chained backends.
     */
    public static function isUsed(): bool
    {
        $config = Config::getInstance();
        $backend = $config->Cache['backend'] ?? '';

        return $backend === 'redis'
            || ($backend === 'chained' && in_array('redis', (array) ($config->ChainedCache['backends'] ?? []), true));
    }

    /**
     * Connects the way Matomo's cache does, and reads what the server reports.
     *
     * @throws \RedisException
     */
    public function getStatus(): array
    {
        $options = Config::getInstance()->RedisCache;
        $timeout = (float) ($options['timeout'] ?? 0);
        $database = (int) ($options['database'] ?? 0);

        $redis = new \Redis();
        if (empty($options['unix_socket'])) {
            $redis->connect($options['host'], (int) $options['port'], $timeout);
        } else {
            $redis->connect($options['unix_socket'], 0, $timeout);
        }
        if (!empty($options['password'])) {
            $redis->auth($options['password']);
        }
        $redis->select($database);

        return self::summarize($redis->info(), (int) $redis->dbSize()) + ['database' => $database];
    }

    /**
     * @param array $info what the INFO command returns
     * @param int $keys number of keys in the database of Matomo's cache
     */
    public static function summarize(array $info, int $keys): array
    {
        $hits = (int) ($info['keyspace_hits'] ?? 0);
        $misses = (int) ($info['keyspace_misses'] ?? 0);
        $usedMemory = (int) ($info['used_memory'] ?? 0);
        $maxMemory = (int) ($info['maxmemory'] ?? 0);

        return [
            'hits' => $hits,
            'misses' => $misses,
            'hit_rate' => $hits + $misses ? $hits / ($hits + $misses) : null,
            'keys' => $keys,
            'expired_keys' => (int) ($info['expired_keys'] ?? 0),
            'evicted_keys' => (int) ($info['evicted_keys'] ?? 0),
            'used_memory' => $usedMemory,
            // 0 means the server has no memory limit.
            'max_memory' => $maxMemory,
            'memory_rate' => $maxMemory ? min(1, $usedMemory / $maxMemory) : null,
            'eviction_policy' => (string) ($info['maxmemory_policy'] ?? ''),
            'server' => isset($info['valkey_version']) ? 'Valkey ' . $info['valkey_version'] : 'Redis ' . ($info['redis_version'] ?? ''),
            'uptime' => (int) ($info['uptime_in_seconds'] ?? 0),
            'clients' => (int) ($info['connected_clients'] ?? 0),
            'commands_per_second' => (int) ($info['instantaneous_ops_per_sec'] ?? 0),
        ];
    }
}
