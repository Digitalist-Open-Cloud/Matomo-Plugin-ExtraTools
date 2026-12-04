<?php

namespace Piwik\Plugins\ExtraTools\tests\Integration;

use PHPUnit\Framework\TestCase;
use Piwik\Plugins\ExtraTools\Lib\RedisCache;

/**
 * @group ExtraTools
 * @group Plugins
 */
class RedisCacheTest extends TestCase
{
    public function testTheHitRateIsTheShareOfLookupsThatFoundAKey()
    {
        $cache = RedisCache::summarize([
            'keyspace_hits' => '30',
            'keyspace_misses' => '10',
            'used_memory' => '500',
            'maxmemory' => '2000',
            'valkey_version' => '8.0.1',
            'redis_version' => '7.2.4',
        ], 7);

        $this->assertSame(0.75, $cache['hit_rate']);
        $this->assertSame(0.25, $cache['memory_rate']);
        $this->assertSame(7, $cache['keys']);
        $this->assertSame('Valkey 8.0.1', $cache['server']);
    }

    public function testThereIsNoRateWithoutLookupsOrAMemoryLimit()
    {
        $cache = RedisCache::summarize(['redis_version' => '7.2.4', 'maxmemory' => '0'], 0);

        $this->assertNull($cache['hit_rate']);
        $this->assertNull($cache['memory_rate']);
        $this->assertSame('Redis 7.2.4', $cache['server']);
    }
}
