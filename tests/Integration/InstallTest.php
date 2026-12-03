<?php

namespace Piwik\Plugins\ExtraTools\tests\Integration;

use Piwik\Config;
use Piwik\Container\StaticContainer;
use Piwik\Option;
use Piwik\Plugin\Manager;
use Piwik\Plugins\ExtraTools\Lib\Install;
use Piwik\Plugins\GeoIp2\GeoIP2AutoUpdater;
use Piwik\Plugins\GeoIp2\LocationProvider\GeoIp2;
use Piwik\Plugins\UserCountry\LocationProvider;
use Piwik\Tests\Framework\TestCase\IntegrationTestCase;
use Piwik\Updater;
use Symfony\Component\Console\Output\BufferedOutput;

/**
 * @group ExtraTools
 * @group Plugins
 */
class InstallTest extends IntegrationTestCase
{
    public function setUp(): void
    {
        parent::setUp();

        // A database that is at an older version of the plugin, as when matomo:install runs over an
        // existing database, so the install has a migration to run.
        Updater::recordComponentSuccessfullyUpdated('Goals', '1.0.0');
        $this->setInstalledInConfig(array_merge($this->getInstalledInConfig(), ['Goals']));
    }

    public function testTheInstallRunsTheMigrationsAndPrintsThem()
    {
        $output = new BufferedOutput();
        $result = $this->updateComponents($output);

        $this->assertSame([], $result['errors']);
        $this->assertNotSame('1.0.0', (new Updater())->getCurrentComponentVersion('Goals'));

        $text = $output->fetch();
        $this->assertStringContainsString('Executing', $text);
        $this->assertMatchesRegularExpression('/Done\. \[\d+ \/ \d+\]/', $text);
    }

    public function testASilentInstallRunsTheMigrationsWithoutPrintingThem()
    {
        $output = new BufferedOutput();
        $result = $this->updateComponents($output, true);

        $this->assertSame([], $result['errors']);
        $this->assertNotSame('1.0.0', (new Updater())->getCurrentComponentVersion('Goals'));
        $this->assertStringNotContainsString('Executing', $output->fetch());
    }

    /**
     * @dataProvider disabledGeolocationOptions
     */
    public function testGeolocationIsUnchangedWithoutTheFlag(array $options, array $fileOptions): void
    {
        Option::set(GeoIP2AutoUpdater::LOC_URL_OPTION_NAME, 'https://example.com/custom.mmdb');
        Option::set(GeoIP2AutoUpdater::SCHEDULE_PERIOD_OPTION_NAME, GeoIP2AutoUpdater::SCHEDULE_PERIOD_WEEKLY);
        $provider = Option::get(LocationProvider::CURRENT_PROVIDER_OPTION_NAME);
        $updater = $this->createMock(GeoIP2AutoUpdater::class);
        $updater->expects($this->never())->method('update');
        StaticContainer::getContainer()->set(GeoIP2AutoUpdater::class, $updater);

        $this->setupGeoIp2($options, $fileOptions);

        $this->assertSame('https://example.com/custom.mmdb', GeoIP2AutoUpdater::getConfiguredUrl('loc'));
        $this->assertSame(GeoIP2AutoUpdater::SCHEDULE_PERIOD_WEEKLY, GeoIP2AutoUpdater::getSchedulePeriod());
        $this->assertSame($provider, Option::get(LocationProvider::CURRENT_PROVIDER_OPTION_NAME));
    }

    public static function disabledGeolocationOptions(): array
    {
        return [
            'omitted' => [[], []],
            'file disables CLI flag' => [['setup-geoip2' => true], ['setup-geoip2' => false]],
        ];
    }

    /**
     * @dataProvider enabledGeolocationOptions
     */
    public function testGeolocationSetupConfiguresDbIpAndRunsTheUpdater(array $options, array $fileOptions): void
    {
        Config::getInstance()->General['enable_internet_features'] = 1;
        $updater = $this->createMock(GeoIP2AutoUpdater::class);
        $updater->expects($this->once())->method('update')->willReturnCallback(function () {
            $this->assertTrue((bool) Option::get(GeoIP2AutoUpdater::AUTO_SETUP_OPTION_NAME));
            $this->assertSame(
                GeoIp2::getDbIpLiteUrl(),
                GeoIP2AutoUpdater::getConfiguredUrl('loc')
            );
            $this->assertSame(GeoIP2AutoUpdater::SCHEDULE_PERIOD_MONTHLY, GeoIP2AutoUpdater::getSchedulePeriod());
        });
        StaticContainer::getContainer()->set(GeoIP2AutoUpdater::class, $updater);

        $this->setupGeoIp2($options, $fileOptions);
    }

    public static function enabledGeolocationOptions(): array
    {
        return [
            'CLI flag' => [['setup-geoip2' => true], []],
            'file enables setup' => [['setup-geoip2' => false], ['setup-geoip2' => true]],
        ];
    }

    /**
     * @dataProvider invalidGeolocationOptions
     */
    public function testGeolocationSetupRejectsNonBooleanFileValues($value): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('must be a JSON boolean');
        $this->setupGeoIp2([], ['setup-geoip2' => $value]);
    }

    public static function invalidGeolocationOptions(): array
    {
        return [['false'], [1], [null]];
    }

    public function testGeolocationSetupPropagatesDownloadFailures(): void
    {
        Config::getInstance()->General['enable_internet_features'] = 1;
        $updater = $this->createMock(GeoIP2AutoUpdater::class);
        $updater->expects($this->once())->method('update')
            ->willThrowException(new \RuntimeException('DB-IP download failed'));
        StaticContainer::getContainer()->set(GeoIP2AutoUpdater::class, $updater);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('DB-IP download failed');
        $this->setupGeoIp2(['setup-geoip2' => true]);
    }

    public function testGeolocationSetupRejectsDisabledInternetAccess(): void
    {
        Config::getInstance()->General['enable_internet_features'] = 0;

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('requires Internet access');
        $this->setupGeoIp2(['setup-geoip2' => true]);
    }

    public function testGeolocationSetupRejectsAnInactivePlugin(): void
    {
        Manager::getInstance()->deactivatePlugin('GeoIp2');

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('requires the GeoIp2 plugin');
        $this->setupGeoIp2(['setup-geoip2' => true]);
    }

    private function setupGeoIp2(array $options, array $fileOptions = []): void
    {
        $install = new Install($options, new BufferedOutput(), (object) ['Config' => $fileOptions]);
        $install->silent = false;
        $method = new \ReflectionMethod(Install::class, 'setupGeoIp2');
        $method->setAccessible(true);
        $method->invoke($install);
    }

    /**
     * @return array
     */
    private function updateComponents(BufferedOutput $output, $silent = false)
    {
        $install = new Install([], $output);
        $install->silent = $silent;

        $method = new \ReflectionMethod(Install::class, 'updateComponents');
        $method->setAccessible(true);
        $result = $method->invoke($install);

        $this->assertIsArray($result);
        return $result;
    }

    /**
     * @return string[]
     */
    private function getInstalledInConfig(): array
    {
        return Config::getInstance()->PluginsInstalled['PluginsInstalled'] ?? [];
    }

    private function setInstalledInConfig(array $plugins): void
    {
        $section = Config::getInstance()->PluginsInstalled;
        $section['PluginsInstalled'] = array_values(array_unique($plugins));
        Config::getInstance()->PluginsInstalled = $section;
    }
}
