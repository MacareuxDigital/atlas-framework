# Assistant Core Integration Guide

This guide is for developers building **Assistant Core** — the AI orchestration layer that talks to a CMS Adapter (such as `md_atlas_adaptor` on Concrete CMS).

For the full architectural specification, see [framework.md](framework.md). For HTTP schemas, see [../openapi/atlas-api.yaml](../openapi/atlas-api.yaml).

Browser ↔ Assistant Core messaging is **out of scope** for this repository (bring your own chat UI / Core). This repo only defines **Browser → Adapter** (`session/start`) and **Core → Adapter** (`search-candidates`, `feedback`).

---

## Your role in the system

Assistant Core sits between the chat UI and the CMS Adapter:

```text
Browser widget
    │  user message + assistantSessionToken
    ▼
Assistant Core  ──HMAC──►  CMS Adapter  ──►  CMS pages / permissions
    │
    ▼
LLM provider
```

**You call the adapter.** The browser does not call `search-candidates` or `feedback`.

| Responsibility | Owner |
|----------------|-------|
| End-user authentication | CMS (via adapter `session/start`) |
| Permission / content access | CMS Adapter |
| Intent understanding, search-term generation | Assistant Core |
| Candidate reranking | Assistant Core |
| Answer generation, citations | Assistant Core |
| Direct CMS / database access | **Forbidden** for Core |

The adapter returns only content the current session is allowed to see. Treat every candidate as pre-authorized; do not attempt to bypass or supplement with your own CMS lookups.

---

## Configuration

Deploy-time settings Core needs:

| Setting | Purpose |
|---------|---------|
| **Adapter base URL** | e.g. `https://manual.example.com/ccm/md_atlas_adaptor` — configured in Core's environment |
| **HMAC shared secret** | Same value as in the adapter dashboard; **never expose to the browser** |

The frontend widget configures Assistant Core's URL separately (theme/build/deploy config). The adapter never calls Core.

---

## Out of adapter scope — agree with the widget team

The CMS adapter package defines only the **Browser → Adapter** and **Core → Adapter** contracts. It does **not** specify how the browser widget talks to Assistant Core.

Those decisions are yours. Document them in a shared Core ↔ Widget integration spec before building either side in production.

### Who owns what

```text
┌─────────────┐     ??? (not in adapter)      ┌─────────────────┐
│   Browser   │ ◄──────────────────────────► │ Assistant Core  │
│   widget    │                               │                 │
└──────┬──────┘                               └────────┬────────┘
       │                                               │
       │ session/start (defined)                       │ search/feedback + HMAC (defined)
       ▼                                               ▼
┌──────────────────────────────────────────────────────────────┐
│                     CMS Adapter (this package)                │
└──────────────────────────────────────────────────────────────┘
```

This document covers Core → Adapter. **Core and widget developers must agree on the Browser ↔ Core API themselves** (it is not published in this repository).

### Topics to decide together

#### 1. Passing the session token (Browser → Core)

The adapter mints `assistantSessionToken` via `session/start`. Core needs that token on every turn to call the adapter. **How the widget delivers it is not standardized here.**

| Decision | Options to discuss |
|----------|-------------------|
| **When to obtain the token** | On widget open; on first message; after login state change |
| **Where the widget stores it** | In-memory only; `sessionStorage`; secure cookie (if same-site) |
| **How Core receives it** | JSON field on each chat POST; `Authorization` header; WebSocket connect param |
| **Token refresh** | Widget calls `session/start` again when Core returns `SESSION_EXPIRED`; proactive refresh before TTL; show re-auth prompt |
| **Multi-tab behavior** | Shared token across tabs or one session per tab |

**Minimum rule:** pass the token **unchanged** on every Core request that may trigger adapter calls. Core must never fabricate or parse permission data from the token.

#### 2. Returning the LLM answer (Core → Browser)

Core generates the answer; the widget renders it. **Transport and payload shape are not defined by the adapter.**

| Decision | Options to discuss |
|----------|-------------------|
| **Transport** | Single JSON response; **SSE** streaming; WebSocket |
| **Response schema** | e.g. `{ message, citations[], conversationId }` — agree field names and types |
| **Citations** | Adapter gives `title` + `url` per candidate; agree how Core formats them for the UI (footnotes, link list, inline) |
| **Markdown / HTML** | Raw markdown from LLM vs sanitized HTML; who renders (Core vs widget) |
| **Streaming UX** | Partial tokens; typing indicator; cancel in flight |
| **`answerPolicy`** | Core must enforce `summary_only` before responding; widget may show a badge for restricted/teaser sources |

#### 3. Core public API (widget → Core)

| Decision | Options to discuss |
|----------|-------------------|
| **Endpoint(s)** | e.g. `POST /chat`, `POST /v1/conversations/{id}/messages` |
| **Authentication** | Public endpoint + session token in body; API key per site; origin allowlist only |
| **CORS** | Core must allow the CMS origin for browser calls |
| **Request body** | User message, `assistantSessionToken`, optional `conversationId`, locale |

The browser **must not** receive the HMAC secret. Only Core signs adapter requests.

#### 4. Conversation lifecycle

| Decision | Options to discuss |
|----------|-------------------|
| **`conversationId`** | Generated by Core; returned on first reply; required for feedback |
| **History** | Core stores prior turns; widget sends only latest message vs full history |
| **Feedback path** | Widget → Core → Adapter `feedback` (recommended; keeps HMAC on Core) vs widget never touches feedback |

#### 5. Errors and loading states

| Decision | Options to discuss |
|----------|-------------------|
| **Adapter errors from Core** | Map `SESSION_EXPIRED`, `SEARCH_UNAVAILABLE`, etc. to user-visible copy |
| **LLM errors** | Timeouts, rate limits, empty retrieval — distinct from adapter errors |
| **Loading** | Single spinner vs staged status (“Searching…”, “Generating…”) |

#### 6. Deployment and origins

| Decision | Options to discuss |
|----------|-------------------|
| **Core base URL** | Theme env, CDN config, or bootstrap JSON — not stored in adapter |
| **Allowed origins** | CMS production/staging URLs for CORS and CSP |
| **Widget embedding** | Script tag on CMS pages; iframe to Core UI; hybrid |

### Suggested deliverable

Produce a short **Widget ↔ Core API** document (OpenAPI or markdown) covering items 1–4 at minimum. Keep adapter contracts ([../openapi/atlas-api.yaml](../openapi/atlas-api.yaml)) as a separate dependency both teams import.

---

## Session token (from the browser)

See [Out of adapter scope](#out-of-adapter-scope--agree-with-the-widget-team) for how the widget should pass the token to Core. From the adapter's perspective, Core simply receives an opaque token and forwards it on adapter calls.

The browser widget obtains a token from the adapter:

```http
POST /ccm/md_atlas_adaptor/assistant/session/start
Content-Type: application/json
X-Atlas-Widget: 1
```

```json
{}
```

Core receives that token with each user message. **Core does not mint or refresh tokens** — if search returns `SESSION_EXPIRED`, ask the client to call `session/start` again.

Pass the token unchanged on every adapter request:

```json
{
  "assistantSessionToken": "..."
}
```

---

## Authenticating adapter requests (HMAC)

Every Core → Adapter call (`search-candidates`, `feedback`) must include service authentication headers.

| Header | Value |
|--------|-------|
| `X-Atlas-Timestamp` | Unix timestamp in seconds (string) |
| `X-Atlas-Signature` | `HMAC-SHA256(timestamp + "." + raw_json_body, shared_secret)` |

Rules:

- Sign the **exact raw request body** bytes you send.
- Reject requests older than **5 minutes** on the adapter side; keep clocks reasonably synced.
- Use constant-time comparison when verifying (adapter side).

### Signing example (PHP)

```php
$body = json_encode($payload, JSON_THROW_ON_ERROR);
$timestamp = (string) time();
$signature = hash_hmac('sha256', $timestamp . '.' . $body, $hmacSecret);

// POST with headers:
// X-Atlas-Timestamp: {$timestamp}
// X-Atlas-Signature: {$signature}
// Content-Type: application/json
```

### Signing example (TypeScript / Node)

```typescript
import { createHmac } from 'node:crypto';

function signAtlasRequest(body: string, secret: string) {
  const timestamp = String(Math.floor(Date.now() / 1000));
  const signature = createHmac('sha256', secret)
    .update(`${timestamp}.${body}`)
    .digest('hex');
  return { timestamp, signature };
}
```

---

## Recommended answer workflow

For each user question, follow this sequence:

```mermaid
sequenceDiagram
    participant UI as Browser
    participant Core as AssistantCore
    participant Adapter as CMSAdapter
    participant LLM as LLM

    UI->>Core: message + assistantSessionToken
    Core->>LLM: generate search terms from question
    Core->>Adapter: search-candidates mode=overview
    Adapter->>Core: candidates + meta
    Note over Core: Rerank on title + snippet only
    Core->>Adapter: search-candidates mode=detail candidateIds
    Adapter->>Core: candidates with content
    Core->>LLM: answer using content + citations
    Core->>UI: answer + source links
```

### Step 1 — Generate search terms

Use the LLM (or heuristics) to produce 1–10 keyword strings from the user question.

Constraints (adapter validates these):

- 1–10 terms
- Max 100 characters each
- No empty strings

### Step 2 — Overview search

```http
POST {adapter_base}/assistant/search-candidates
Content-Type: application/json
X-Atlas-Timestamp: ...
X-Atlas-Signature: ...
```

```json
{
  "assistantSessionToken": "...",
  "mode": "overview",
  "searchTerms": ["approval", "workflow"],
  "match": "or",
  "limit": 15
}
```

**Recommended defaults:**

| Parameter | Recommended value |
|-----------|-------------------|
| `mode` | `overview` (default if omitted) |
| `limit` | `15`–`20` |
| `match` | `or` for discovery; see below when refining |

Overview candidates **do not include `content`**. Use `title`, `snippet`, `url`, `accessLevel`, and `answerPolicy` only.

Response includes `meta`:

```json
{
  "meta": {
    "mode": "overview",
    "match": "or",
    "returned": 15,
    "totalMatched": 87,
    "truncated": true
  }
}
```

When `meta.truncated` is `true`, more pages matched than were returned. Refine before reranking:

- Tighten `searchTerms`
- Retry with `"match": "and"`
- Use `"match": "exact"` for multi-word phrases (e.g. `["Advanced Workflow"]` — no word splitting)

### Step 3 — Rerank (Core-only)

Score overview candidates using **`title` and `snippet` only**. The adapter does not rank results.

Pick the top **3–5** candidate IDs for detail fetch. Use the `id` field as-is (format `page-{collectionID}`).

### Step 4 — Detail fetch

```json
{
  "assistantSessionToken": "...",
  "mode": "detail",
  "candidateIds": ["page-42", "page-108"]
}
```

- 1–10 IDs per request
- Unauthorized or unknown IDs are **silently omitted** (not an error)
- `content` is populated per visibility rules

### Step 5 — Generate the answer

Pass detail `content` to the LLM. Include citations using each candidate's `url` and `title`. **How Core returns that answer to the widget** (streaming, JSON shape, markdown) is a [Widget ↔ Core decision](#2-returning-the-llm-answer-core--browser), not covered here.

Respect `answerPolicy`:

| Value | Core behavior |
|-------|---------------|
| `full` | May produce detailed procedural answers |
| `summary_only` | High-level summary only; no step-by-step procedures |

Also respect `accessLevel` for analytics and logging (`public`, `restricted`, `tenant`).

---

## `match` modes (overview only)

| Value | Behavior |
|-------|----------|
| `or` (default) | Join terms, split on whitespace → match **any** keyword |
| `and` | Join terms, split on whitespace → match **all** keywords |
| `exact` | Each `searchTerms[]` item is one phrase; multiple items are OR'd |

Example — phrase search:

```json
{
  "searchTerms": ["Advanced Workflow"],
  "match": "exact"
}
```

With `match: "or"`, the same request would match pages containing either "Advanced" or "Workflow" separately.

---

## Error handling

All errors use this shape:

```json
{
  "error": {
    "code": "ERROR_CODE",
    "message": "Human-readable message",
    "details": null
  }
}
```

| Code | HTTP | Core action |
|------|------|-------------|
| `INVALID_SESSION` | 401 | Ask client to restart session |
| `SESSION_EXPIRED` | 401 | Ask client to call `session/start` again |
| `INVALID_SEARCH_TERMS` | 400 | Regenerate or fix search terms |
| `TOO_MANY_SEARCH_TERMS` | 400 | Reduce to ≤10 terms |
| `INVALID_CANDIDATE_IDS` | 400 | Fix ID format (`page-{id}`) or mode/candidateIds mix |
| `TOO_MANY_CANDIDATE_IDS` | 400 | Split detail fetch into batches of ≤10 |
| `SEARCH_UNAVAILABLE` | 503 | Retry once with backoff; inspect `error.details.reason` and `error.details.phase` |
| `UNAUTHORIZED` | 401 | Check HMAC secret, timestamp, and body signing |

Search timeout on the adapter is ~5 seconds. Plan client timeouts accordingly.

### Search debug (troubleshooting empty results)

Enable **Search debug logging** in **Dashboard → System → Atlas → Settings**. When enabled:

- Diagnostic entries are written to the Concrete application log (`[Atlas Search] ...`)
- Overview/detail responses include `meta.debug` with counts and a `hint`

Key overview fields:

| Field | Meaning |
|-------|---------|
| `queryRowCount` | Pages matching keywords + scope in the search index (before permissions) |
| `permissionResultCount` | Pages that passed the session permission checker |
| `returned` | Final candidates in the response |
| `hint` | Human-readable diagnosis when results are empty |

Disable search debug in production after troubleshooting.

---

## Feedback

After the user rates a response, forward feedback to the adapter:

```http
POST {adapter_base}/assistant/feedback
```

```json
{
  "assistantSessionToken": "...",
  "conversationId": "conv-uuid",
  "rating": 1,
  "comment": "optional"
}
```

`rating` must be `1` or `-1`. Same HMAC headers as search.

---

## Local development without Concrete CMS

Use the in-package mock adapter while building Core:

```
adapter/concretecms/md_atlas_adaptor/tests/Mock/MockAssistantAdapter.php
```

The mock implements the same request/validation rules and response shapes as the real adapter. Useful constants:

| Constant | Purpose |
|----------|---------|
| `MockAssistantAdapter::TOKEN_VALID` | Simulates a valid session |
| `MockAssistantAdapter::TOKEN_EXPIRED` | Triggers `SESSION_EXPIRED` |

Contract tests in `adapter/concretecms/md_atlas_adaptor/tests/Contract/` document expected behavior. Run them when validating your HTTP client:

```bash
cd adapter/concretecms/md_atlas_adaptor
composer install
composer test
```

---

## Data retention (Core-side)

From [framework.md §14](framework.md):

**May persist:** conversation IDs, user questions, generated search terms, selected source IDs/URLs, feedback ratings.

**Must not persist long-term:** full `content` bodies for `restricted` or `tenant` candidates outside temporary processing for the active request.

---

## Checklist for a minimal Core implementation

**Adapter integration (this package):**

1. Accept `assistantSessionToken` + user message from the chat UI (handoff pattern: [agree with widget team](#1-passing-the-session-token-browser--core)).
2. Implement HMAC signing for adapter HTTP client.
3. Generate search terms → `POST search-candidates` (`mode=overview`).
4. Rerank overview candidates locally.
5. Fetch top IDs → `POST search-candidates` (`mode=detail`).
6. Generate answer with citations; honor `answerPolicy`.
7. Return answer to widget ([agree transport/schema](#2-returning-the-llm-answer-core--browser)).
8. Handle `SESSION_EXPIRED` by signaling the UI to refresh the token.
9. Optionally submit feedback via `POST feedback` (or expose an endpoint for the widget to trigger this).
10. Validate against [../openapi/atlas-api.yaml](../openapi/atlas-api.yaml) and the mock adapter.

**With the widget team:** complete the [cross-team topics](#out-of-adapter-scope--agree-with-the-widget-team) checklist before production.

---

## Related documents

| Document | Audience |
|----------|----------|
| [framework.md](framework.md) | Full architecture spec |
| [../openapi/atlas-api.yaml](../openapi/atlas-api.yaml) | Machine-readable API schema |
| [building-adapters.md](building-adapters.md) | CMS / service adapter authors |
| [../adapter/concretecms/md_atlas_adaptor/README.md](../adapter/concretecms/md_atlas_adaptor/README.md) | Concrete CMS adapter operators |
