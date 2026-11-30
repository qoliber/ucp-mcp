# Release validation

Prepared first release: `qoliber/ucp-mcp` **1.0.0**, requiring `qoliber/ucp ^1.0` and PHP 8.2 or later. Validation date: 2026-11-26. Publication and tags are separate steps. Since 2026-11-29 the package requires `qoliber/ucp ^1.1`, the first UCP version with `Protocol::negotiateProfile()`.

Qualified application: MageOS 4.0.0 (Magento 2.4.9), PHP 8.4.28, OpenSearch 2.19.4, Luma and verified local HTTPS. The base module separately passes its PHP 8.1–8.5 unit matrix; this is not full integration qualification of every Magento/PHP combination.

- Optional MCP unit suite: 65 tests / 156 assertions, including real-SDK differential behavior and unknown-length stream bounds.
- Base native integration: 79 tests / 989 assertions; Chromium: 23 tests passed after the platform upgrade.
- Both modules pass PHPStan level 8, Magento/PSR-12 coding gates, PHPCompatibility, separate PHP-target Rector checks and PHPMD.
- Both 1.0.0 packages resolve together against MageOS 4.0 in a Composer dry run. REST-only 1.0.0 resolves on PHP 8.1 without MCP. Manifest validation uses `--strict --no-check-publish --no-check-version`.
- Runtime schema, upstream provenance/license, direct dependency declarations, package LICENSE and CHANGELOG are included.

The development repository's `dev/ucp-qa/RESULTS.md` and ignored `var/ucp-qa/claude-followup/` hold the detailed HTTP evidence and corrected test-count claims. PASS lines count assertions, including repeats, rather than distinct scenarios. Runtime SDK checks use both 2026-07-28 and 2025-11-25 against real store-view fixtures.

The Server Card format is experimental SEP-2127 and the Cloudflare alias is a separate compatibility draft. The upstream schema URI returns 404; the first-party schema is a mitigation with an Apache-2.0 modification notice. Clients following only `$schema` still need upstream publication.

Production mode, Varnish, Cloudflare, real TLS offloading, logged-in customer-group pricing, Hyvä and coexistence with MageOS_Agentic are not fully qualified here. Preserve the public Host header, overwrite the offloader header at a trusted proxy, block direct origin access, and apply body/rate limits. Session-free means no PHP or MCP session; Magento may still set `private_content_version` on POST. The seven abandoned platform dependencies remain an upstream maintenance qualification, with zero application security advisories reported.
