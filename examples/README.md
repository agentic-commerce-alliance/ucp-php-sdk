# Examples

Two plain-Symfony applications demonstrate consuming `ucp-php-sdk/symfony-bundle` v1 without any commerce-platform coupling:

- [`bootstrap-symfony-app/`](bootstrap-symfony-app/README.md) — minimal (~100-line) "hello UCP" Symfony integration exposing discovery and catalog.
- [`merchant-symfony-app/`](merchant-symfony-app/README.md) — full-featured reference merchant serving `2026-08-25` and `2026-04-08` simultaneously over REST, A2A, Embedded, OAuth 2.0 PKCE, and a reference MCP controller, used as the live HTTPS conformance target.
