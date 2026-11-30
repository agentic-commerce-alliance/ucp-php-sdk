# Reference Merchant Symfony App

Plain Symfony reference merchant implementing the full UCP v1 Provider SPI (`2026-08-25` primary + `2026-04-08` N-1) with zero version branches in domain providers.

## Included Capabilities & Transports

- **Multi-version discovery:** `/.well-known/ucp` (`2026-08-25`) and `/.well-known/ucp/2026-04-08` (`2026-04-08`), ES256 + ES384 + Ed25519 keys with RFC 7638 thumbprints.
- **Catalog:** multi-variant Alpine Trail Jacket (`prod-trail-jacket`, S/M/L price range + rich image/video media + policies), Merino Hiking Socks (`prod-merino-socks`, `unit_price`), and deterministic out-of-stock SKU (`sku-out-of-stock`).
- **Cart & Discounts:** `SAVE10` (10%), `TEST1` ($5), `TEST2` (15%); invalid codes return a business warning on `200 OK`; unknown cart returns `200 OK` `not_found`.
- **Checkout & Payments:** cart-to-checkout & direct checkout, shipping (`standard`/`express`) & pickup fulfillment, reverse-DNS buyer consent, dual payment handlers (`dev.ucp.demo.card`, `dev.ucp.demo.wallet`), split payments, `net_30` payment terms, 3DS2 `actions[]` trigger (`3ds2` token), and AP2 mandate verification.
- **Orders & Live Webhooks:** real `OrderQuantity(original, total, fulfilled)` & `OrderLineStatus` plus `POST /simulation/orders/{id}/advance` publishing signed RFC 9421 webhooks.
- **Optional Capabilities:** `permalink` (`303 See Other`), `location` search/lookup (Berlin & Munich flagship stores), `loyalty` (Alpine Rewards Gold), and `identity_linking` (RFC 9728 + RFC 8414 + OAuth 2.0 PKCE `S256`).
- **Transports:** REST, A2A (`/.well-known/agent-card.json` + `POST /ucp/a2a`), Embedded (`/ucp/embedded/*` with CSP `frame-ancestors`), and a thin reference MCP controller (`POST /ucp/mcp`).

## Local HTTPS Conformance Stack

```bash
docker compose up -d --wait merchant-https
```
