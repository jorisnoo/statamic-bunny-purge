# Changelog

All notable changes to this project will be documented in this file.

## [0.6.3] - 2026-12-29

### Fixed

- Purges that wait in the queue for more than an hour are now sent. The one-hour retry window starts with the first attempt instead of when the purge is queued, so a busy or paused worker no longer fails them unsent.
- A purge-all also clears the homepage of a site in a subfolder. It sends `/fr` alongside `/fr/*`, because the wildcard alone misses the address without a trailing slash.

## [0.6.2] - 2026-12-02

### Fixed

- URLs that a wildcard in the same purge already covers are left out, and wildcards are sent first. A rule such as `/*` used to send every cached page as an exact URL before the wildcard that covers them, which took minutes behind the rate limit; it now costs one request.
- A site root is sent without its trailing slash. Bunny purges both forms the same, but charges the slashed one to the much smaller prefix bucket.
- A purge-all sends one wildcard per site, which also purges the site's base URL, instead of the base URL followed by the wildcard.

## [0.6.1] - 2026-11-19

### Fixed

- Send native Bunny purges as HTTPS POSTs with one encoded `url` query parameter and an `AccessKey` header. Custom gateways retain their existing JSON batching and authentication.
- Preserve successful progress when a native batch fails or takes too long for a worker. Inline purges respect same-bucket pacing and rate-limit cooldowns while still attempting the remaining URLs.

## [0.6.0] - 2026-11-19

### Fixed

- Purge full sites and resolved exact or wildcard rules, including Statamic 6 background refreshes and wildcard matches missing from the origin cache.
- Batch direct invalidations at request, command and worker boundaries. Separate exact and prefix batches, pace and retry them on persistent queues, and continue attempting remaining batches on inline queues after failures.
- Skip private assets, trim comma-separated container handles and purge the original Statamic-encoded URL on renames.

### Changed

- Authentication modes are case-insensitive. Unsupported `CDN_PURGE_AUTH_TYPE` values now fail without sending credentials; use `access_key` or `bearer`.

## [0.5.3](https://github.com/jorisnoo/statamic-bunny-purge/releases/tag/0.5.3) (2026-07-18)

### Features

- add toggle to disable site-wide purge on static cache clear ([ed9b611](https://github.com/jorisnoo/statamic-bunny-purge/commit/ed9b611337377e4c882c60b483f0ddc7f9746e66))
## [0.5.2](https://github.com/jorisnoo/statamic-bunny-purge/releases/tag/0.5.2) (2026-07-09)

### Features

- add CDN purge on asset save/delete and implement URL batching ([723fe88](https://github.com/jorisnoo/statamic-bunny-purge/commit/723fe88887292107bed228c34438998a398393cf))

### Bug Fixes

- implement lock expiration to prevent orphaned unique locks ([bc66f4a](https://github.com/jorisnoo/statamic-bunny-purge/commit/bc66f4a1c9c0d1eb3e24f2d3007a4fb527993779))

### Build System

- **deps:** bump actions/checkout from 6 to 7 ([2e244d8](https://github.com/jorisnoo/statamic-bunny-purge/commit/2e244d80536bdcfadcf28b94e1c50bd83cc1013e))

### Chores

- rename CI workflow to tests.yml, tidy metadata, add justfile ([2ddb6ee](https://github.com/jorisnoo/statamic-bunny-purge/commit/2ddb6eed556c3ffc8c18a0a044584f4b2f84839a))
## [0.5.1](https://github.com/jorisnoo/statamic-bunny-purge/releases/tag/0.5.1) (2026-03-31)

### Features

- purge CDN when assets are reuploaded ([11a5d9b](https://github.com/jorisnoo/statamic-bunny-purge/commit/11a5d9ba422a67366478e02d89339e1b5288c6ae))

### Chores

- remove workflows and expand dependency compatibility ([8385f13](https://github.com/jorisnoo/statamic-bunny-purge/commit/8385f13d116bcab1ca0ca5b0a6fc8c8ff61ae11b))
## [0.5.0](https://github.com/jorisnoo/statamic-bunny-purge/releases/tag/0.5.0) (2026-02-13)

### Code Refactoring

- move config to statamic.bunny-purge namespace and publish under statamic directory ([133580e](https://github.com/jorisnoo/statamic-bunny-purge/commit/133580e304a66f684ded5f0c1376ce10a3ad98c4))
## [0.4.0](https://github.com/jorisnoo/statamic-bunny-purge/releases/tag/0.4.0) (2026-02-11)

### Chores

- add Statamic v6 support in composer.json ([6ce1983](https://github.com/jorisnoo/statamic-bunny-purge/commit/6ce1983b59c58a05cf23fc4a09b85caf6493a87d))
## [0.3.2](https://github.com/jorisnoo/statamic-bunny-purge/releases/tag/0.3.2) (2026-02-09)

### Bug Fixes

- purge both exact base URL and wildcard per site when purging all ([514e1fa](https://github.com/jorisnoo/statamic-bunny-purge/commit/514e1faf59075b06e8fd0aca934c46114d02dda5))
- gh actions tests ([62f19fc](https://github.com/jorisnoo/statamic-bunny-purge/commit/62f19fcd4f7e5866ef379ea5af56c4010622367d))
## [0.3.1](https://github.com/jorisnoo/statamic-bunny-purge/releases/tag/0.3.1) (2026-02-08)

### Bug Fixes

- drop Laravel 11 support and make URL purge listener unique per URL ([4b0f9f5](https://github.com/jorisnoo/statamic-bunny-purge/commit/4b0f9f51205d289b421f45925fb39181d59ed024))

### Code Refactoring

- extract URL purge logic into a dedicated queued job ([57478a9](https://github.com/jorisnoo/statamic-bunny-purge/commit/57478a9ae1019b002dce2acea05cd48ad2c9a9b0))
## [0.3.0](https://github.com/jorisnoo/statamic-bunny-purge/releases/tag/0.3.0) (2026-02-08)

### Bug Fixes

- drop Laravel 11 support and make URL purge listener unique per URL ([4b0f9f5](https://github.com/jorisnoo/statamic-bunny-purge/commit/4b0f9f51205d289b421f45925fb39181d59ed024))
## [0.2.2](https://github.com/jorisnoo/statamic-bunny-purge/releases/tag/0.2.2) (2026-02-07)

### Code Refactoring

- use Statamic site URLs for purge-all instead of dedicated site_url config ([eb5726b](https://github.com/jorisnoo/statamic-bunny-purge/commit/eb5726b3ea9c9eb11b9eb3d274679caca0f1170d))
- replace provider enum with config-driven CDN purge supporting custom API URL and auth type ([887ffb8](https://github.com/jorisnoo/statamic-bunny-purge/commit/887ffb8a3f5d965f38ca9424221be46a8a9345d3))
## [0.2.1](https://github.com/jorisnoo/statamic-bunny-purge/releases/tag/0.2.1) (2026-02-06)

### Features

- add isEnabled check and skip event registration when API key is not configured ([e0c76e1](https://github.com/jorisnoo/statamic-bunny-purge/commit/e0c76e10f14af317e92a50729d8c1b1e73ae953b))

### Bug Fixes

- make PurgeAllOnStaticCacheCleared implement ShouldBeUnique to prevent duplicate queue jobs ([b94bd1a](https://github.com/jorisnoo/statamic-bunny-purge/commit/b94bd1ad53f6500b9143bbac7b541c89c591b9a2))

### Code Refactoring

- check API key via config instead of instantiating CdnPurgeService and add service provider tests ([8c18867](https://github.com/jorisnoo/statamic-bunny-purge/commit/8c18867f5c42abdab893e559660510a3ff7eb4a7))
- replace BunnyPurgeService with provider-based CdnPurgeService supporting multiple CDN providers ([ec1ddd0](https://github.com/jorisnoo/statamic-bunny-purge/commit/ec1ddd078b831fe30a0f6acb85ef8e766d7d57e3))

### Build System

- fix PHPStan configuration ([4def46a](https://github.com/jorisnoo/statamic-bunny-purge/commit/4def46a963b7c8b25a3335e9be3b012e627f4fab))
## [0.2.0](https://github.com/jorisnoo/statamic-bunny-purge/releases/tag/0.2.0) (2026-02-06)

### Features

- add isEnabled check and skip event registration when API key is not configured ([e0c76e1](https://github.com/jorisnoo/statamic-bunny-purge/commit/e0c76e10f14af317e92a50729d8c1b1e73ae953b))

### Bug Fixes

- make PurgeAllOnStaticCacheCleared implement ShouldBeUnique to prevent duplicate queue jobs ([b94bd1a](https://github.com/jorisnoo/statamic-bunny-purge/commit/b94bd1ad53f6500b9143bbac7b541c89c591b9a2))

### Code Refactoring

- replace BunnyPurgeService with provider-based CdnPurgeService supporting multiple CDN providers ([058ad3c](https://github.com/jorisnoo/statamic-bunny-purge/commit/058ad3cf39ee9f2f77a050d3cf3285f709cfe92d))

### Build System

- fix PHPStan configuration ([4def46a](https://github.com/jorisnoo/statamic-bunny-purge/commit/4def46a963b7c8b25a3335e9be3b012e627f4fab))
## [0.1.1](https://github.com/jorisnoo/statamic-bunny-purge/releases/tag/0.1.1) (2026-01-28)

### Build System

- fix deps ([2247176](https://github.com/jorisnoo/statamic-bunny-purge/commit/2247176de6edfcc4ad1e067ef086c82ba846a761))
- add release workflow ([2b17112](https://github.com/jorisnoo/statamic-bunny-purge/commit/2b171121d5e2a5e84c6bba0c3181b710f2af1574))
## [0.1.0](https://github.com/jorisnoo/statamic-bunny-purge/releases/tag/0.1.0) (2026-01-28)
