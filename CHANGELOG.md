# Change Log - Grafite Database
All notable changes to this project will be documented in this file.
This project adheres to [Semantic Versioning](http://semver.org/).
----

## [v2.13.0] - 2026-12-08

### Fix
- validate SQL identifiers before use
- bind whereJsonSearch term and validate attribute
- use JSON_TABLE for whereInLarge

### Feature
- add batched deletes and validate options
- add search modes to whereLike
- stream dump transfers and use mysql client for restore

## [v2.12.0] - 2026-11-16

### Fix(table-empty)
- replace deprecated string interpolation

### Test(tree)
- cover recursive CTE tree queries

### Feat(tree)
- add recursive CTE tree query helpers

### Build(deps)!
- raise minimum Laravel, PHPUnit, and Testbench versions

### Feature
- new whereInLarge query helper

## [v2.11.0] - 2026-04-07

### Feature
- version updates

### Chore
- update readme
- Merge branch 'develop'
- Merge branch 'develop'
- Merge branch 'develop'
- Merge branch 'develop'
- Merge branch 'develop'
- Merge branch 'develop'
- Merge branch 'develop'
- Merge branch 'develop'
- Merge branch 'develop'
- Merge branch 'develop'
- Merge branch 'develop'
- Merge branch 'develop'
- Merge branch 'develop'
- Merge branch 'develop'
- Merge branch 'develop'
- Changelog.md update
- Update composer.json

## [v2.10.0] - 2026-01-16

### Fix
- download the backup for restore purposes

### Feature
- inspect databases for indexes

### Chore
- update readme

## [v2.9.2] - 2025-05-05

### Chore
-  update dependencies

## [v2.9.1] - 2024-10-07

### Fixed
- Issue with table empty command

## [v2.9.0] - 2024-03-12

### Added
- Support for Laravel 11

## [v2.8.1] - 2023-10-05

### Fixed
- Issue with locked in key name for table empty

## [v2.8.0] - 2023-03-06

### Fixed
- Issue with remote databases

## [v2.7.0] - 2023-02-27

### Added
- Laravel 10 compatibility

## [v2.6.2] - 2022-06-21

### Fixed
- Issue with dependencies

## [v2.6.1] - 2022-06-21

### Fixed
- Issue with naming

## [v2.6.0] - 2022-06-21

### Added
- New command for purging the local backups

## [v2.5.3] - 2022-02-17

### Fixed
- Issue with deferredPaginate

## [v2.5.1] - 2022-02-09

### Fixed
- Issue with Laravel upgrades

## [v2.5.0] - 2022-02-08

### Added
- Table optimizing
- Laravel 9 compatibility
- DB Macros

## [v2.4.2] - 2021-04-11

### Fixed
- Issues with newest commands

## [v2.4.1] - 2021-04-11

### Fixed
- Issue with new commands not available

## [v2.4.0] - 2021-04-11

### Added
- Database size command
- Table optimize
- Table empty

## [v2.3.0] - 2020-09-18

### Added
- Support for Laravel 8

## [v2.2.0] - 2020-08-23

### Added
- New set table start command for auto_increment setting

## [v2.1.0] - 2020-06-19

### Added
- Ability to set connection on restore

## [v2.0.2] - 2020-06-19

### Fixed
- Issue with creating database with default config

## [v2.0.1] - 2020-06-18

### Fixed
- Issue with packet size

## [v2.0.0] - 2020-06-03

### Added
- Config for backup path and filename
- Table specification
- Upload and download of backups

### Changed
- Refactored backup and restore for better naming

## [v1.0.0] - 2020-04-06

### Added
- Initial build and release
