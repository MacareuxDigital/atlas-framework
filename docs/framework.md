# Macareux Atlas Framework
## CMS Adapter Architecture for Permission-Aware AI Assistants

Version 1.0

See also: [README](../README.md) (project overview) · [Building adapters](building-adapters.md)

---

# Naming

## Why "Atlas"

In Greek mythology, Atlas is the titan who carries the heavens upon his shoulders.

Within the context of this framework, Atlas represents a trusted knowledge foundation that supports AI-powered interactions without compromising security, ownership, or governance.

The name reflects the framework's core philosophy:

- Knowledge remains owned by the CMS.
- Authorization remains owned by the CMS.
- AI provides navigation and understanding.
- The platform serves as a bridge between human knowledge and AI assistance.

Rather than building isolated AI chatbots, the goal is to build a reusable foundation that securely connects AI systems to enterprise knowledge sources.

---

# Vision Statement

The objective is not to build a chatbot for a single CMS.

The objective is to build:

> **Macareux Atlas Framework**
>
> A CMS Adapter Architecture for Permission-Aware AI Assistants

where CMS platforms remain the source of truth for identity, authorization, and content ownership, while a reusable Assistant Core provides AI-powered retrieval orchestration, candidate reranking, and answer generation across any CMS platform.

Platform-specific adapters implement this contract; Assistant Core stays the same.

---

# 1. Purpose

This specification defines the contract and architecture for integrating AI assistants with CMS-driven documentation systems while preserving CMS-native authentication, authorization, and content ownership rules.

The architecture is designed to be CMS-agnostic.

Example adapter targets include:

- WordPress
- Drupal
- Headless CMS platforms
- Custom enterprise CMS solutions
- Other permission-aware knowledge systems (e.g. Salesforce, Kintone)

---

# 2. Goals

## Functional Goals

The system shall:

- Provide a conversational AI assistant.
- Support anonymous and authenticated users.
- Support customer-specific documentation.
- Generate answers using authorized documentation content.
- Provide source citations.
- Collect usage and feedback analytics.

## Architectural Goals

The system shall:

- Reuse a common Assistant Core.
- Isolate CMS-specific logic in CMS Adapters.
- Preserve CMS-native authentication and authorization.
- Prevent unauthorized disclosure of restricted content.
- Enable independent development of the Assistant Core and CMS Adapter.

---

# 3. Architectural Principles

## Principle 1: Authentication Belongs to the CMS

The Assistant Core shall never authenticate end users.

Authentication shall always be performed by the CMS Adapter.

---

## Principle 2: Authorization Belongs to the CMS

The Assistant Core shall never determine whether content may be accessed.

Authorization decisions shall always be performed by the CMS Adapter.

---

## Principle 3: Retrieval Belongs to the CMS

The Assistant Core shall never access CMS databases directly.

All content retrieval shall be performed through CMS Adapter APIs.

---

## Principle 4: Intent Understanding Belongs to the AI

The CMS Adapter shall not perform semantic understanding.

The Assistant Core shall:

- Understand user intent.
- Generate search terms.
- Rerank retrieved candidates.
- Generate final answers.

---

## Principle 5: The CMS Adapter Is the Security Boundary

Only content explicitly returned by the CMS Adapter may be used to generate answers.

The Assistant Core must never assume access to content that has not been returned by the CMS Adapter.

---

# 4. High-Level Architecture

```text
Browser
    |
    v
CMS Adapter
    |
    v
Assistant Core
    |
    v
LLM Provider
```

---

# 5. Responsibilities

## 5.1 CMS Adapter

### Responsibilities

- CAPTCHA validation
- Session validation
- User identification
- Customer identification
- Permission evaluation
- Authorized candidate discovery (overview)
- Authorized content hydration (detail fetch by candidate ID)
- Source URL generation
- Restricted content filtering

### Explicitly Excluded

- Semantic search
- Intent detection
- Answer generation
- Candidate reranking

---

## 5.2 Assistant Core

### Responsibilities

- Conversation management
- Search-term generation
- Candidate reranking on overview fields (`title`, `snippet`)
- Detail content fetch for top candidates after reranking
- Answer generation
- Citation formatting
- Feedback collection
- Analytics

### Explicitly Excluded

- Authentication
- Authorization
- CMS data access
- Permission evaluation

Implementation guide for Core developers: [integration-assistant-core.md](integration-assistant-core.md).

---

# 6. Session Lifecycle

## Session Start

### Endpoint

```http
POST /assistant/session/start
```

### Request

```http
POST /assistant/session/start
Content-Type: application/json
X-Atlas-Widget: 1
```

```json
{}
```

The CMS Adapter validates:

- **`X-Atlas-Widget: 1`** — required widget marker (`400 INVALID_REQUEST` if missing or wrong)
- **`Origin`** (fallback: `Referer` host) — must match configured allowlist (`403 FORBIDDEN_ORIGIN`)
- **CMS session cookie** — identifies logged-in users
- **CAPTCHA tokens** — for anonymous users when enabled (body fields unchanged)

Logged-in users may send an empty JSON body `{}`. No page CSRF token is required so manual pages can remain fully cacheable.

Responses include `Cache-Control: no-store`.

The Assistant Core shall not participate in validation.

### Success Response

```json
{
  "assistantSessionToken": "signed-token"
}
```

### Error Responses

#### CAPTCHA Failed

```json
{
  "error": {
    "code": "CAPTCHA_FAILED",
    "message": "CAPTCHA verification failed.",
    "details": null
  }
}
```

#### Rate Limited

```json
{
  "error": {
    "code": "RATE_LIMITED",
    "message": "Too many requests.",
    "details": null
  }
}
```

#### Invalid Request

HTTP 400

```json
{
  "error": {
    "code": "INVALID_REQUEST",
    "message": "The request is invalid.",
    "details": null
  }
}
```

#### Forbidden Origin

HTTP 403

```json
{
  "error": {
    "code": "FORBIDDEN_ORIGIN",
    "message": "The request origin is not allowed.",
    "details": null
  }
}
```

#### Internal Error

```json
{
  "error": {
    "code": "SESSION_START_FAILED",
    "message": "Unable to start assistant session.",
    "details": null
  }
}
```

---

# 7. Assistant Session Token

The CMS Adapter shall issue an opaque signed token.

The Assistant Core:

- Shall store the token.
- May pass the token back to the CMS Adapter.
- Shall not parse the token.
- Shall not modify the token.

Token implementation is CMS-specific.

Possible implementations:

- JWT
- HMAC-signed payload
- Session reference identifier

---

# 8. Search Candidate Retrieval

## Purpose

Retrieve documentation candidates that are authorized for the current user.

The CMS Adapter is responsible for security.

The Assistant Core is responsible for relevance.

### Two-Phase Workflow

1. **Overview** — keyword discovery returning lightweight candidates (`title`, `url`, `snippet`, access metadata). No page body.
2. **Rerank** — Assistant Core evaluates relevance using overview fields only (§12).
3. **Detail** — Assistant Core requests full authorized `content` for a small set of candidate IDs.

This keeps search responses within practical LLM context limits while preserving the CMS security boundary.

### Endpoint

```http
POST /assistant/search-candidates
```

### Request (overview — default)

```json
{
  "assistantSessionToken": "signed-token",
  "mode": "overview",
  "searchTerms": [
    "approval",
    "workflow",
    "permission"
  ],
  "match": "or",
  "locale": "en",
  "limit": 20
}
```

### Request (detail — content hydration)

```json
{
  "assistantSessionToken": "signed-token",
  "mode": "detail",
  "candidateIds": [
    "page-42",
    "page-108"
  ]
}
```

### Request Validation Rules

#### mode

- `overview` (default) — keyword discovery; `searchTerms` required
- `detail` — fetch authorized content by ID; `candidateIds` required

#### searchTerms

Required when `mode` is `overview`. Prohibited when `mode` is `detail`.

Requirements:

- Minimum items: 1
- Maximum items: 10
- Maximum length per term: 100 characters
- Empty strings prohibited

#### match

Applies only when `searchTerms` are used.

- `or` (default) — split `searchTerms` on whitespace and match if **any** keyword matches
- `and` — split `searchTerms` on whitespace and match only if **all** keywords match
- `exact` — treat each `searchTerms` item as a single phrase (no whitespace splitting). Multiple items are combined with OR

Use `exact` when the agent needs a multi-word phrase such as `"Advanced Workflow"` rather than separate matches for `"Advanced"` and `"Workflow"`.

Use `and` when overview results are too broad (`meta.truncated` is true).

#### candidateIds

Required when `mode` is `detail`. Prohibited when `mode` is `overview`.

Requirements:

- Minimum items: 1
- Maximum items: 10
- Each ID must match an `id` previously returned in overview (opaque adapter-defined string, e.g. `page-42`)

#### limit

Applies to overview keyword search.

Requirements:

- Minimum: 1
- Maximum: 50
- Recommended for Assistant Core overview requests: 15–20

---

# 9. Candidate Document Schema

## Success Response (overview)

```json
{
  "candidates": [
    {
      "id": "page-42",
      "title": "Approval Workflow Configuration",
      "url": "/manual/workflow",
      "snippet": "Approval workflows can be configured by...",
      "accessLevel": "public",
      "answerPolicy": "full"
    }
  ],
  "meta": {
    "mode": "overview",
    "match": "or",
    "returned": 20,
    "totalMatched": 87,
    "truncated": true
  }
}
```

## Success Response (detail)

```json
{
  "candidates": [
    {
      "id": "page-42",
      "title": "Approval Workflow Configuration",
      "url": "/manual/workflow",
      "snippet": "Approval workflows can be configured by...",
      "content": "Authorized content excerpt...",
      "accessLevel": "public",
      "answerPolicy": "full"
    }
  ],
  "meta": {
    "mode": "detail",
    "returned": 1
  }
}
```

## CandidateOverview Schema

Used when `mode` is `overview`. **`content` must be omitted.**

```json
{
  "id": "string",
  "title": "string",
  "url": "string",
  "snippet": "string",
  "accessLevel": "public|restricted|tenant",
  "answerPolicy": "full|summary_only"
}
```

`id` is an opaque, adapter-defined identifier stable across overview and detail (for example `page-42` or `doc-108`).

## CandidateDetail Schema

Used when `mode` is `detail`. Same as overview plus `content`.

```json
{
  "id": "string",
  "title": "string",
  "url": "string",
  "snippet": "string",
  "content": "string",
  "accessLevel": "public|restricted|tenant",
  "answerPolicy": "full|summary_only"
}
```

## SearchMeta Schema

```json
{
  "mode": "overview|detail",
  "match": "or|and|exact",
  "returned": 0,
  "totalMatched": 0,
  "truncated": false
}
```

- `totalMatched` and `truncated` — overview mode only; `truncated` is true when `totalMatched` exceeds `returned`
- `match` — overview mode only

### content

Present only in **detail** responses. May contain:

- Article excerpts
- Article summaries
- Authorized content fragments

Must not contain unauthorized content.

### answerPolicy

#### full

Assistant Core may generate detailed answers.

#### summary_only

Assistant Core may generate only summaries.

Detailed procedures and implementation steps must not be generated.

---

# 10. Search Error Responses

## Invalid Session

HTTP 401

```json
{
  "error": {
    "code": "INVALID_SESSION",
    "message": "The assistant session is invalid.",
    "details": null
  }
}
```

## Session Expired

HTTP 401

```json
{
  "error": {
    "code": "SESSION_EXPIRED",
    "message": "The assistant session has expired.",
    "details": null
  }
}
```

## Invalid Search Terms

HTTP 400

```json
{
  "error": {
    "code": "INVALID_SEARCH_TERMS",
    "message": "Search terms are invalid.",
    "details": null
  }
}
```

## Too Many Search Terms

HTTP 400

```json
{
  "error": {
    "code": "TOO_MANY_SEARCH_TERMS",
    "message": "Search term limit exceeded.",
    "details": {
      "max": 10
    }
  }
}
```

## Invalid Candidate IDs

HTTP 400

```json
{
  "error": {
    "code": "INVALID_CANDIDATE_IDS",
    "message": "Candidate IDs are invalid.",
    "details": null
  }
}
```

## Too Many Candidate IDs

HTTP 400

```json
{
  "error": {
    "code": "TOO_MANY_CANDIDATE_IDS",
    "message": "Candidate ID limit exceeded.",
    "details": {
      "max": 10
    }
  }
}
```

## Search Service Unavailable

HTTP 503

```json
{
  "error": {
    "code": "SEARCH_UNAVAILABLE",
    "message": "Search service unavailable.",
    "details": {
      "reason": "timeout",
      "phase": "overview_results",
      "mode": "overview",
      "elapsedMs": 5120,
      "timeoutMs": 5000
    }
  }
}
```

`details.reason` values:

| Value | Meaning |
|-------|---------|
| `timeout` | Search exceeded the adapter time budget |
| `internal_error` | Unexpected failure (see `error` and `message`) |

`details.phase` identifies where the failure occurred, e.g. `overview_prepare`, `overview_count`, `overview_results`, `detail_fetch`.

---

# 11. Content Visibility Rules

Visibility is derived from the host CMS’s native permissions. Adapters may expose optional configuration for guest discovery of restricted teasers.

## Guest sessions (not logged in)

- **Public content** (guest can view): included with `accessLevel: public`, `answerPolicy: full`.
- **Restricted content** (guest cannot view): included only when the adapter is configured to allow guest discovery of restricted teasers. Returned with `accessLevel: restricted`, `answerPolicy: summary_only`, and **summary/description only** in `content` (never the full body).
- When that option is disabled: **public content only**.

## Registered sessions (logged in)

- Return all content the current user can view.
- `accessLevel: public` when guests can also view the resource.
- `accessLevel: tenant` when guests cannot view the resource (member-only or customer-specific content).
- Always `answerPolicy: full` for resources the user can view.

## Configuration

Adapters should document how operators enable or disable guest restricted discovery (for example, by selecting a CMS group or role whose viewable content may appear as teasers). Leave unset/disabled to serve public content only to guests.

---

# 12. Candidate Reranking

The Assistant Core shall:

1. Request **overview** candidates from the CMS Adapter.
2. Evaluate candidate relevance using `title` and `snippet` only.
3. Select the most relevant candidates.
4. Request **detail** content for the selected candidate IDs.
5. Generate answers using the returned authorized content.

The CMS Adapter shall not participate in reranking.

When `meta.truncated` is true, the Assistant Core should refine `searchTerms`, retry overview with `match: and`, or use `match: exact` for multi-word phrases before reranking.

---

# 13. Timeouts and Retry Policy

## CMS Adapter

Maximum response time:

```text
5 seconds
```

Recommended timeout:

```text
3 seconds
```

## Assistant Core

If retrieval fails:

- One retry may be attempted.
- Exponential backoff is recommended.

---

# 14. Logging and Data Retention

## Assistant Core May Store

- Conversation identifiers
- User questions
- Generated search terms
- Selected sources
- Feedback ratings

## Assistant Core Must Not Persist

- Restricted documentation bodies
- Tenant-specific documentation bodies

outside temporary processing.

---

# 15. API Authentication

Requests from Assistant Core to CMS Adapter should be authenticated.

Recommended methods:

- HMAC signature
- JWT service authentication
- Mutual TLS

Implementation is deployment-specific.

---

# 16. Contract Testing Requirements

The CMS Adapter implementation shall provide contract compliance tests.

The Assistant Core implementation shall validate against the published API contract.

Contract tests shall verify:

- Success responses
- Validation failures
- Expired sessions
- Empty search results
- Restricted content handling

---

# 17. Mock API Requirements

A mock CMS Adapter shall be provided.

The mock shall support:

- Public content
- Restricted content
- Tenant-specific content
- Empty search results
- Expired sessions
- Validation errors
- Internal errors

The Assistant Core team must be able to develop independently using the mock.

---

# 18. Responsibility Boundary

## CMS Adapter Guarantees

The CMS Adapter guarantees:

- Authentication correctness
- Authorization correctness
- Customer isolation
- Content ownership validation

## Assistant Core Guarantees

The Assistant Core guarantees:

- Search-term generation
- Candidate reranking
- Answer generation
- Citation formatting

---

# 19. Adapter Contract

```typescript
interface CmsAssistantAdapter {
  startSession(): Promise<AssistantSession>;

  searchCandidates(
    request: SearchRequest
  ): Promise<SearchCandidates>;

  submitFeedback(
    request: FeedbackRequest
  ): Promise<void>;
}
```

---

# 20. Development Workflow

## Phase 1

Implement:

- API contract
- Mock adapter
- Assistant Core integration

Both teams may develop independently.

## Phase 2

Implement:

- CMS Adapter for the target platform
- Authentication integration
- Authorized search

## Phase 3

Implement:

- Tenant-specific documentation
- Security validation
- Load testing

---

# 21. Success Metrics

Primary KPI:

```text
AI Assistant Usage Count
```

Secondary KPIs:

- Positive feedback ratio
- Conversation completion rate
- Documentation discovery rate
- Reduction in support inquiries
- Frequently unanswered question count

---

# Macareux Atlas Framework

**Knowledge belongs to the CMS.  
Understanding belongs to AI.  
Trust belongs to the boundary between them.**