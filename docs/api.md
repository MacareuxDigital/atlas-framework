# Atlas Adapter HTTP API

This document supplements [framework.md](framework.md) with Concrete CMS adapter endpoint details.

## Base URL

```
/ccm/md_atlas_adaptor
```

## Authentication

| Endpoint | Caller | Auth |
|----------|--------|------|
| `POST /assistant/session/start` | Browser widget | `X-Atlas-Widget: 1` + allowed `Origin`/`Referer` + CMS session cookie + optional CAPTCHA (anonymous) |
| `POST /assistant/search-candidates` | Assistant Core | HMAC headers + session token in body |
| `POST /assistant/feedback` | Assistant Core | HMAC headers + session token in body |

### Service HMAC

Headers:

- `X-Atlas-Timestamp`: Unix timestamp (seconds)
- `X-Atlas-Signature`: `HMAC-SHA256(timestamp + "." + raw_body, shared_secret)`

Requests older than 5 minutes are rejected.

## Feedback

```json
POST /assistant/feedback
{
  "assistantSessionToken": "...",
  "conversationId": "conv-123",
  "rating": 1,
  "comment": "optional"
}
```

Success:

```json
{ "success": true }
```

## OpenAPI

See [openapi.yaml](openapi.yaml) for the full schema.

## Assistant Core

See [integration-assistant-core.md](integration-assistant-core.md) for the Core developer integration guide (HMAC auth, two-phase search, reranking workflow).
