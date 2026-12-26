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

class Accounts
{
    private const DAY = 86400;
    public const INACTIVE_AFTER_DAYS = 90;

    public function getStatus(): array
    {
        $users = Db::fetchAll(
            "SELECT login, superuser_access, twofactor_secret <> '' AS has_two_factor, ts_last_seen, date_registered,
                    invite_token IS NOT NULL AS is_pending
               FROM " . Common::prefixTable('user') . " WHERE login <> 'anonymous' ORDER BY login"
        );
        // The tokens Matomo makes for itself come and go.
        $tokens = Db::fetchAll(
            'SELECT login, description, date_created, last_used, date_expired FROM ' . Common::prefixTable('user_token_auth')
            . ' WHERE system_token = 0 ORDER BY date_created'
        );

        return self::summarize($users, $tokens, time());
    }

    /**
     * @param array[] $users rows of the user table, times in UTC
     * @param array[] $tokens rows of the user_token_auth table, times in UTC
     */
    public static function summarize(array $users, array $tokens, int $now): array
    {
        $inactiveBefore = $now - self::INACTIVE_AFTER_DAYS * self::DAY;
        $result = [
            'users' => count($users),
            'pending' => 0,
            'without_two_factor' => 0,
            'super_users' => [],
            'super_users_without_two_factor' => 0,
            'inactive' => [],
            'tokens' => count($tokens),
            'tokens_never_used' => 0,
            'tokens_without_expiry' => 0,
            'tokens_to_review' => [],
        ];

        foreach ($users as $user) {
            if (!empty($user['is_pending'])) {
                $result['pending']++;
                continue;
            }

            $hasTwoFactor = !empty($user['has_two_factor']);
            $result['without_two_factor'] += $hasTwoFactor ? 0 : 1;
            if (!empty($user['superuser_access'])) {
                $result['super_users'][] = ['login' => $user['login'], 'has_two_factor' => $hasTwoFactor, 'last_seen' => $user['ts_last_seen']];
                $result['super_users_without_two_factor'] += $hasTwoFactor ? 0 : 1;
            }

            // A user who never logged in counts from the day the account was made.
            $lastSign = $user['ts_last_seen'] ?: $user['date_registered'];
            if (!$lastSign || strtotime($lastSign . ' UTC') < $inactiveBefore) {
                $result['inactive'][] = ['login' => $user['login'], 'last_seen' => $user['ts_last_seen']];
            }
        }

        foreach ($tokens as $token) {
            $neverUsed = empty($token['last_used']);
            $withoutExpiry = empty($token['date_expired']);
            $result['tokens_never_used'] += $neverUsed ? 1 : 0;
            $result['tokens_without_expiry'] += $withoutExpiry ? 1 : 0;
            if ($neverUsed || $withoutExpiry) {
                $result['tokens_to_review'][] = [
                    'login' => $token['login'],
                    'description' => $token['description'],
                    'date_created' => $token['date_created'],
                    'last_used' => $token['last_used'],
                    'never_used' => $neverUsed,
                    'without_expiry' => $withoutExpiry,
                ];
            }
        }

        return $result;
    }
}
