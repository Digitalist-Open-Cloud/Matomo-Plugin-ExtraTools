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

use Piwik\Db;

class DatabaseQueries
{
    private const MAX_QUERY_LENGTH = 1000;
    private const IDLE_COMMANDS = ['Sleep', 'Daemon', 'Binlog Dump', 'Binlog Dump GTID'];

    /**
     * Reads what the database server is doing. Without the PROCESS privilege the server only tells
     * about the connections of Matomo's own database user.
     */
    public function getStatus(): array
    {
        $db = Db::get();

        return self::summarize($db->fetchAll('SHOW FULL PROCESSLIST'), (int) $db->fetchOne('SELECT @@max_connections'));
    }

    /**
     * @param array[] $processes the rows of SHOW FULL PROCESSLIST
     */
    public static function summarize(array $processes, int $maxConnections): array
    {
        $queries = [];
        foreach ($processes as $process) {
            $process = array_change_key_case($process);
            $query = trim((string) ($process['info'] ?? ''));
            if ($query === '' || in_array($process['command'] ?? '', self::IDLE_COMMANDS, true) || stripos($query, 'SHOW FULL PROCESSLIST') === 0) {
                continue;
            }

            $queries[] = [
                'id' => (int) ($process['id'] ?? 0),
                'seconds' => (int) ($process['time'] ?? 0),
                'state' => (string) ($process['state'] ?? ''),
                'user' => (string) ($process['user'] ?? ''),
                // Without the port, which is different for each connection.
                'host' => explode(':', (string) ($process['host'] ?? ''))[0],
                'query' => mb_strlen($query) > self::MAX_QUERY_LENGTH ? mb_substr($query, 0, self::MAX_QUERY_LENGTH) . '…' : $query,
            ];
        }
        usort($queries, fn ($a, $b) => $b['seconds'] <=> $a['seconds']);

        return [
            'queries' => $queries,
            'longest' => $queries ? $queries[0]['seconds'] : 0,
            'connections' => count($processes),
            'max_connections' => $maxConnections,
            'connection_rate' => $maxConnections > 0 ? min(1, count($processes) / $maxConnections) : null,
        ];
    }
}
