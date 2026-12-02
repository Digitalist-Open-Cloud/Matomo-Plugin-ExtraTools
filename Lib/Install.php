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

use Piwik\Filesystem;
use Piwik\DbHelper;
use Piwik\Db;
use Piwik\Db\Schema;
use Piwik\Config;
use Piwik\Common;
use Piwik\Access;
use Piwik\Updater;
use Piwik\Plugins\UsersManager\API as APIUsersManager;
use Piwik\Plugin\Manager;
use Piwik\Version;
use Piwik\Plugins\LanguagesManager\LanguagesManager;
use Piwik\Plugins\CoreUpdater\Commands\Update\CliUpdateObserver;
use Symfony\Component\Console\Output\OutputInterface;
use Piwik\Plugins\Marketplace\LicenseKey;
use Piwik\Plugins\TagManager\Dao\ContainersDao;
use Piwik\Container\StaticContainer;
use Piwik\Option;
use Piwik\Plugins\GeoIp2\GeoIP2AutoUpdater;
use Piwik\Plugins\GeoIp2\LocationProvider\GeoIp2;
use Piwik\SettingsPiwik;
use Piwik\Application\Environment;

class Install
{
    protected $config;
    protected $fileconfig;
    protected $options;
    protected $timestamp;
    protected $user;
    protected $licensekey;
    public bool $silent;

   /**
    * @var OutputInterface
    */
    private $output;


    public function __construct(
        $options,
        OutputInterface $output,
        $fileconfig = null
    ) {
        $fileOptions = $fileconfig->Config ?? [];
        if (array_key_exists('setup-geoip2', $fileOptions)) {
            if (!is_bool($fileOptions['setup-geoip2'])) {
                throw new \InvalidArgumentException('"setup-geoip2" in the install file must be a JSON boolean.');
            }
            $options['setup-geoip2'] = $fileOptions['setup-geoip2'];
        }
        $this->config = Config::getInstance();
        $this->options = $options;
        $this->output = $output;
        $this->fileconfig = $fileconfig;
        $this->timestamp = false;
        $this->licensekey = getenv('MATOMO_LICENSE');
    }

    public function execute()
    {
        // Before anything is dropped or created.
        $this->resolveFirstUser();

        $options = $this->options;
        if (isset($options['timestamp'])) {
            if ($options['timestamp'] == true) {
                $this->timestamp = true;
            }
        }

        $fileconfig = false;

        if (isset($this->fileconfig)) {
            $config_from_file = $this->fileconfig;
            if (isset($config_from_file->Config)) {
                $fileconfig = $config_from_file->Config;
            }
        }

        $this->silent = $options['silent'] ?? false;

        if ($this->silent !== true) {
            $this->output->writeln("<info>Starting <comment>install</comment></info>");
        }


        # Always disable sending emails at install
        $this->config->General['emails_enabled'] = 0;
        $this->deleteCache();
        $this->initDBConnection();
        $isExistingDatabase = count(DbHelper::getTablesInstalled()) > 0;
        // Before Matomo installs plugins: those of the database are not new.
        (new InstalledPlugins())->addToConfig($this->config);
        $this->tableCreation();
        $this->saveLanguage('en');
        $this->createSuperUser();
        $this->installPlugins();
        $this->unInstallPlugins();
        if ($isExistingDatabase) {
            $this->updateExistingDatabase();
        }
        $this->writeConfig();
        if (!empty($options['setup-geoip2'])) {
            // Plugins activated during installation were not part of the original DI container.
            $environment = new Environment('cli');
            $environment->init();
            try {
                Manager::getInstance()->loadActivatedPlugins();
                $this->setupGeoIp2();
            } finally {
                $environment->destroy();
            }
        }
        # Enable sending emails after install
        $this->config->General['emails_enabled'] = 1;
        $this->finish();
        $this->saveLicenseKey();
        $this->login();
    }



    protected function saveLicenseKey()
    {
        $license = new LicenseKey();
        $license->set($this->licensekey);
    }

    protected function setupGeoIp2(): void
    {
        if (empty($this->options['setup-geoip2'])) {
            return;
        }

        foreach (['UserCountry', 'GeoIp2'] as $plugin) {
            if (!Manager::getInstance()->isPluginActivated($plugin)) {
                throw new \RuntimeException("--setup-geoip2 requires the $plugin plugin to be activated.");
            }
        }
        if (!SettingsPiwik::isInternetEnabled()) {
            throw new \RuntimeException('--setup-geoip2 requires Internet access to be enabled in Matomo.');
        }

        $this->log('Setting up DBIP / GeoIP 2 (Php), downloading DB-IP Lite');
        Option::set(GeoIP2AutoUpdater::AUTO_SETUP_OPTION_NAME, true);
        GeoIP2AutoUpdater::setUpdaterOptions([
            'loc' => GeoIp2::getDbIpLiteUrl(),
            'period' => GeoIP2AutoUpdater::SCHEDULE_PERIOD_MONTHLY,
        ]);
        StaticContainer::get(GeoIP2AutoUpdater::class)->update();
        $this->log('DBIP / GeoIP 2 (Php) enabled with monthly database updates');
    }


    /**
       * Initiate DB connection.
       */
    protected function initDBConnection()
    {

        $config_from_file = $this->fileconfig;
        if (isset($config_from_file->Config)) {
            $fileconfig = $config_from_file->Config;
        }

        $config = $this->config;
        $options = $this->options;


        if (isset($options)) {
            if (isset($options['db-username'])) {
                $config->database['username'] = $options['db-username'];
            }
            if (isset($options['db-pass'])) {
                $config->database['password'] = $options['db-pass'];
            }
            if (isset($options['db-host'])) {
                $config->database['host'] = $options['db-host'];
            }
            if (isset($options['db-port'])) {
                $config->database['port'] = $options['db-port'];
            }
            if (isset($options['db-name'])) {
                $config->database['dbname'] = $options['db-name'];
            }
            if (isset($options['db-prefix'])) {
                $config->database['tables_prefix'] = $options['db-prefix'];
            }
            if (isset($options['db-adapter'])) {
                $config->database['adapter'] = $options['db-adapter'];
            }
            if (isset($options['db-collation'])) {
                $config->database['collation'] = $options['db-collation'];
            }
            if (isset($options['db-charset'])) {
                $config->database['charset'] = $options['db-charset'];
            }
            // SSL/TLS options.
            $sslOptionMap = [
                'db-enable-ssl' => 'enable_ssl',
                'db-ssl-ca' => 'ssl_ca',
                'db-ssl-cert' => 'ssl_cert',
                'db-ssl-key' => 'ssl_key',
                'db-ssl-ca-path' => 'ssl_ca_path',
                'db-ssl-cipher' => 'ssl_cipher',
                'db-ssl-no-verify' => 'ssl_no_verify',
            ];
            foreach ($sslOptionMap as $optionKey => $configKey) {
                if (isset($options[$optionKey]) && $options[$optionKey] !== '') {
                    $config->database[$configKey] = $options[$optionKey];
                }
            }
        }

        if (isset($fileconfig)) {
            if (isset($fileconfig['database'])) {
                $database = $fileconfig['database'];
                $keys = [
                    'tables_prefix',
                    'host',
                    'port',
                    'username',
                    'password',
                    'dbname',
                    'adapter',
                    'collation',
                    'charset',
                    'enable_ssl',
                    'ssl_key',
                    'ssl_cert',
                    'ssl_ca',
                    'ssl_ca_path',
                    'ssl_cipher',
                    'ssl_no_verify',
                ];
                foreach ($keys as $key) {
                    if (isset($database[$key])) {
                        $config->database[$key] = $database[$key];
                    }
                }
            }
        }


        if ($this->silent !== true) {
            $this->log('Initialising Database Connections');
        }


        if (isset($fileconfig['General'])) {
            $this->log('Setting');
            $general = $fileconfig['General'];
            if (isset($general['session_save_handler'])) {
                $config->General['session_save_handler'] = $general['session_save_handler'];
            } else {
                // defaults to database table.
                $config->General['session_save_handler'] = 'dbtable';
            }
            if (isset($general['salt'])) {
                $config->General['salt'] = $general['salt'];
            } else {
                $config->General['salt'] = Common::generateUniqId();
            }
        }
        // Tell Matomo that we are installing.
        $config->General['installation_in_progress'] = 1;
        // Connect to the database with retry timeout so any provisioning scripts & DB setup scripts are given a chance
        $retries = [10, 20, 30];
        foreach ($retries as $retry_timeout_index => $retry_timeout) {
            try {
                DbHelper::getDefaultCharset();
                break;
            } catch (\Exception $e) {
                $this->log(
                    "Database connection failed. Retrying in $retry_timeout seconds."
                );
                $this->log($e->getMessage());
                sleep($retry_timeout);
            }
        }

        // Save the config.
        $config->forceSave();
        Db::createDatabaseObject($config->database);
    }

    /**
       * Write an output log.
       * @param $text string
       */
    protected function log($text)
    {
        if ($this->silent === true) {
            return 0;
        } else {
            $datestamp = '';
            if ($this->timestamp == true) {
                $datestamp = '[' . date("Y-m-d H:i:s") . '] ';
            }
            $this->output->writeln("<info>$datestamp$text</info>");
        }
    }


    /**
     * Creates core database tables.
     */
    protected function tableCreation()
    {
        $this->log('Create Matomo core tables');
        $tablesInstalled = DbHelper::getTablesInstalled();
        if (count($tablesInstalled) === 0) {
            DbHelper::createTables();
            DbHelper::createAnonymousUser();
            DbHelper::recordInstallVersion();
            $this->updateComponents();
            Updater::recordComponentSuccessfullyUpdated('core', Version::VERSION);
        }
        // Plugin tables (e.g. ScheduledReports' report table) must exist before
        // the super user is created, as plugins listen to UsersManager.createUser.
        Manager::getInstance()->installLoadedPlugins();
    }

    /**
     * Returns the first user from the options, which the install file overrides.
     *
     * @return array{username: string, pass: string, email: string}
     * @throws \InvalidArgumentException if no password is given: there is no default one
     */
    private function resolveFirstUser(): array
    {
        $fileconfig = $this->fileconfig->Config ?? null;
        $options = $this->options ?? [];

        $user = [
            'username' => 'admin',
            'pass' => '',
            'email' => 'admin@example.com',
        ];
        foreach (['username' => 'first-user', 'email' => 'first-user-email', 'pass' => 'first-user-password'] as $key => $option) {
            if (!empty($options[$option])) {
                $user[$key] = $options[$option];
            }
        }
        foreach (array_keys($user) as $key) {
            if (isset($fileconfig['User'][$key])) {
                $user[$key] = $fileconfig['User'][$key];
            }
        }

        if ((string) $user['pass'] === '') {
            throw new \InvalidArgumentException(
                'A password for the first user is required: --first-user-pass, MATOMO_FIRST_USER_PASSWORD or "pass" under "User" in the install file.'
            );
        }

        return $user;
    }

    /**
     * Creates the first superuser.
     */
    protected function createSuperUser()
    {
        $user = $this->resolveFirstUser();

        $this->log('Creating Super user');

        Access::doAsSuperUser(
            function () use ($user) {
                $api = APIUsersManager::getInstance();
                if (!$api->userExists($user['username']) && !$api->userEmailExists($user['email'])) {
                    $api->addUser($user['username'], $user['pass'], $user['email']);
                    $api->setSuperUserAccess($user['username'], true);
                }
            }
        );
        $this->user = $user;
    }

    /**
     * Runs the updates of Matomo and its plugins that a database from before this install is
     * waiting for.
     *
     * @throws \Exception if an update failed
     */
    protected function updateExistingDatabase(): void
    {
        $result = $this->updateComponents();
        if (!is_array($result)) {
            $this->log('The database is up to date');
            return;
        }

        if (!empty($result['errors'])) {
            throw new \Exception('Updating the database failed: ' . implode(' ', $result['errors']));
        }
        foreach ($result['warnings'] ?? [] as $warning) {
            $this->log("Update warning: $warning");
        }
        $this->log('The database was updated');
    }

    /**
       * Update components if needed.
       *
       * @return mixed
       * @throws \Exception
       */
    protected function updateComponents()
    {
        $this->log('Updating Components');
        Access::getInstance();
        return Access::doAsSuperUser(function () {
            $updater = new Updater();
            $componentsWithUpdateFile = $updater->getComponentUpdates();

            if (empty($componentsWithUpdateFile)) {
                return false;
            }
            // Print per-migration progress like the core:update command does.
            if ($this->silent !== true) {
                $migrationCount = count($updater->getSqlQueriesToExecute());
                $updater->addUpdateObserver(new CliUpdateObserver($this->output, $migrationCount));
            }
            $result = $updater->updateComponents($componentsWithUpdateFile);

            return $result;
        });
    }

    /**
     * Delete all cache data
     */
    private function deleteCache()
    {
        if ($this->silent !== true) {
            $this->output->writeln("<info>Deleting <comment>cache</comment></info>");
        }

        Filesystem::deleteAllCacheOnUpdate();
    }


    protected function installPlugins()
    {

        $config = $this->config;
        $installed_plugins = $config->PluginsInstalled;
        $fileconfig = false;
        $options = $this->options;
        $option_plugins = $options['plugins'];

        $config_from_file = $this->fileconfig;
        if (isset($config_from_file->Config)) {
            $fileconfig = $config_from_file->Config;
        }
        if (!empty($fileconfig['PluginsInstalled'])) {
            $installplugins = $fileconfig['PluginsInstalled'];
        } elseif (!empty($option_plugins)) {
            $installplugins = array_filter(array_map('trim', explode(',', $option_plugins)));
        } elseif (!empty(($this->config->PluginsInstalled['PluginsInstalled']))) {
            foreach ($this->config->PluginsInstalled['PluginsInstalled'] as $plugin) {
                if (is_string(($plugin))) {
                    $installplugins[] = $plugin;
                }
            }
        }
        if (!empty($installplugins)) {
            $install_tag_manager = false;
            foreach ($installplugins as $plugin) {
                if ($plugin == 'TagManager') {
                        $install_tag_manager = true;
                        unset($plugin);
                }
                if (isset($plugin)) {
                    Manager::getInstance()->activatePlugin($plugin);
                    $this->log("Activated $plugin");
                }
            }
            Manager::getInstance()->loadPluginTranslations();
            Manager::getInstance()->loadActivatedPlugins();
            Manager::getInstance()->installLoadedPlugins();
            $config->PluginsInstalled['PluginsInstalled'] = $installplugins;
            if ($install_tag_manager == true) {
                $dao = new ContainersDao();
                $dao->install();
                $this->log("Activated TagManager (needs to be activated in UI)");
            }
        }
    }


    protected function unInstallPlugins()
    {

        $config = $this->config;
        $pluginsInstalled = $config->PluginsInstalled;

        Manager::getInstance()->loadActivatedPlugins();
        $activated = Manager::getInstance()->getActivatedPlugins();

        $all_active = array_unique(array_merge($pluginsInstalled, $activated), SORT_REGULAR);

        $fileconfig = false;
        if (isset($this->fileconfig)) {
            $config_from_file = $this->fileconfig;
            if (isset($config_from_file->Config)) {
                $fileconfig = $config_from_file->Config;
            }
            if (isset($fileconfig['PluginsUnInstalled'])) {
                $uninstallplugins = $fileconfig['PluginsUnInstalled'];
            }
            if (isset($uninstallplugins)) {
                foreach ($uninstallplugins as $plugin) {
                    if (in_array($plugin, $all_active)) {
                        (new PluginUninstaller())->uninstall($plugin);
                        $this->log("Deactivated $plugin");
                    }
                }
            }
        }
    }

    /**
     *
     */
    protected function writeConfig()
    {
        $fileconfig = false;
        if (isset($this->fileconfig)) {
            $config_from_file = $this->fileconfig;
            if (isset($config_from_file->Config)) {
                $fileconfig = $config_from_file->Config;
                $configarray =  $fileconfig['Config'];
                if (isset($configarray)) {
                    foreach ($configarray as $key => $values) {
                        foreach ($values as $setting => $value) {
                            $config_write = new ConfigManipulation($this->config);
                            $config_write->saveConfig("$key", "$setting", "$value");
                        }
                    }
                }
            }
        }
    }

    /**
     * Finishes the installation. Removes 'installation_in_progress' in
     * the config file, do some uninstall/install on problematic plugins and updates core.
     */
    protected function finish()
    {
        $config = $this->config;
        $this->log('Finalising...');

        unset(
            $config->General['installation_in_progress']
        );

        $config->forceSave();
        $this->log("<comment>We are done! Welcome to Matomo!</comment>");
    }

    /**
     * Records the Matomo version a user used when installing this Matomo for the first time
     */
    public static function recordInstallVersion()
    {
        Schema::getInstance()->recordInstallVersion();
    }


    /**
     * Save language selection in session-store
     */
    public function saveLanguage($lang)
    {
        $language = $lang;
        LanguagesManager::setLanguageForSession($language);
    }


    private function login()
    {
        $this->log("Now you can login with user <comment>{$this->user['username']}</comment> and the password that was given.");
    }
}
