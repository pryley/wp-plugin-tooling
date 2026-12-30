# Changelog

## 1.2.1 (2026-12-29)

- Fixed `make compat` to give wp-since only the files a release holds, exported from the last commit with `git archive`

## 1.2.0 (2026-12-28)

- Added `make check:all`, which runs the analyser, every suite, the compatibility checks and the targets a plugin adds with `CHECK_ALL_EXTRA`
- Added `make test:builders`, which unpacks the zips of real page builders and runs a suite once per builder in its own wp-env instance
- Changed `make build:i18n` to run WP-CLI 3.0.1 from `tools/` instead of the one in wp-env, which writes the language files in another order the first time and has no `--no-purge` option for an `I18N_AFTER` that runs `make-json`

## 1.1.0 (2026-12-11)

- Added `bin/unpack-zips`, which unpacks the zips of third-party plugins and themes for a wp-env instance to map
- Changed the phpstan requirement to 2.3, which needs about a quarter of the memory to analyse a WordPress plugin

## 1.0.0 (2026-10-29)

- Added `bin/bump`, which moves the version in composer.json, readme.txt and the main plugin file
- Added `bin/generate-stubs`, which generates a plugin's third-party stubs from its manifest
- Added `bin/merge-clover`, which merges coverage files and prints the merged table
- Added `bin/release-check`, the checks and checklist before a release
- Added `i18n/schema.php`, which lets make-pot read WordPress's i18n schemas from the install
- Added `Isolation`, the per-test isolation of a plugin's Pest suite, with the mailbox, HTTP and hook helpers
- Added `make/plugin.mk`, the make targets a WordPress plugin shares
- Added `phpstan/base.neon`, the phpstan settings a plugin starts from
- Added `rulesets/compat.xml`, PHPCompatibility aware of what WordPress provides
- Added `tools/`, the isolated PHP_CodeSniffer, WordPressCS and wp-since installs
