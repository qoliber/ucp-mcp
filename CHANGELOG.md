# Changelog

## [1.0.0]

### Changed
- Released under the MIT licence; the source is public at https://github.com/qoliber/ucp-mcp

### Added

- Optional stateless HTTP MCP transport for the Universal Commerce Protocol catalog, sharing REST visibility, guest pricing, variants, limits and store scope.
- Both protocol revisions 2026-07-28 and 2025-11-25, UCP discovery, experimental MCP Server Card and draft Cloudflare compatibility card.
- First-party validation schema with upstream provenance, license and an explicit modification notice.
- Bounded request handling, actionable validation feedback, malformed-header rejection and scoped Host/Origin checks.
- Requires `qoliber/ucp` 1.1, the first version with the shared platform-profile negotiation.
