<?php

namespace Piwik\Plugins\ExtraTools\tests\Integration;

use Piwik\Common;
use Piwik\Date;
use Piwik\Db;
use Piwik\Plugins\ExtraTools\Lib\Accounts;
use Piwik\Plugins\ExtraTools\Lib\Archivers;
use Piwik\Plugins\ExtraTools\Lib\DatabaseQueries;
use Piwik\Plugins\ExtraTools\Lib\PerformanceCheck;
use Piwik\Plugins\ExtraTools\Lib\PhpCache;
use Piwik\Plugins\ExtraTools\Lib\SiteActivity;
use Piwik\Plugins\UsersManager\Model as UsersManagerModel;
use Piwik\Tests\Framework\TestCase\IntegrationTestCase;

/**
 * @group ExtraTools
 * @group Plugins
 */
class DiagnosticsTest extends IntegrationTestCase
{
    private const NOW = 1750000000;

    public function testInvalidationsAreCountedByWebsiteWithTheOneThatHasRunLongest()
    {
        $table = Common::prefixTable('archive_invalidations');
        $sql = "INSERT INTO `$table` (name, idsite, date1, date2, period, ts_invalidated, ts_started, status) VALUES ('done', ?, ?, ?, 1, ?, ?, ?)";
        Db::query($sql, [1, '2024-01-01', '2024-01-01', '2024-01-02 00:00:00', null, 0]);
        Db::query($sql, [1, '2024-01-02', '2024-01-02', '2024-01-03 00:00:00', '2024-01-05 00:00:00', 1]);
        Db::query($sql, [2, '2024-01-01', '2024-01-01', '2024-01-04 00:00:00', '2024-01-06 00:00:00', 1]);
        $archivers = new Archivers();

        $this->assertSame(
            ['total' => 3, 'oldest' => '2024-01-02 00:00:00', 'in_progress' => 2, 'oldest_started' => '2024-01-05 00:00:00'],
            $archivers->getSummary()
        );
        $bySite = $archivers->getCountsBy('idsite', 10);
        $this->assertSame([2, 1], array_column($bySite, 'count'));
        $this->assertEquals([1, 2], array_column($bySite, 'value'));
        $this->assertSame('2024-01-02 00:00:00', $bySite[0]['oldest']);
        $this->assertCount(1, $archivers->getCountsBy('idsite', 1));
    }

    public function testInvalidationsAreOnlyCountedByKnownColumns()
    {
        $this->expectException(\InvalidArgumentException::class);

        (new Archivers())->getCountsBy('name; DROP TABLE x', 10);
    }

    public function testTheCachesOfPhpAreSummarized()
    {
        $cache = PhpCache::summarize(
            [
                'opcache_enabled' => true,
                'memory_usage' => ['used_memory' => 50, 'free_memory' => 100, 'wasted_memory' => 50],
                'opcache_statistics' => ['hits' => 90, 'misses' => 10, 'num_cached_keys' => 5, 'max_cached_keys' => 10, 'oom_restarts' => 2],
                'jit' => ['on' => true, 'buffer_size' => 100, 'buffer_free' => 75],
            ],
            ['num_hits' => 1, 'num_misses' => 3, 'num_entries' => 4],
            ['seg_size' => 100, 'num_seg' => 2, 'avail_mem' => 150]
        );

        $this->assertSame(0.9, $cache['opcache']['hit_rate']);
        $this->assertSame(0.5, $cache['opcache']['memory_rate'], 'wasted memory is not free');
        $this->assertSame(0.5, $cache['opcache']['keys_rate']);
        $this->assertSame(2, $cache['opcache']['memory_restarts']);
        $this->assertSame(0.25, $cache['opcache']['jit']['memory_rate']);
        $this->assertSame(0.25, $cache['apcu']['hit_rate']);
        $this->assertSame(0.25, $cache['apcu']['memory_rate']);
    }

    public function testACacheThatIsOffIsNotSummarized()
    {
        $this->assertSame(['opcache' => null, 'apcu' => null], PhpCache::summarize(['opcache_enabled' => false], false, false));
        $this->assertSame(['opcache' => null, 'apcu' => null], PhpCache::summarize(false, false, false));
    }

    /**
     * @dataProvider getFactsAndStatuses
     */
    public function testThePerformanceCheckJudgesTheSettings(array $facts, array $expected)
    {
        $facts += [
            'browser_archiving' => false,
            'range_in_request' => false,
            'segments_enforced' => false,
            'realtime_segments' => 0,
            'config_cache' => true,
            'host_trusted' => true,
            'cache_backends' => ['array', 'redis'],
            'opcache' => true,
            'development' => false,
            'log_level' => 'WARN',
        ];

        $statuses = array_column(PerformanceCheck::evaluate($facts), 'status');
        $statuses = array_combine(array_keys(PerformanceCheck::evaluate($facts)), $statuses);

        $this->assertSame($expected, array_intersect_key($statuses, $expected));
        $this->assertSame([], array_diff($statuses, [PerformanceCheck::OK], $expected), 'nothing else is flagged');
    }

    public function getFactsAndStatuses(): array
    {
        return [
            'all good' => [[], []],
            'browser archiving' => [['browser_archiving' => true], ['BrowserArchiving' => PerformanceCheck::ATTENTION]],
            'segments in the request' => [['realtime_segments' => 2], ['SegmentsInRequest' => PerformanceCheck::ATTENTION]],
            'segments held back' => [['realtime_segments' => 2, 'segments_enforced' => true], []],
            'config cache off' => [['config_cache' => false], ['ConfigCache' => PerformanceCheck::NOTE]],
            'config cache for another host' => [['host_trusted' => false], ['ConfigCache' => PerformanceCheck::ATTENTION]],
            'file cache' => [['cache_backends' => ['file']], ['CacheBackend' => PerformanceCheck::NOTE]],
            'debug log' => [['log_level' => 'DEBUG'], ['LogLevel' => PerformanceCheck::ATTENTION]],
        ];
    }

    public function testThePerformanceCheckReadsThisInstallation()
    {
        $checks = (new PerformanceCheck())->getChecks();

        $this->assertSame(PerformanceCheck::OK, $checks['SegmentsInRequest']['status']);
        foreach (['en', 'sv'] as $language) {
            $texts = json_decode(file_get_contents(PIWIK_INCLUDE_PATH . "/plugins/ExtraTools/lang/$language.json"), true)['ExtraTools'];
            foreach (array_keys($checks) as $name) {
                $this->assertArrayHasKey("Performance$name", $texts, $language);
                $this->assertArrayHasKey("Performance{$name}Help", $texts, $language);
            }
        }
    }

    public function testOnlyRunningQueriesAreListedTheLongestFirst()
    {
        $database = DatabaseQueries::summarize([
            ['Id' => 1, 'User' => 'matomo', 'Host' => '10.0.0.1:5000', 'Command' => 'Sleep', 'Time' => 900, 'State' => '', 'Info' => null],
            ['Id' => 2, 'User' => 'matomo', 'Host' => '10.0.0.1:5001', 'Command' => 'Query', 'Time' => 3, 'State' => 'Sending data', 'Info' => 'SELECT 1'],
            ['Id' => 3, 'User' => 'matomo', 'Host' => '10.0.0.2:5002', 'Command' => 'Query', 'Time' => 70, 'State' => '', 'Info' => str_repeat('x', 5000)],
            ['Id' => 4, 'User' => 'matomo', 'Host' => 'localhost', 'Command' => 'Query', 'Time' => 0, 'State' => '', 'Info' => 'SHOW FULL PROCESSLIST'],
        ], 8);

        $this->assertSame([3, 2], array_column($database['queries'], 'id'));
        $this->assertSame(70, $database['longest']);
        $this->assertSame('10.0.0.2', $database['queries'][0]['host']);
        $this->assertLessThan(1100, mb_strlen($database['queries'][0]['query']));
        $this->assertSame(4, $database['connections']);
        $this->assertSame(0.5, $database['connection_rate']);
    }

    public function testTheDatabaseTellsItsConnections()
    {
        $database = (new DatabaseQueries())->getStatus();

        $this->assertGreaterThan(0, $database['connections']);
        $this->assertGreaterThan(0, $database['max_connections']);
    }

    public function testWebsitesAreSortedByTheirLastVisit()
    {
        $sites = [];
        foreach ([1, 2, 3, 4, 5] as $idSite) {
            $sites[] = ['idsite' => $idSite, 'name' => "Site $idSite", 'main_url' => 'https://example.org'];
        }
        $lastVisits = [
            1 => gmdate('Y-m-d H:i:s', self::NOW - 3600),
            2 => gmdate('Y-m-d H:i:s', self::NOW - 3 * 86400),
            3 => gmdate('Y-m-d H:i:s', self::NOW - 30 * 86400),
            4 => gmdate('Y-m-d H:i:s', self::NOW - 10 * 86400),
        ];

        $websites = SiteActivity::summarize($sites, $lastVisits, self::NOW);

        $this->assertSame([5, 1, 1, 2, 1], [$websites['total'], $websites['active'], $websites['quiet'], $websites['silent'], $websites['no_data']]);
        $this->assertSame([3, 4, 2], array_column($websites['waiting'], 'idsite'), 'the longest silence first');
        $this->assertSame([true, true, false], array_column($websites['waiting'], 'is_silent'));
        $this->assertSame([5], array_column($websites['without_data'], 'idsite'));
    }

    public function testAccountsToReviewAreFound()
    {
        $recently = gmdate('Y-m-d H:i:s', self::NOW - 86400);
        $longAgo = gmdate('Y-m-d H:i:s', self::NOW - 200 * 86400);
        $user = ['superuser_access' => 0, 'has_two_factor' => 0, 'ts_last_seen' => $recently, 'date_registered' => $longAgo, 'is_pending' => 0];
        $users = [
            ['login' => 'root', 'superuser_access' => 1] + $user,
            ['login' => 'safe', 'superuser_access' => 1, 'has_two_factor' => 1] + $user,
            ['login' => 'gone', 'ts_last_seen' => $longAgo] + $user,
            ['login' => 'never', 'ts_last_seen' => null] + $user,
            ['login' => 'new', 'ts_last_seen' => null, 'date_registered' => $recently] + $user,
            ['login' => 'invited', 'ts_last_seen' => null, 'is_pending' => 1] + $user,
        ];
        $token = ['login' => 'root', 'description' => 'x', 'date_created' => $longAgo, 'last_used' => $recently, 'date_expired' => '2030-01-01 00:00:00'];
        $tokens = [$token, ['description' => 'unused', 'last_used' => null] + $token, ['description' => 'forever', 'date_expired' => null] + $token];

        $accounts = Accounts::summarize($users, $tokens, self::NOW);

        $this->assertSame(1, $accounts['pending']);
        $this->assertSame(['root', 'safe'], array_column($accounts['super_users'], 'login'));
        $this->assertSame(1, $accounts['super_users_without_two_factor']);
        $this->assertSame(4, $accounts['without_two_factor'], 'the invited user is not counted');
        $this->assertSame(['gone', 'never'], array_column($accounts['inactive'], 'login'));
        $this->assertSame([1, 1], [$accounts['tokens_never_used'], $accounts['tokens_without_expiry']]);
        $this->assertSame(['unused', 'forever'], array_column($accounts['tokens_to_review'], 'description'));
    }

    public function testTheAccountsOfThisInstallationAreRead()
    {
        (new UsersManagerModel())->addUser('viewer', 'not a real hash', 'viewer@example.org', Date::now()->getDatetime());

        $accounts = (new Accounts())->getStatus();

        $this->assertSame(1, $accounts['users']);
        $this->assertSame(1, $accounts['without_two_factor']);
        $this->assertSame([], $accounts['super_users']);
        $this->assertSame([], $accounts['inactive'], 'the account was just made');
    }

    /**
     * @dataProvider getDocuments
     */
    public function testTheDocumentationTellsAboutEveryCommandAndPage(string $file)
    {
        $documentation = file_get_contents(PIWIK_INCLUDE_PATH . '/plugins/ExtraTools/' . $file);
        $texts = json_decode(file_get_contents(PIWIK_INCLUDE_PATH . '/plugins/ExtraTools/lang/en.json'), true)['ExtraTools'];

        foreach (glob(PIWIK_INCLUDE_PATH . '/plugins/ExtraTools/Commands/*.php') as $command) {
            $class = 'Piwik\Plugins\ExtraTools\Commands\\' . basename($command, '.php');
            $this->assertStringContainsString((new $class())->getName(), $documentation);
        }
        foreach (['PhpInfo', 'Invalidations', 'RedisCache', 'PhpCache', 'Performance', 'DatabaseQueries', 'Websites', 'Accounts'] as $page) {
            $this->assertStringContainsString($texts[$page], $documentation);
        }
    }

    public function getDocuments(): array
    {
        return [['README.md'], ['docs/index.md'], ['templates/docs.twig']];
    }
}
