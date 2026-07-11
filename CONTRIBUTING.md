# Contributing to Macareux Atlas Framework

Thanks for helping improve Atlas. This repository holds the **framework specification**, **OpenAPI contract**, and **CMS adapters**. Assistant Core and chat widgets live elsewhere; contributions here should stay within that scope.

## Ways to contribute

- **New adapters** — WordPress, Drupal, headless CMS, Salesforce, Kintone, or other permission-aware systems. Start with [docs/building-adapters.md](docs/building-adapters.md).
- **Docs** — Clarify the README, guides, or OpenAPI descriptions for newcomers.
- **Reference adapter fixes** — Bugs, tests, and hardening in [`adapter/concretecms/md_atlas_adaptor/`](adapter/concretecms/md_atlas_adaptor/).
- **Contract clarity** — Propose OpenAPI / framework updates when the HTTP surface needs to evolve (discuss in an issue first for breaking changes).

Please read and follow the [Code of Conduct](CODE_OF_CONDUCT.md).

## Development setup (Concrete reference adapter)

```bash
cd adapter/concretecms/md_atlas_adaptor
composer install
composer test
```

Requires PHP with Composer and [Pest](https://pestphp.com/). Full package install against a Concrete CMS 9+ site is described in the [adapter README](adapter/concretecms/md_atlas_adaptor/README.md).

## Pull request checklist

- [ ] Change matches repo scope (framework / OpenAPI / adapters — not a private Core or widget dump)
- [ ] Docs and links updated if behavior or paths change
- [ ] New adapter lives under `adapter/<platform>/` with a README
- [ ] Tests added or updated when changing adapter behavior
- [ ] Security-sensitive changes (auth, HMAC, sessions, permissions) called out in the PR description — see [SECURITY.md](SECURITY.md)

## Reporting security issues

Do not open a public issue for vulnerabilities. Follow [SECURITY.md](SECURITY.md).

## License

By contributing, you agree that your contributions are licensed under the [MIT License](LICENSE).
