# Packages Agent Guide

This folder contains the publishable SDK packages.

## Package Split

- `core` must stay framework-free and reusable outside Symfony.
- `symfony-bundle` may depend on Symfony and Doctrine DBAL, but it should still stay shop-agnostic.

## Design Boundary

- Put domain objects, provider interfaces, capability modules, protocol packs, the request kernel and its pipeline stages, events, errors, enums, repository interfaces, and shared services in `core`.
- Put Symfony DI config, route loading, controllers, the Symfony HTTP bridge, the schema validator, console commands, and the default DBAL repositories in `symfony-bundle`.
- Do not move bundle-only concerns back into `core`.
- Do not add platform-specific providers here. Those belong in a separate
  platform integration package.

## Related Guides

- [core/AGENTS.md](core/AGENTS.md)
- [symfony-bundle/AGENTS.md](symfony-bundle/AGENTS.md)
