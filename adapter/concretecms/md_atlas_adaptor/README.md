# Macareux Atlas Adaptor (Concrete CMS)

Permission-aware CMS adapter for [Macareux Atlas Framework](../../../README.md) — connects Concrete CMS 9+ to an Assistant Core over the Atlas HTTP contract.

Package handle: `md_atlas_adaptor`  
Namespace: `Macareux\AtlasAdaptor`  
Requires: Concrete CMS **9.0.0+**

## Live example

[Concrete CMS Help (Macareux)](https://concretecms-help.macareux.co.jp/) runs this adapter in production.

## Install

1. Copy or symlink this directory into your Concrete site as:

   ```text
   packages/md_atlas_adaptor/
   ```

2. In the Dashboard, go to **Extend Concrete** and install **Macareux Atlas Adaptor**.

3. Open **Dashboard → System → Atlas** and configure the adapter (see below).

## Configure

**Dashboard → System → Atlas**

| Setting | Purpose |
|---------|---------|
| HMAC Shared Secret | Shared with Assistant Core for service auth |
| Session TTL | Lifetime of `assistantSessionToken` |
| Search Page Types / Root | Limit keyword search scope |
| Search Express Entities | Express entity handles to include (e.g. `glossary`, `faq`) |
| Guest Restricted Search Group | Optional discovery of restricted pages for guests (`summary_only`) |
| Allowed Origins | Origins permitted to call `session/start` |
| CAPTCHA for anonymous | Require CAPTCHA on guest session start |
| Rate limits | Throttle session start and related traffic |
| Search debug logging | Diagnostics in application log / response meta (disable in production) |

## API base URL

```text
/ccm/md_atlas_adaptor
```

| Endpoint | Caller |
|----------|--------|
| `POST /assistant/session/start` | Browser widget |
| `POST /assistant/search-candidates` | Assistant Core (HMAC) |
| `POST /assistant/feedback` | Assistant Core (HMAC) |

Details: [openapi/atlas-api.yaml](../../../openapi/atlas-api.yaml) · Core guide: [docs/integration-assistant-core.md](../../../docs/integration-assistant-core.md)

## Tests

From this package directory:

```bash
composer install
composer test
```

Contract tests and an in-process mock live under `tests/`. The mock is useful for Assistant Core development without a full Concrete site — see [docs/integration-assistant-core.md](../../../docs/integration-assistant-core.md).

## Maintenance

A Concrete task **Purge expired Atlas sessions** is registered on install. Schedule it from the Dashboard task runner so expired assistant sessions are cleaned up.

## Framework docs

- [Architecture specification](../../../docs/framework.md)
- [Building adapters](../../../docs/building-adapters.md)
- [Contributing](../../../CONTRIBUTING.md)
