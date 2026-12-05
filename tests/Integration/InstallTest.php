<?php

namespace Piwik\Plugins\ExtraTools\tests\Integration;

use Piwik\Config;
use Piwik\Plugin\Manager;
use Piwik\Plugins\ExtraTools\Lib\Install;
use Piwik\Plugins\ExtraTools\Lib\Site;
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

    public function testInstallCreatesTheFirstSiteFromOptions(): void
    {
        $install = new Install([
            'first-site-name' => 'Install option site',
            'first-site-url' => 'https://option.example',
        ], new BufferedOutput());

        $this->createFirstSite($install);

        $this->assertTrue((new Site(['siteName' => 'Install option site']))->exists());
    }

    public function testInstallCreatesTheFirstSiteWhenOnlyTheNameIsProvided(): void
    {
        $install = new Install([
            'first-site-name' => 'Install site without URL',
        ], new BufferedOutput());

        $this->createFirstSite($install);

        $this->assertTrue((new Site(['siteName' => 'Install site without URL']))->exists());
    }

    public function testInstallFileSiteOverridesFirstSiteOptions(): void
    {
        $fileConfig = (object) [
            'Config' => [
                'Site' => [
                    'name' => 'Install file site',
                    'url' => 'https://file.example',
                ],
            ],
        ];
        $install = new Install([
            'first-site-name' => 'Install option site',
            'first-site-url' => 'https://option.example',
        ], new BufferedOutput(), $fileConfig);

        $this->createFirstSite($install);

        $this->assertTrue((new Site(['siteName' => 'Install file site']))->exists());
        $this->assertFalse((new Site(['siteName' => 'Install option site']))->exists());
    }

    public function testTheFirstSiteIsCreatedWhenPluginsWereLoadedBeforeTheDatabaseWasConfigured(): void
    {
        $database = Config::getInstance()->database;
        Config::getInstance()->database = ['tables_prefix' => 'not_configured_yet_'] + $database;
        Manager::getInstance()->unloadPlugins();
        Manager::getInstance()->loadActivatedPlugins();
        Config::getInstance()->database = $database;
        $install = new Install(['first-site-name' => 'Site of a new install'], new BufferedOutput());

        $this->createFirstSite($install);

        $this->assertTrue((new Site(['siteName' => 'Site of a new install']))->exists());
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

    private function createFirstSite(Install $install): void
    {
        $method = new \ReflectionMethod(Install::class, 'createFirstSite');
        $method->setAccessible(true);
        $method->invoke($install);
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
