# Changelog

All notable changes to this project are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the project uses
[Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Added

- `exact_levels` filter on `read_log_entries`, so a caller can return only specific levels instead of a minimum. It replaces `min_level` and the two cannot be sent together. An empty list falls back to `default_min_level`.
- Rector configuration and `composer refactor`, `composer refactor:test`, and
  `composer check` scripts. CI now checks for pending Rector refactorings alongside
  Pint and PHPStan.

## [0.1.0] - 2026-11-29

### Added

- MCP server with `list_log_files` and `read_log_entries`, a local stdio transport, and
  an authenticated HTTP transport.
- Read-only, bounded pages read backwards from the end of the file, with level, date,
  and substring filters, truncation, and stale cursor detection.
- Redaction of emails, bearer tokens, known key prefixes, credential pairs, and public
  IPv4 addresses before an entry is serialized.
- Bearer key generation command, hashed key storage, throttle before authentication,
  and constant-time key comparison.
- An internal reader engine with allowlisted directories, symlink rejection, path
  containment, and byte and scan caps.
- Configurable endpoint path, server handle, and rate limiter name.
- Standalone Testbench test harness, Pint and PHPStan configuration, and CI across PHP
  8.2 to 8.4 and Laravel 11 to 13.
