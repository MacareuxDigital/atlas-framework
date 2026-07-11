# Building an Atlas CMS Adapter

This guide is for developers who want to connect a CMS or other permission-aware knowledge system to Macareux Atlas.

For the full specification, see [framework.md](framework.md). For the machine-readable contract, see [../openapi/atlas-api.yaml](../openapi/atlas-api.yaml). The Concrete CMS package under [`adapter/concretecms/md_atlas_adaptor/`](../adapter/concretecms/md_atlas_adaptor/) is the reference implementation.

## What an adapter is

An Atlas adapter is a thin security boundary between Assistant Core (your AI agent) and a knowledge source.

| Adapter owns | Adapter must not do |
|--------------|---------------------|
| End-user authentication (via the host CMS) | Semantic search / intent detection |
| Authorization and permission filtering | Candidate reranking |
| Keyword candidate discovery (`overview`) | Answer generation |
| Content hydration (`detail`) | Direct exposure of CMS DB to Core |
| Source URL generation | Minting or parsing tokens for Core |
| Session tokens, CAPTCHA, rate limits | |

Only content the adapter returns for the current session may be used in answers.

## Required HTTP surface

Implement three endpoints (paths may be prefixed by your platform’s routing, e.g. `/ccm/md_atlas_adaptor`):

| Method & path | Caller | Auth |
|---------------|--------|------|
| `POST /assistant/session/start` | Browser / chat UI | Widget header + origin allowlist + CMS session cookie + optional CAPTCHA |
| `POST /assistant/search-candidates` | Assistant Core | HMAC service auth + `assistantSessionToken` in body |
| `POST /assistant/feedback` | Assistant Core | HMAC service auth + `assistantSessionToken` in body |

Logical contract:

```typescript
interface CmsAssistantAdapter {
  startSession(): Promise<AssistantSession>;
  searchCandidates(request: SearchRequest): Promise<SearchCandidates>;
  submitFeedback(request: FeedbackRequest): Promise<void>;
}
```

### Authentication layers

1. **End-user session** — Browser calls `session/start`. Adapter validates the CMS login (or guest), optional CAPTCHA, and allowed `Origin`/`Referer`. Returns an opaque `assistantSessionToken`. Core must never parse or mint this token.
2. **Service auth** — Core → adapter requests use HMAC-SHA256:
   - `X-Atlas-Timestamp`: Unix seconds
   - `X-Atlas-Signature`: `HMAC-SHA256(timestamp + "." + raw_body, shared_secret)`
   - Reject skew older than 5 minutes

Keep the HMAC secret out of the browser.

## Two-phase search

```text
1. overview  — keyword search; return title, snippet, url, accessLevel, answerPolicy (no body)
2. Core      — reranks using title + snippet only
3. detail    — hydrate full content for top candidate IDs (e.g. page-{id})
```

### Visibility metadata

| Field | Values | Meaning |
|-------|--------|---------|
| `accessLevel` | `public` \| `restricted` \| `tenant` | How the page relates to guest vs member access |
| `answerPolicy` | `full` \| `summary_only` | Whether Core may quote full content or only summarize |

Map these from your platform’s real permissions. Guests must never receive full bodies for content they cannot view.

## Implementation checklist

Use the Concrete package as a map of concerns (names will differ on other platforms):

| Concern | Concrete reference |
|---------|-------------------|
| Routes | `src/Routing/RouteList.php`, `routes/api.php` |
| Session start / token | `src/API/Controller/Session.php`, `src/Session/*` |
| Widget / origin checks | `src/Security/WidgetSessionValidator.php` |
| HMAC validation | `src/Security/ServiceAuthValidator.php` |
| CAPTCHA / rate limits | `src/Security/CaptchaValidator.php`, `RateLimiter.php` |
| Overview + detail search | `src/Candidate/CandidateSearchService.php`, `PageSearchApplier.php` |
| Snippets / candidate shape | `SnippetExtractor.php`, `CandidateBuilder.php` |
| Permissions → metadata | `src/Authorization/*` |
| Feedback | `src/Feedback/*` |
| Config / secrets | `src/Config/AtlasConfig.php`, dashboard single pages |
| Contract + mock | `tests/Contract/`, `tests/Mock/MockAssistantAdapter.php` |

### Minimum viable adapter

1. Mint and validate opaque session tokens tied to a CMS user (or guest).
2. Enforce origin allowlist on `session/start`.
3. Run permission-aware keyword search for `mode=overview`.
4. Hydrate authorized content for `mode=detail` by candidate ID.
5. Attach `accessLevel` and `answerPolicy` correctly.
6. Validate HMAC on Core-facing endpoints.
7. Accept feedback (`rating` ∈ `{1, -1}`).
8. Return errors in the shapes defined in OpenAPI / [framework.md](framework.md) (e.g. `SESSION_EXPIRED`, `SEARCH_UNAVAILABLE`).

Prefer your platform’s **existing search APIs**. Atlas is designed to avoid building a separate embedding/RAG index inside the adapter.

## Validation

- Conform to [../openapi/atlas-api.yaml](../openapi/atlas-api.yaml).
- Provide contract tests (success, validation failures, expired session, empty results, restricted content).
- Ship or document a mock adapter so Core teams can develop without your CMS (see Concrete’s `MockAssistantAdapter`).

## Where to put your adapter in this repo

```text
adapter/<platform>/<package-or-module>/
```

Examples:

- `adapter/concretecms/md_atlas_adaptor/` (reference)
- `adapter/wordpress/...`
- `adapter/kintone/...`

Include a package README (install, config, how to run tests) and link it from the root [README](../README.md) when ready.

## Pull requests

See [../CONTRIBUTING.md](../CONTRIBUTING.md). Adapter PRs should include:

- Implementation under `adapter/<platform>/`
- README with install and configuration
- Tests covering the contract (or a clear plan if the host CMS cannot run in CI yet)
- Notes on how permissions map to `accessLevel` / `answerPolicy`
