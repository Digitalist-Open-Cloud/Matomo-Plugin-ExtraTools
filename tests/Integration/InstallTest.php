<?php

namespace Piwik\Plugins\ExtraTools\tests\Integration;

use Piwik\Config;
use Piwik\Common;
use Piwik\Application\Kernel\GlobalSettingsProvider;
use Piwik\Db;
use Piwik\DbHelper;
use Piwik\Option;
use Piwik\Plugin\Manager;
use Piwik\Plugins\ExtraTools\Lib\Install;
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

    public function testAnEmptyDatabaseRecreatesTablesOfPluginsStillListedAsInstalled(): void
    {
        Manager::getInstance()->loadActivatedPlugins();
        $this->setInstalledInConfig(array_merge($this->getInstalledInConfig(), ['ScheduledReports']));
        Db::dropAllTables();
        Option::clearCache();

        $this->createTables();

        $this->assertTrue(DbHelper::tableExists(Common::prefixTable('report')));
        $this->assertSame(
            Manager::getInstance()->getLoadedPlugin('ScheduledReports')->getVersion(),
            (new Updater())->getCurrentComponentVersion('ScheduledReports')
        );
    }

    public function testAnExistingDatabaseKeepsPluginVersionsForPendingMigrations(): void
    {
        $this->createTables();

        $this->assertSame('1.0.0', (new Updater())->getCurrentComponentVersion('Goals'));
    }

    public function testAReinstallKeepsConfiguredAndNewlyInstalledPlugins(): void
    {
        Manager::getInstance()->deactivatePlugin('Dashboard');
        $this->setInstalledInConfig(['Dashboard']);
        Db::dropAllTables();
        Option::clearCache();
        $this->createTables();

        $install = new Install(['plugins' => ''], new BufferedOutput());
        $install->silent = true;
        $method = new \ReflectionMethod(Install::class, 'installPlugins');
        $method->setAccessible(true);
        $method->invoke($install, ['Dashboard']);

        $this->assertTrue(Manager::getInstance()->isPluginActivated('Dashboard'));
        $this->assertTrue(DbHelper::tableExists(Common::prefixTable('user_dashboard')));
        $this->assertContains('Dashboard', $this->getInstalledInConfig());
        $this->assertContains('ScheduledReports', $this->getInstalledInConfig());
    }

    /**
     * @dataProvider initialInstallationMarkers
     */
    public function testFinalisationRemovesThePersistedInstallationMarker(
        string $initialGeneral,
        bool $changeOtherSetting
    ): void {
        $defaultsPath = tempnam(sys_get_temp_dir(), 'extratools-defaults-');
        $localPath = tempnam(sys_get_temp_dir(), 'extratools-config-');
        $oldConfigCache = $GLOBALS['ENABLE_CONFIG_PHP_CACHE'] ?? null;
        $GLOBALS['ENABLE_CONFIG_PHP_CACHE'] = false;

        try {
            file_put_contents($localPath, "[General]\n" . $initialGeneral . "existing = 1\n");
            $settings = new GlobalSettingsProvider($defaultsPath, $localPath, $defaultsPath);
            $config = new Config($settings);
            $install = new Install([], new BufferedOutput());
            $install->silent = true;
            $property = new \ReflectionProperty(Install::class, 'config');
            $property->setAccessible(true);
            $property->setValue($install, $config);

            $config->General['installation_in_progress'] = 1;
            $save = new \ReflectionMethod(Install::class, 'saveInitialConfig');
            $save->setAccessible(true);
            $save->invoke($install, $settings);
            $this->assertSame('1', parse_ini_file($localPath, true)['General']['installation_in_progress']);

            if ($changeOtherSetting) {
                $config->General['new_setting'] = 2;
            }
            $finish = new \ReflectionMethod(Install::class, 'finish');
            $finish->setAccessible(true);
            $finish->invoke($install);

            $general = parse_ini_file($localPath, true)['General'];
            $this->assertArrayNotHasKey('installation_in_progress', $general);
            $this->assertSame('1', $general['existing']);
            if ($changeOtherSetting) {
                $this->assertSame('2', $general['new_setting']);
            }
        } finally {
            $GLOBALS['ENABLE_CONFIG_PHP_CACHE'] = $oldConfigCache;
            unlink($defaultsPath);
            unlink($localPath);
        }
    }

    public static function initialInstallationMarkers(): array
    {
        return [
            'completed installation with no other changes' => ['', false],
            'completed installation with other changes' => ['', true],
            'interrupted installation' => ["installation_in_progress = 1\n", false],
        ];
    }

    private function createTables(): void
    {
        $install = new Install([], new BufferedOutput());
        $install->silent = true;
        $method = new \ReflectionMethod(Install::class, 'tableCreation');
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
