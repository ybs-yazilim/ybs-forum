# YBS Forum — External Integration API (v1) — short English summary

Full documentation (Turkish): `docs/API.md`. This page is a compact reference for integrators.

Purpose: export forum members to your ERP/CRM ("YBS system"), hand the **correct e-mail addresses** to the YBS *Advertising Management* (e-mail newsletter) module, and report newsletter opt-outs / invalid addresses back to the forum. Two modes work together: **pull** (YBS calls `GET` endpoints any time) and optional **push** (the forum POSTs signed batches on a schedule).

## Invariants

1. An address that unsubscribed, is suppressed, invalid, or has no consent **never** appears in the marketing contact list. No sync, re-run, import or API call can lift a suppression or switch a member's newsletter consent on. **There is no endpoint to remove a suppression.** Re-subscription happens only through the member's own double opt-in.
2. A suppression reported by YBS is only **added** (`POST /suppressions`); the owner's newsletter consent (all accounts sharing the address) is switched **off**. A reason can only be strengthened (`complaint` > `bounce_hard` > `unsubscribed` > `admin` > `bounce_soft`), never weakened.
3. "Correct address" = account valid and not banned, syntactically valid e-mail, not on the suppression list, explicit consent given.
4. Least privilege: separate scopes. The server always stamps `source = ybs_api` on API-added suppressions (the client `source` is ignored). Externally reported `bounce_hard` / `complaint` only stops e-mail delivery; it never triggers deleting a member. For administrator/moderator accounts `bounce_hard` / `complaint` are refused (`protected_address`) so account-recovery mail cannot be cut off.

## Setup

1. Administration → System → **Integration (API)**: tick **Enable the API** (it is **off by default**; while off every `/api/v1/` call, `ping` included, returns `503 api_disabled`).
2. Create a key (name, scopes, allowed IPs, optional expiry, per-minute limit). The key (`ybsf_` + 64 hex chars) is shown **once**; only its SHA-256 is stored.
3. `curl -H "Authorization: Bearer ybsf_…" https://FORUM/api/v1/ping`

## Authentication & limits

* Only the `Authorization: Bearer <key>` header; a key in the query string is rejected (`400 key_in_query`).
* HTTPS required (localhost exempt). The check prevents accidental plain-HTTP use and trusts the proxy headers `X-Forwarded-Proto` / `CF-Visitor` (Cloudflare Flexible); it is not a defence against a network attacker — the IP allow-list and TLS are the real protection. IP allow-list (CIDR), expiry, revoke, renew (old key dies immediately).
* Per-key rate limit (`429 rate_limited`, `Retry-After`, `X-RateLimit-*` headers); per-IP lock-out after repeated failed authentication (`429 locked_out`). No cookies/session, no CORS, `Cache-Control: no-store`. Banned IPs cannot reach the API.
* Errors: `{"ok":false,"error":{"code":"…","message":"…"}}`. Codes: `invalid_parameter`, `invalid_json`, `key_in_query`, `missing_key`, `invalid_key`, `revoked_key`, `expired_key`, `ip_not_allowed`, `insufficient_scope`, `https_required`, `not_found`, `method_not_allowed`, `cursor_ahead` (409), `cursor_expired` (410), `payload_too_large`, `unsupported_media_type`, `validation_failed`, `too_many_items`, `rate_limited`, `locked_out`, `server_error`, `api_disabled`.
* Machine dates are ISO 8601 UTC (`2026-11-25T14:03:00Z`). Cursor pagination: `limit` ≤ 500, `next_cursor` (opaque).

## Scopes

`members:read` (no e-mail) · `members:email` · `members:profile` (full name, phone, career, location… — administrator keys only) · `marketing:read` (carries e-mail, name and member id) · `suppressions:read` (the member id appears only when the key also has `members:email`) · `suppressions:write`.

## Endpoints

| Method & path | Scope | Notes |
|---|---|---|
| `GET /api/v1/ping` | any | version, time, key scopes, `changes.latest_id` |
| `GET /api/v1/members?cursor&limit&updated_since&state` | `members:read` | each member has `marketing:{eligible,status,changed_at}`; `email` only with `members:email`; `profile` only with `members:profile` |
| `GET /api/v1/members/{id}` | `members:read` | single member |
| `GET /api/v1/marketing/contacts?cursor&limit` | `marketing:read` | **only correct addresses**: `{member_id,email,name,consent_at,lang,source:"forum"}`; `consent_at` is `null` when no consent timestamp was recorded |
| `GET /api/v1/changes?since_id&limit` | `members:read` | `{id,type,member_id,at}`; types: `created`, `email_changed`, `status_changed`, `consent_changed`, `suppressed`, `updated`, `deleted` (tombstone: member id only) |
| `GET /api/v1/suppressions?since&cursor&limit` | `suppressions:read` | suppression list (no notes) |
| `POST /api/v1/suppressions` | `suppressions:write` | `{"items":[{"email","reason":"unsubscribed\|bounce_hard\|complaint","source":"ybs","note"}]}`, ≤ 500 items; idempotent; response `{added,strengthened,unchanged,invalid,errors[]}`; `bounce_soft` / `admin` are not accepted |

`marketing.status`: `subscribed` (eligible) · `no_consent` · `unsubscribed` · `bounced` · `complaint` · `suppressed` · `ineligible`.

## Incremental sync recipe (pull)

1. Once: read `latest_id` (from `ping`), page through `GET /members`, then `GET /marketing/contacts` and `GET /suppressions`.
2. Every few minutes: `GET /changes?since_id=<last>`; for each distinct `member_id`: `deleted` → remove; otherwise `GET /members/{id}` and add/update (when `marketing.eligible`) or remove (when not eligible) from the newsletter list. Persist `next_since_id` only after processing. `409`/`410` → redo the initial import.
3. Report opt-outs / bounces / complaints with `POST /suppressions`. Once a day reconcile: pull `/marketing/contacts` and drop from YBS any address that is no longer listed.

## Push (forum → YBS, optional)

Configure **target URL**, **signing secret**, data scopes, schedule (every 1/3/6/12/24 h or specific local times) and optionally "allow private network" under *Integration (API) → Synchronisation (push)*; add a cron job `*/5 * * * * php /path/tools/api_sync.php`. "Synchronise now", "Dry run" (counts only) and an **emergency stop** are available.

* Request: `POST` JSON (≤ 200 changes + ≤ 200 suppression records per request) with `X-YBS-Signature: t=<unix>, v1=<hex>` where `hex = HMAC-SHA256(secret, "<t>.<raw body>")`; accept only `|now − t| ≤ 300 s`; compare in constant time. Also `X-YBS-Batch`, `X-YBS-Attempt`, `X-YBS-Event: sync`. Reply with any `2xx`. A retried batch keeps its `batch` id (de-duplicate on it).
* Retries: 1 min, 5 min, 15 min, 1 h, 3 h (6 attempts) → **dead letter**: the stream stops until an administrator chooses *Retry* or *Skip*. The delivery log holds no personal data.
* SSRF protection: http(s) only (**public internet targets must use https**; plain http is for private networks only), resolved IPs are checked and the connection is pinned to the verified IP, redirects are **not** followed, 10 s timeout, 64 KB response cap. Link-local/metadata (`169.254.0.0/16`, `fe80::/10`), multicast and reserved ranges are always refused; loopback/private ranges only with the explicit **Allow private network** box.

```python
import hmac, hashlib, re, time
def verify(header, body: bytes, secret, tolerance=300):
    m = re.fullmatch(r"t=(\d{9,11}),\s*v1=([0-9a-f]{64})", header.strip())
    if not m or abs(time.time() - int(m.group(1))) > tolerance: return False
    mac = hmac.new(secret.encode(), m.group(1).encode() + b"." + body, hashlib.sha256).hexdigest()
    return hmac.compare_digest(mac, m.group(2))
```

## Manual export (fallback)

Administration → Integration (API) → Export: members as CSV/JSON (choose e-mail / profile fields), and "marketing contacts (correct addresses)" CSV. Admin only, same invariants, every download is logged; spreadsheet formula injection is neutralised in CSV cells.
