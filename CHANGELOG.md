# Changelog

## [1.0.1] - 2026-11-30

### Fixed
- `composer.json` limits PHP to 8.2, 8.3, 8.4 and 8.5, the range the MCP SDK and the tests cover, instead of every future 8.x

## [1.0.0] - 2026-11-30

The first open-source release, under the MIT licence.

### Added
- Optional stateless HTTP MCP transport for the Universal Commerce Protocol catalog, sharing REST visibility, guest pricing, variants, limits and store scope.
- Both protocol revisions 2026-07-28 and 2025-11-25, UCP discovery, experimental MCP Server Card and draft Cloudflare compatibility card.
- First-party validation schema with upstream provenance, license and an explicit modification notice.
- Bounded request handling, actionable validation feedback, malformed-header rejection and scoped Host/Origin checks.
