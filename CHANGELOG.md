# Changelog

## [6.1.0] - 2026-12-26

## Added

- What versions 5.4.6 to 5.4.9 added, changed and fixed, listed under those versions below.

## [6.0.0] - 2026-12-14

## Changed

- Requires Matomo 6.

## Fixed

- `visits:get` says that there are no sites when Matomo has none, where it failed before.

## [5.4.9] - 2026-12-05

## Fixed

- `matomo:install` creates the first site when a name for it is given.
- `matomo:install` no longer fails with "Table 'custom_dimensions' doesn't exist" when it creates the first site of a new installation.
- `matomo:install` no longer ends with a warning when the install file has no `Config` section.

## [5.4.8] - 2026-12-05

## Added

- The "Invalidations" page shows how many invalidations wait and how long the oldest has waited, how many are in progress, the time since the last archiving run, and counts by website, period and segment.
- The start page of Extra Tools links to each page with a line about what it shows.
- Pages under Administration → Extra Tools, for super users: "PHP caches" (OPcache and APCu), "Performance check" (settings that make a user wait for archiving), "Database queries" (what runs in the database now), "Website activity" (websites without recent visits) and "Accounts" (super users without two-factor authentication, users not seen for 90 days, app tokens never used or without expiry).

## Changed

- The start page, the documentation and the phpinfo page look like the other pages of the plugin.
- The documentation page and `docs/index.md` have what the README has: every command and every page.

## [5.4.7] - 2026-12-05

## Fixed

- The "Invalidations" page shows the 500 invalidations that have waited longest and tells how many there are, instead of loading every one, which took minutes and much memory on a site with many of them.

## [5.4.6] - 2026-12-04

## Added

- A "Redis cache" page under Administration → Extra Tools, for super users: hit rate, hits and misses, keys, memory, and evicted and expired keys of the Redis or Valkey server that holds Matomo's cache.

## [5.4.5] - 2026-11-25

## Added

- `segment:save` to add a segment, or change the name, definition, site or archiving of one.

## Fixed

- `segment:list` shows whether a segment is active, which sites it is for and how it is processed. Every segment was listed as deleted.
- `database:backup` works with the `mysqldump` of MySQL 8 against a MariaDB server.
- `database:backup` uses `mariadb-dump` where there is no `mysqldump`, as in the newer images of MariaDB.
- `site:add --settings-value` takes a setting that holds a list as JSON, like `Plugin.setting=["a","b"]`.

## [5.4.0] - 2026-11-21

## Security

- The phpinfo page and the `ExtraTools.getPhpInfo` API method need super user access. They were open to the admin of any website, and phpinfo shows environment variables, which can hold passwords.
- The Invalidations page needs super user access, as it lists every website.
- `matomo:install` has no default password for the first user any more, and no longer prints the password. **Breaking:** an install without `--first-user-pass`, `MATOMO_FIRST_USER_PASSWORD` or a password in the install file now stops with an error.
- `database:backup` runs `mysqldump` without a shell, the database name is checked before `database:create` and `database:drop` use it, and user and password are quoted in the client option file. A password with `#` was cut short before.
- The helper methods of the controller can no longer be requested as pages, and the segment lookup binds its value.
- `symfony/process`, `symfony/yaml`, PHPUnit and PHP_CodeSniffer are updated, and the TechDocs workflow is pinned to a commit.

## Fixed

- `matomo:install` on a database that is already in use, as when Matomo is updated, now runs the updates of Matomo and its plugins. Before, every plugin was recorded at the version of its new code, so its update scripts were skipped.
- `database:import` reads the dump. It also has no time limit any more, returns a failure code when the file cannot be read, and defaults the port to 3306.
- `site:delete` and `site:url` no longer report success when the action failed. They print the reason and return a failure code.
- The Invalidations page and `archive:list` name entries for a single plugin and for a deleted segment correctly.

## Changed

- PHP 8.2 or later is required, in `plugin.json` as it was in `composer.json`.
- The plugins of an install file's `PluginsUnInstalled` are uninstalled by Matomo's own plugin manager, with their files left in place as before. Deactivating them now fires Matomo's `PluginManager.pluginDeactivated` event.
- The start page and the Invalidations page are translated, in English and Swedish.
- Commands define their options with Matomo's helpers instead of Symfony classes. Option names, shortcuts and defaults are unchanged.

## Removed

- `Lib/CliManager.php`, a copy of Matomo's plugin manager.

## Added

- `extra:clear-external-cache` command to clear Matomo's cache entries from the external (Redis) cache backend without relying on `FLUSHDB`.

## [5.3.1] - 2026-07-26

## Fixed

- Fix for tagmanager

## [5.3.0] - 2026-07-25

## Fixed

- Rewrite of some parts of the plugin to reduce codebase and remove dead code.

## Added

- Tests together with Digitalist Open Cloud Helm chart for Matomo.

## [5.2.0] - 2026-07-25

### Added

- SSL/TLS support for the database commands (`database:backup`, `database:create`, `database:drop`, `database:import`) and `matomo:install`, using the `enable_ssl`, `ssl_ca`, `ssl_cert`, `ssl_key`, `ssl_ca_path`, `ssl_cipher` and `ssl_no_verify` keys from the `[database]` config, matching command line options and environment variables.

## [5.1.5] - 2025-07-25

### Changed

- [Email sending enabled after install](https://github.com/Digitalist-Open-Cloud/Matomo-Plugin-ExtraTools/pull/48), thanks @mbrodala
- [Ensure correct directory with composer/installers](https://github.com/Digitalist-Open-Cloud/Matomo-Plugin-ExtraTools/pull/53), thanks @mbrodala
- [Output "currency" in site:list command](https://github.com/Digitalist-Open-Cloud/Matomo-Plugin-ExtraTools/pull/52), thanks @mbrodala

## [5.1.4] - 2025-07-25

### Changed

- Use ControllerAdmin for admin links.

## [5.1.3] - 2025-02-21

### Changed

- `config:get` renamed to `extra:config:get`

## [5.1.2] - 2025-02-21

### Added

- Github actions for tests.

### Fixed

- Code formatting

## [5.1.1] - 2024-11-18

### Fixed

- Prevent duplicates via "site:add" by [mbrodala](https://github.com/mbrodala)

### Added

- License info on all files.

## [5.1.0] - 2024-10-28

### Added

- Support for collation and charset - as needed for Matomo 5.1.2

### Changed

- Drop and Create database functions.

## [5.0.8] - 2024-10-28

### Fixed

- Running "matomo:install" without "--force" fails: "getHelper can not be used" #41
- Missing tables after "matomo:install" #44

## [5.0.4] - 2024-08-30

### Added

- Marketplace cover

## [5.0.3] - 2024-04-08

### Removed

* Setting maintenance mode breaks, removing.

## [5.0.2] - 2024-04-08

### Added

* Extra Tools menu in Administration interface.
* Documentation page at Administration -> Extra Tools -> Documentation.

### Changed

* `phpinfo()` page moved to: Administration -> Extra Tools -> Phpinfo.
* Archive validations page moved to: Administration -> Extra Tools -> Invalidations.

### Removed

* Old changelog entries removed, to make it simpler to follow the new format. The old was also badly updated (sorry for that).
