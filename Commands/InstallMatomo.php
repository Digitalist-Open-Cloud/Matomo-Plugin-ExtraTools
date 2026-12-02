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

namespace Piwik\Plugins\ExtraTools\Commands;

use Piwik\Plugin\ConsoleCommand;
use Piwik\Plugins\ExtraTools\Lib\Drop;
use Piwik\Plugins\ExtraTools\Lib\Create;
use Piwik\Common;
use stdClass;
use Piwik\Plugins\ExtraTools\Lib\Install;
use Piwik\Plugins\ExtraTools\Lib\Defaults;

/**
 * This class lets you define a new command. To read more about commands have a look at our Piwik Console guide on
 * http://developer.piwik.org/guides/piwik-on-the-command-line
 *
 * As Piwik Console is based on the Symfony Console you might also want to have a look at
 * http://symfony.com/doc/current/components/console/index.html
 */
class InstallMatomo extends ConsoleCommand
{
    public bool $silent;

    /**
     * This methods allows you to configure your command. Here you can define the name and description of your command
     * as well as all options and arguments you expect when executing it.
     */
    protected function configure()
    {

        $HelpText = 'The <info>%command.name%</info> command will install Matomo.
<comment>Samples:</comment>
Example:
<info> %command.name% --install-file=install.json</info>
<info>
 See more examples in README.md
</info>
  ';
        $this->setHelp($HelpText);
        $this->setName('matomo:install');
        $this->setDescription('Install Matomo');
        $this->addRequiredValueOption(
            'install-file',
            null,
            'Install from this file'
        );
        $this->addOptionalValueOption(
            'first-user',
            null,
            'First user name',
            $this->defaults()->firstSiteUserName()
        );
        $this->addOptionalValueOption(
            'first-user-email',
            null,
            'First user email',
            $this->defaults()->firstSiteUserEmail()
        );
        $this->addOptionalValueOption(
            'first-user-pass',
            null,
            'First user password',
            $this->defaults()->firstSiteUserPass()
        );
        $this->addOptionalValueOption(
            'first-site-name',
            null,
            'First site name',
            $this->defaults()->firstSiteName()
        );
        $this->addOptionalValueOption(
            'first-site-url',
            null,
            'First site url',
            $this->defaults()->firstSiteUrl()
        );
        $this->addOptionalValueOption(
            'db-username',
            null,
            'DB user name',
            $this->defaults()->dbUser()
        );
        $this->addOptionalValueOption(
            'db-pass',
            null,
            'DB password',
            $this->defaults()->dbPass()
        );
        $this->addOptionalValueOption(
            'db-host',
            null,
            'DB host',
            $this->defaults()->dbHost()
        );
        $this->addOptionalValueOption(
            'db-port',
            null,
            'DB port',
            $this->defaults()->dbPort()
        );
        $this->addOptionalValueOption(
            'db-name',
            null,
            'DB name',
            $this->defaults()->dbName()
        );
        $this->addOptionalValueOption(
            'db-prefix',
            null,
            'DB tables prefix',
            $this->defaults()->dbPrefix()
        );
        $this->addOptionalValueOption(
            'db-adapter',
            null,
            'DB adapter',
            $this->defaults()->dbAdapter()
        );
        $this->addOptionalValueOption(
            'db-collation',
            null,
            'DB collation',
            $this->defaults()->dbCollation()
        );
        $this->addOptionalValueOption(
            'db-charset',
            null,
            'DB charset',
            $this->defaults()->dbCharset()
        );
        $this->addOptionalValueOption(
            'db-enable-ssl',
            null,
            'Enable SSL/TLS for the database connection',
            $this->defaults()->dbEnableSsl()
        );
        $this->addOptionalValueOption(
            'db-ssl-ca',
            null,
            'Path to the SSL CA certificate',
            $this->defaults()->dbSslCa()
        );
        $this->addOptionalValueOption(
            'db-ssl-cert',
            null,
            'Path to the SSL client certificate',
            $this->defaults()->dbSslCert()
        );
        $this->addOptionalValueOption(
            'db-ssl-key',
            null,
            'Path to the SSL client key',
            $this->defaults()->dbSslKey()
        );
        $this->addOptionalValueOption(
            'db-ssl-ca-path',
            null,
            'Path to a directory of trusted SSL CA certificates',
            $this->defaults()->dbSslCaPath()
        );
        $this->addOptionalValueOption(
            'db-ssl-cipher',
            null,
            'List of permissible SSL ciphers',
            $this->defaults()->dbSslCipher()
        );
        $this->addOptionalValueOption(
            'db-ssl-no-verify',
            null,
            'Do not verify the database server certificate',
            $this->defaults()->dbSslNoVerify()
        );
        $this->addOptionalValueOption(
            'plugins',
            null,
            'Plugins to install (comma separated)',
            $this->defaults()->plugins()
        );
        $this->addNoValueOption(
            'setup-geoip2',
            null,
            'Download DB-IP Lite, enable DBIP / GeoIP 2 (Php) and configure monthly updates'
        );
        $this->addNoValueOption(
            'timestamp',
            null,
            'Adds timestamp to the log'
        );
        $this->addNoValueOption(
            'do-not-drop-db',
            null,
            'Use the database as it is: do not drop and create it. The mysql client is then not needed'
        );
        $this->addNoValueOption(
            'force',
            null,
            'force installing without asking',
            null
        );
        $this->addNoValueOption(
            'silent',
            null,
            'do not ouput anything',
            null
        );
    }

    /**
     * Execute the command like: ./console install:install-matomo
     */
    protected function doExecute(): int
    {
        $input = $this->getInput();
        $output = $this->getOutput();
        $file = $input->getOption('install-file');
        $first_user = $input->getOption('first-user');
        $first_user_email = $input->getOption('first-user-email');
        $first_user_password = $input->getOption('first-user-pass');
        $first_site_name = $input->getOption('first-site-name');
        $first_site_url = $input->getOption('first-site-url');
        $db_username = $input->getOption('db-username');
        $db_pass = $input->getOption('db-pass');
        $db_host = $input->getOption('db-host');
        $db_port = $input->getOption('db-port');
        $db_name = $input->getOption('db-name');
        $db_prefix = $input->getOption('db-prefix');
        $db_adapter = $input->getOption('db-adapter');
        $db_collation = $input->getOption('db-collation');
        $db_charset = $input->getOption('db-charset');
        $db_enable_ssl = $input->getOption('db-enable-ssl');
        $db_ssl_ca = $input->getOption('db-ssl-ca');
        $db_ssl_cert = $input->getOption('db-ssl-cert');
        $db_ssl_key = $input->getOption('db-ssl-key');
        $db_ssl_ca_path = $input->getOption('db-ssl-ca-path');
        $db_ssl_cipher = $input->getOption('db-ssl-cipher');
        $db_ssl_no_verify = $input->getOption('db-ssl-no-verify');
        $plugins = $input->getOption('plugins');
        $timestamp = $input->getOption('timestamp') ? true : false;
        $dontdropdb = $input->getOption('do-not-drop-db') ? true : false;
        $force = $input->getOption('force');
        $silent = $input->getOption('silent');
        $this->silent = $silent;

        $env_timestamp = $this->defaults()->timestamp();
        if ($env_timestamp == true) {
            $timestamp = $env_timestamp;
        }

        $file_config = $this->fileConfig($file);

        $options = [
            'first-user' => $first_user,
            'first-user-email' => $first_user_email,
            'first-user-password' => $first_user_password,
            'first-site-name' => $first_site_name,
            'first-site-url' => $first_site_url,
            'db-username' => $db_username,
            'db-pass' =>  $db_pass,
            'db-host' => $db_host,
            'db-port' => $db_port,
            'db-name' => $db_name,
            'db-prefix' => $db_prefix,
            'db-adapter' => $db_adapter,
            'db-collation' => $db_collation,
            'db-charset' => $db_charset,
            'db-enable-ssl' => $db_enable_ssl,
            'db-ssl-ca' => $db_ssl_ca,
            'db-ssl-cert' => $db_ssl_cert,
            'db-ssl-key' => $db_ssl_key,
            'db-ssl-ca-path' => $db_ssl_ca_path,
            'db-ssl-cipher' => $db_ssl_cipher,
            'db-ssl-no-verify' => $db_ssl_no_verify,
            'timestamp' => $timestamp,
            'plugins' => $plugins,
            'setup-geoip2' => $input->getOption('setup-geoip2'),
            'do-not-drop-db' => $dontdropdb,
            'silent' => $silent
        ];

        $config = [
            'db_host' => $db_host,
            'db_port' => $db_port,
            'db_user' => $db_username,
            'db_pass' => $db_pass,
            'db_name' => $db_name,
            'db_adapter' => $db_adapter,
            'db_collation' => $db_collation,
            'db_charset' => $db_charset,
        ];
        // SSL settings for the drop/create commands (only non-empty ones).
        $ssl = [
            'enable_ssl' => $db_enable_ssl,
            'ssl_ca' => $db_ssl_ca,
            'ssl_cert' => $db_ssl_cert,
            'ssl_key' => $db_ssl_key,
            'ssl_ca_path' => $db_ssl_ca_path,
            'ssl_cipher' => $db_ssl_cipher,
            'ssl_no_verify' => $db_ssl_no_verify,
        ];
        foreach ($ssl as $ssl_key => $ssl_value) {
            if ($ssl_value !== null && $ssl_value !== '') {
                $config[$ssl_key] = $ssl_value;
            }
        }

        if ($force === false) {
            $question = 'Are you really sure you would like to install Matomo - '
                        . 'if you have an installation already, it will be wiped? ';
            if (!$this->askForConfirmation($question, false)) {
                return self::SUCCESS;
            } else {
                $force = true;
            }
        }

        if ($force === true) {
            if ($dontdropdb === false) {
                $drop = new Drop($config, $output, $this->silent);
                $drop->execute();
                $create = new Create($config, $output, $this->silent);
                $create->execute();
            }
            $install = new Install($options, $output, $file_config);
            if ($this->silent !== true) {
                $output->writeln("<info><comment>Installing Matomo</comment></info>");
            }
            $install->execute();
        }
        return self::SUCCESS;
    }

    private function readconf($file)
    {
        $json = json_decode(
            file_get_contents($file),
            true
        );

        if (Common::hasJsonErrorOccurred()) {
            $this->log("<error> " .  Common::getLastJsonError() . "</error>");
            throw new \Exception(sprintf(
                'Not able to read file %s: %s',
                $file,
                Common::getLastJsonError()
            ));
        }
        return $json;
    }

    private function fileConfig($file)
    {
        if ($file !== null && file_exists($file)) {
            $config = new stdClass();
            $config->Config = $this->readconf($file);
            return $config;
        }
        return false;
    }

    /**
     * Write an output log.
     * @param $text string
     */
    protected function log($text)
    {
        $this->getOutput()->writeln("<info>$text</info>");
    }

    /**
     * Gets defaults config.
     * @return Defaults
     */
    public function defaults()
    {
        return new Defaults();
    }
}
