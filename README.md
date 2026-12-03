# Extra Tools (for Matomo)

[![PHPCS check](https://github.com/Digitalist-Open-Cloud/Matomo-Plugin-ExtraTools/actions/workflows/phpcs.yaml/badge.svg)](https://github.com/Digitalist-Open-Cloud/Matomo-Plugin-ExtraTools/actions/workflows/phpcs.yaml)
[![Tests with Helm chart](https://github.com/Digitalist-Open-Cloud/Matomo-Plugin-ExtraTools/actions/workflows/kind-e2e.yaml/badge.svg)](https://github.com/Digitalist-Open-Cloud/Matomo-Plugin-ExtraTools/actions/workflows/kind-e2e.yaml)
[![Semgrep OSS scan](https://github.com/Digitalist-Open-Cloud/Matomo-Plugin-ExtraTools/actions/workflows/semgrep.yaml/badge.svg)](https://github.com/Digitalist-Open-Cloud/Matomo-Plugin-ExtraTools/actions/workflows/semgrep.yaml)
[![Test plugin with Matomo](https://github.com/Digitalist-Open-Cloud/Matomo-Plugin-ExtraTools/actions/workflows/matomo.yaml/badge.svg)](https://github.com/Digitalist-Open-Cloud/Matomo-Plugin-ExtraTools/actions/workflows/matomo.yaml)
[![PHPStan check](https://github.com/Digitalist-Open-Cloud/Matomo-Plugin-ExtraTools/actions/workflows/phpstan.yaml/badge.svg)](https://github.com/Digitalist-Open-Cloud/Matomo-Plugin-ExtraTools/actions/workflows/phpstan.yaml)

Some extra cli commands to help with maintaining Matomo. Also providing an phpinfo page in the admin part.
Introducing new console commands:

- `archive:list`
- `extra:bootstrap`
- `extra:clear-external-cache`
- `extra:config:get`
- `database:backup`
- `database:create`
- `database:drop`
- `database:import`
- `logger:delete`
- `logger:show`
- `matomo:install`
- `segment:admin`
- `segment:list`
- `segment:save`
- `site:add`
- `site:delete`
- `site:list`
- `site:url`
- `visits:get`
- `customdimensions:configure-new-dimension`

## Background

The main reason to doing this plugin was to get automatic installs to work with Matomo, including automatic updates -
and version controlled deliveries with configuration in json or yaml.

## Known bugs

Adding a site as part of `matomo:install` is currently broken, but you could just after the command run the `site:add` command:

```sh
./console site:add --name=Foo --urls=https://foo.bar
```

## Dependencies

PHP 8.2 or later.

### On host

- mysql-client or mariadb-client (for database tasks)
- PHP json extension

### PHP packages

The plugin uses `symfony/process` and `symfony/yaml`. Current Matomo versions ship both. On a
Matomo that does not, run `composer install --no-dev` in the plugin folder.

## Install

Git clone the plugin into your plugins folder:

```sh
git clone https://github.com/digitalist-se/extratools.git ExtraTools
```

## Config

Activate ExtraTools - in UI, or better - in the console:

```sh
console plugin:activate ExtraTools
```

Set up a db backup path, use the console (use the path you desire):

```sh
./console config:set 'ExtraTools.db_backup_path="/var/www/html/tmp"'
```

Or add it manually to config.ini.php:

```php
[ExtraTools]
db_backup_path = "/var/www/html/tmp"
```

### Database SSL/TLS

The database commands (`database:backup`, `database:create`, `database:drop`,
`database:import`) shell out to the `mysql`/`mysqldump`/`mysqladmin` clients. `database:backup` uses
`mariadb-dump` where there is no `mysqldump`. To
connect over SSL/TLS they read the same SSL keys Matomo uses in the `[database]`
section of `config.ini.php`:

```php
[database]
enable_ssl = 1
ssl_ca = "/etc/ssl/certs/ca-certificates.crt"
ssl_cert = "/path/to/client-cert.pem"
ssl_key = "/path/to/client-key.pem"
ssl_ca_path = "/etc/ssl/certs"
ssl_cipher = ""
ssl_no_verify = 1
```

Only `enable_ssl` is required to turn SSL on; the remaining keys are optional.
Set `ssl_no_verify = 1` to require encryption without verifying the server
certificate. The settings are written to a temporary client option file, and
client specific options use the `loose-` prefix so they work with both the
MySQL and MariaDB command line clients.

For `matomo:install`, the same keys can be supplied via command line options
(`--db-enable-ssl`, `--db-ssl-ca`, `--db-ssl-cert`, `--db-ssl-key`,
`--db-ssl-ca-path`, `--db-ssl-cipher`, `--db-ssl-no-verify`), environment
variables, or the `database` section of an install file.

## Commands

### `archive:list`

Gets al list of ongoing or scheduled core archivers, if such exist.

### `extra:bootstrap`

Bootstraps Matomo (config, DI container, plugins) and warms the tracker cache
(general plus per-site attributes). Use `--idsite` to warm specific sites, or
`--skip-sites` to only warm the general cache.

### `extra:clear-external-cache`

Clears Matomo's cache entries from the configured external (Redis) cache
backend using `SCAN`/`DEL` instead of `FLUSHDB`. Use this when the regular
`cache:clear` appears to not clear the cache — this happens when Redis is
shared with other applications or the hosting provider disables/restricts
`FLUSHDB`/`FLUSHALL`. Because it only deletes Matomo's own `matomocache_*`
and `eagercache-*` keys, it is safe to run even if QueuedTracking's Redis
queue (`trackingQueueV1*`/`QueuedTrackingLock*` keys) shares the same
`database` as the cache — unlike `cache:clear` or a manual `redis-cli
flushdb`, which would wipe the queue too. Does nothing (and exits
successfully) if Redis is not the configured cache backend.

### `extra:config:get`

Gets a section config.
@todo - make this more like config:set - so you have more options.

### `database:backup`

Backups the db.

### `database:create`

Creates the db defined i config.ini.php.
Adding the --force flag stops the command for asking questions.

### `database:drop`

Drops the db defined i config.ini.php - backup first if needed.
Adding the --force flag stops the command for asking questions.

### `database:import`

Imports the database dump given with `--backup-path` to the database defined in config.ini.php,
so if you already have a installation - it overwrites it.

### `logger:delete`

Removes logging entries from the DB, that is the internal logging in Matomo, not visits on sites.

### `logger:show`

Show logging and query entries of logs from the database, output could be exported to CSV.

### `matomo:install`

To use matomo:install, you need ExtraTools to always be enabled, add `always_load_commands_from_plugin=ExtraTools` to `common.config.ini.php`.

Here is how we do it in ad docker image build:

```sh
    echo "[General]" > /var/www/html/config/common.config.ini.php; \
    echo "always_load_commands_from_plugin=ExtraTools" >> /var/www/html/config/common.config.ini.php; \
```

Installs Matamo. Wipes the current installation - as default it uses settings in
your config.ini.php file - but all values could be overridden with arguments or
environment variables.

Add `--setup-geoip2` to enable **DBIP / GeoIP 2 (Php)**, like the web installation
wizard's automatic geolocation setup:

```sh
./console matomo:install --install-file=install.json --setup-geoip2
```

This downloads the free DB-IP Lite city database, selects the PHP geolocation provider,
and configures monthly database updates through Matomo's scheduled tasks. The initial
download runs before installation finishes; a failed download fails the command.
Matomo must have Internet access, a writable geolocation database directory, and the
`UserCountry` and `GeoIp2` plugins activated (not listed in `PluginsUnInstalled`).
Alternatively, add `"setup-geoip2": true` at the top level of the install JSON file:

```json
{
    "setup-geoip2": true
}
```

The file setting must be a JSON boolean and overrides the CLI flag. Set it to `false`
to skip setup even when the flag is supplied. When neither enables setup, existing
geolocation settings are left unchanged.

If you have a license for Matomo Premium plugins, set the environment variable `MATOMO_LICENSE` with the correct
license token. The environment variable is set as a normal environment variable, in shell using export, in a
docker-compose file, the environment array etc. If the variable is set, Matomo will have the license key set on install.

### `segment:admin`

Administration of segments, only options right now is to delete or activate a segment, a deleted segment could later be activated again.

### `segment:list`

List all segments, with ID, definition, date created and latest updated.

### `segment:save`

Adds a segment, or changes one when `--id` is given. A change that Matomo refuses, such as a
definition it cannot read, is printed and the command returns a failure code.

```sh
./console segment:save --name="Swedish Firefox" --definition="browserCode==FF;countryCode==se"
./console segment:save --id=3 --name="Firefox in Sweden"
```

Options:

- `id` ID of the segment to change, as `segment:list` shows it. Without it a segment is added.
- `name` Name of the segment. Needed for a new segment.
- `definition` Definition of the segment, written as the `segment` parameter of the API. Needed for a new segment.
- `site` ID of the only site the segment is for, or `all`. A new segment is for all sites.
- `auto-archive` `true` to process the segment when archiving, `false` to process it when a report asks for it. A new segment has `false`. Matomo only allows `true` when archiving is not started by the browser.

When changing a segment, an option that is left out keeps its value. A segment added here is
seen by all users.

### `site:add`

Adds a new site to track. If a site with the same name already exists, no site is added.

A setting of the site is given with `--settings-value`, which can be repeated. A setting that
holds a list is written as JSON:

```sh
./console site:add --name=Foo --settings-value='Live.disable_visitor_log=1' \
  --settings-value='WebsiteMeasurable.excluded_referrers=["a.example","b.example"]'
```

### `site:delete`

Deletes a site with ID provided. If the site does not exist or cannot be deleted, the command
says why and fails.

### `site:list`

List sites, with the optional format argument - supported output is text(default), json and yaml.

### `site:url`

Adds one or more URLs to a site. If they cannot be added, the command says why and fails.

### `visits:get`

Get all archived visits, for one site or all. For a segment or all segments, for today, or another day etc.

### `customdimensions:configure-new-dimension`

Configure a new custom dimension. BETA.

### phpinfo page

Provides a phpinfo page in the admin section, for super users only. Access it via:
Administration → Extra Tools → Phpinfo.

This displays the PHP configuration information similar to `phpinfo()`. That includes
environment variables, which can hold passwords.

### Invalidated Archives

Lists invalidated archive entries from the database. This helps you see which archives
have been invalidated and need to be re-processed by the archiver. For super users only, as the
list covers every website. Access it via:
Administration → Extra Tools → Invalidations.

Shows the segment (or "All visits"), with the plugin in brackets when the entry is for one
plugin only, the period type, dates, and when it was invalidated.

#### Requirements

Matomo needs a MySQL/MariaDB host, with a user setup that is allowed to drop
that db.
The first user is created as a super user and it is need to have one to
set up Matomo. If you do not add values in environment variables or options to
matomo:install command, the user is named `admin`. There is no default password:
give one with `--first-user-pass`, `MATOMO_FIRST_USER_PASSWORD` or the install file.

With `--do-not-drop-db` the database is used as it is: it is neither dropped nor created,
and the `mysql` client is not needed. Use it when the database is made for you, as in a
pipeline. In an empty database the tables are created. In a database that is already in use,
for example when Matomo is updated, the updates of Matomo and its plugins that the database
is waiting for are run as well.
Matomo also creates a first site to track, this also has default values that
you could override with environment variables or options.

You could also use a json-file for configuration - like all the above
mentioned - and for installing plugins. An example json-file could be found in
the docs folder for this plugin.

#### Environment variables

Supported default environment variables from the official Matomo docker container:

```sh
MATOMO_DATABASE_HOST
MATOMO_DATABASE_PORT
MATOMO_DATABASE_TABLES_PREFIX
MATOMO_DATABASE_USERNAME
MATOMO_DATABASE_PASSWORD
MATOMO_DATABASE_DBNAME
MATOMO_DATABASE_ADAPTER
```

Non-default:

```sh
MATOMO_DATABASE_COLLATION
MATOMO_DATABASE_CHARSET
MATOMO_DATABASE_ENABLE_SSL
MATOMO_DATABASE_SSL_CA
MATOMO_DATABASE_SSL_CERT
MATOMO_DATABASE_SSL_KEY
MATOMO_DATABASE_SSL_CA_PATH
MATOMO_DATABASE_SSL_CIPHER
MATOMO_DATABASE_SSL_NO_VERIFY
```

These could be overridden with (historical reasons):

```sh
MATOMO_DB_HOST
MATOMO_DB_PREFIX
MATOMO_DB_USERNAME
MATOMO_DB_PASSWORD
MATOMO_DB_NAME
MATOMO_DB_COLLATION
MATOMO_DB_CHARSET
```

Other environment variables:

```sh
MATOMO_FIRST_USER_NAME
MATOMO_FIRST_USER_EMAIL
MATOMO_FIRST_USER_PASSWORD

MATOMO_FIRST_SITE_NAME
MATOMO_FIRST_SITE_URL

MATOMO_LOG_TIMESTAMP (1)
```

#### Installation preparation

If you have a config.ini.php in the config dir - delete it.
Run:

```sh
console plugin:activate ExtraTools
```

Then follow one of the Examples below.

#### Example install 1 (recommended)

```sh
console matomo:install --install-file=install.json
```

#### Example install 2

```sh
console matomo:install --db-username=myuser --db-pass=password \
  --db-host=localhost --db-port=3306 --db-name=matomo --first-site-name=Foo \
  --first-site-url=https//foo.bar --first-user='Mr Foo Bar' \
  --first-user-email=foo@bar.com --first-user-pass=secret
```

#### Example install 3

Using environment variables, docker-compose.yml example.

```sh
environment:
      - MATOMO_DB_USERNAME=myuser
      - MATOMO_DB_PASSWORD=secret
      - MATOMO_DB_HOST=mysql
      - MATOMO_DB_PORT=3306
      - MATOMO_DB_NAME=matomo
      - MATOMO_FIRST_USER_NAME=Mr Foo Bar
      - MATOMO_FIRST_USER_EMAIL=foo@bar.com
      - MATOMO_FIRST_USER_PASSWORD=secret
      - MATOMO_FIRST_SITE_NAME=Foo
      - MATOMO_FIRST_SITE_URL=https://foo.bar
```

#### Order of values

Highest number = takes over. If you have you mysql server settings in environment
variables and provide the option --db-username=myuser, the latter is used for the
db username.

1. config.ini.php (created when you install the first time)
2. Environment variable
3. Option (matomo:install --db-username=myuser)
4. File overrides (matom-install --install-file=install.json)

## CAUTION!

- `matamo:install` wipes your current installation.
- `database:drop` - as it says - drops the entire db, make a backup first if you
  want to save you data, and check if it's ok.
- `database:import` - writes over your current database.
- `site:delete` - really deletes a site you have setup in Matomo.

This plugin comes with **no** guarantees. But it's free and open source.
So, let's make it better!

## Tested together with Matomo Helm chart

As the ExtraTools plugin is important part of our [Matomo Helm chart](https://github.com/Digitalist-Open-Cloud/matomo-kubernetes), new versions of this plugin are tested together with the latest release of the Helm chart with Github actions.


## Version supported

This plugin requires Matomo >= 5.1.0, < 6.0.0-b1.

## Thank you!

This plugin is based on work done by [Ben Evans](https://github.com/nebev) in
https://github.com/nebev/piwik-cli-setup, and also reusing code in Matomo
core.

## License

Copyright (C) Digitalist Open Cloud <cloud@digitalist.com>

This program is free software: you can redistribute it and/or modify it under the terms of the GNU General Public License as published by the Free Software Foundation, either version 3 of the License, or (at your option) any later version.

This program is distributed in the hope that it will be useful, but WITHOUT ANY WARRANTY; without even the implied warranty of MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the GNU General Public License for more details.

You should have received a copy of the GNU General Public License along with this program.  If not, see <https://www.gnu.org/licenses/>.
