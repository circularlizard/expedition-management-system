# Outbound Communications, Template Addressing Policies, Cohort Broadcasts & Signed Offer Action Links

**Document Status:** Completed & Archived (implemented in `ems-plugin` v1.0.55–v1.0.56)  
**Companion Baseline:** `01_TARGET_DOMAIN_AND_IA.md` & `02_TARGET_DATA_MODEL_AND_CONTRACTS.md`  
**Scope:** Template-level CC/BCC addressing rules (`addressing_policy`), unified recipient resolution (`TemplateRecipientResolver`), zero-exposure individual dispatch, batched cohort/team broadcassts in `Emails & Notifications` (`ems-emails`), unification with `<TeamEmailDispatchModal />`, role-separated Place Offers (Parents, Networkers, shared-email deduplication), signed email action links (`OfferActionTokenService`), and the branded confirmation screen (`[ems-offer-confirm]`).

---

## 1. Architectural Rationale & Separation of Concerns

The Expedition Management System (EMS) is the system of record for active cohort sign-ups (`ems_participant_signups`, `ems_expedition_signups`), cross-stage team/event allocations (`ems_cohorts` / `ems_team_members`), training compliance, and route planning, while Online Scout Manager (OSM) remains the master record for full PII, medicals, risk assessments, payments, and live event attendance.

* **Why Cohort & Team Broadcasts Belong in the EMS:**
  * **Cohort Segmentation:** OSM holds historical and multi-year Explorer records as well as Explorers whose units have not yet shared them with a SEEE section. Only the EMS holds the clean, reconciled list of active 2026/2027 Silver and Gold expedition sign-ups.
  * **Pre-Event Reach:** Until teams accept Place Offers and are pushed to confirmed OSM events, OSM does not have an accurate recipient list.
  * **Full-Season Retention:** WordPress + FluentSMTP archives dispatch history in `ems_notification_logs` for up to 12 months, whereas OSM drops sent email history after 90 days.
* **Zero-Exposure Privacy Guarantee:**
  * Under UK GDPR and Scout safeguarding standards, bulk emails to young people and parents must **never** place multiple unrelated recipients in `To:` or `CC:`.
  * Putting all recipients in `BCC:` on a single message breaks per-recipient token personalisation (`{{explorer_name}}`), prevents per-family delivery tracking, and increases spam-filtering risk.
  * Therefore, **every recipient unit receives its own discrete individual email**, with optional Leader/Mailbox copies handled via explicit template addressing policies.
* **Parental Consent Precedence:**
  * For informational updates (cohort broadcasts, team notices, route reminders), one combined individual email per family (`To: Explorer`, `CC: Linked Parent(s)`) keeps the family thread together without exposing other families' addresses.
  * For **consent-bearing Place Offers**, parental consent takes precedence: under-18 Explorers never receive Accept/Decline action links; only Parents/Carers (and adult **Networkers**) receive approval links.

---

## 2. Template-Level Addressing & CC/BCC Policy (`addressing_policy`)

Rather than hardcoding CC/BCC logic inside individual dispatchers or UI modals, every template in `ems_email_templates` defines a structured `addressing_policy` JSON object editable in **EMS → Emails & Notifications → Templates (`{{tokens}}`)**.

### 2.1 Database Schema Change (`ems_email_templates`)
Add an `addressing_policy` column via `dbDelta()` in `Table_Installer.php` (bumping `EMS_DB_VERSION`):

```sql
ALTER TABLE {$wpdb->prefix}ems_email_templates
    ADD COLUMN addressing_policy LONGTEXT NULL AFTER body;

```

### 2.2 Canonical `addressing_policy` JSON Contract

```json
{
  "primary_to": "explorer",
  "cc_rules": {
    "linked_parents": true,
    "second_parent": true,
    "unit_leader": false,
    "assigned_lic": false,
    "custom_emails": []
  },
  "bcc_rules": {
    "unit_leader": false,
    "assigned_lic": false,
    "shared_mailbox": false,
    "custom_emails": []
  },
  "leader_copy_mode": "single_digest",
  "allow_dispatch_override": true,
  "reply_to": "expeditions@sesscouts.org.uk"
}

```

#### Field Semantics & Guardrails

* **`primary_to` (`'explorer' | 'parent' | 'unit_leader' | 'lic' | 'admin'`):** Enforces single-recipient-unit dispatch. Multi-explorer `To:` headers are architecturally impossible.
* **`cc_rules.linked_parents` (`boolean`):** Resolves `COALESCE(NULLIF(e.parent_email, ''), NULLIF(s.parent_email, ''))` plus any secondary parent email synced from OSM (`ems_osm_explorers`) for that specific Explorer.
* **`cc_rules.second_parent` (`boolean`):** When `primary_to === 'parent'`, places `Parent 1` in `To:` and `Parent 2` (if distinct and synced in OSM) in `CC:`.
* **`cc_rules.unit_leader` / `bcc_rules.unit_leader` (`boolean`):** Resolves the DofE Unit Leader email(s) mapped to the Explorer's `unit_id` in `ems_units`.
* **`cc_rules.assigned_lic` / `bcc_rules.assigned_lic` (`boolean`):** Resolves the Leader in Charge email(s) assigned to the relevant Practice and/or Qualifier `expedition` post (`_ems_lic_user_id` / `_ems_lic_volunteer_id`).
* **`bcc_rules.shared_mailbox` (`boolean`):** Copies the configured SEEE shared mailbox (`expeditions@sesscouts.org.uk`).
* **`leader_copy_mode` (`'single_digest' | 'per_email_bcc'`):**
* **`single_digest` (default for batch & broadcast sends):** Prevents flooding a Leader's or `expeditions@` inbox with 80+ identical copies during a bulk send. Instead of attaching the Leader/mailbox as a raw SMTP `BCC:` on every Explorer email, the dispatcher sends **one** `[Leader / Archive Copy]` summary email containing batch metadata (recipient count, target filter, timestamp) and a rendered sample body, while `ems_notification_logs` retains the full per-Explorer audit trail.
* **`per_email_bcc`:** Attaches the address as a standard SMTP `BCC:` header on each individual message (intended only for low-volume 1:1 transactional events such as single sign-up confirmations or individual transfer alerts).


* **`allow_dispatch_override` (`boolean`):** When `true`, interactive dispatch UIs (`Send Broadcast` and `<TeamEmailDispatchModal />`) pre-populate their CC/BCC toggles from the template's `addressing_policy` while allowing the Coordinator to adjust them for that specific batch.

### 2.3 Default Addressing Policies Across System Templates

| Template Slug | Trigger | Primary `To:` | Default `CC:` | Default `BCC:` / Copy Mode | Dispatch Override? |
| --- | --- | --- | --- | --- | --- |
| `signup_received` | Event (`ems.signup.received`) | Explorer | `linked_parents` | None (`leader_signup_notice` handles Unit Leader) | No |
| `signup_chaser` | Cron / Manual | Explorer | `linked_parents` | `unit_leader` (`single_digest`) | Yes (Manual) |
| `expedition_place_offer_parent` | Manual Batch (Consent-Gated) | Parent *(or Adult Networker)* | `second_parent` | None (logged in `ems_notification_logs`) | Yes |
| `expedition_place_offer_explorer` | Manual Batch (Info Only) | Explorer *(under-18, distinct email)* | None | None | No |
| `offer_response_receipt` | Event (`ems.offer.responded`) | Explorer | `linked_parents` | None | No |
| `general_cohort_update` | Manual Broadcast | Explorer | `linked_parents` | Optional `assigned_lic` / `unit_leader` / `shared_mailbox` (`single_digest`) | Yes |
| `team_update` | Manual Broadcast | Explorer | `linked_parents` | `assigned_lic` (`single_digest`) | Yes |
| `training_reminder` | Cron (Communicated deadline) | Explorer | `linked_parents` | None | No |
| `route_card_due` | Cron (Communicated deadline) | Explorer | `linked_parents` | `assigned_lic` (`single_digest`) | No |
| `route_card_submitted` | Event (`ems.route_card.submitted`) | Assigned LiC | `shared_mailbox` | None | No |
| `route_card_reviewed` | Event (`ems.route_card.reviewed`) | Explorer | `linked_parents` | `assigned_lic` (`single_digest`) | No |
| `offer_queried_admin` | Event (`ems.offer.responded`) | `shared_mailbox` | None | None | No |

---

## 3. Shared Backend Architecture (`NotificationsModule`)

All outbound email paths—Event Bus listeners, daily WP-Cron deadline chasers, `<TeamEmailDispatchModal />`, and the Cohort/Team Broadcast tool—route through two shared services in `src/Modules/Notifications/Services/`:

### 3.1 `TemplateRecipientResolver`

Given a target context (`expedition_signup_id`, `scout_id`, `team_id`, or `expedition_id`) and an `addressing_policy`, returns a deterministic `ResolvedMessageEnvelope` (or pair of envelopes for role-separated Place Offers):

* **Address Normalization & Deduplication:** Normalizes emails (lowercase, trimmed) and deduplicates across `To:`, `CC:`, and `BCC:` so a parent listed in both Form 7 and OSM is never CC'd twice, and any `CC:`/`BCC:` matching `To:` is stripped.
* **Informational Broadcast Fallback:** When `primary_to === 'explorer'` and `explorer_email` is blank, promotes `parent_email` to `To:` so families without a youth email still receive informational updates.
* **Role-Separated Place Offer Resolution (Consent-Gated):**
1. **Networker / Adult Check (`isAdultParticipant()`):** Evaluates `age_on_offer_date >= 18` from `COALESCE(e.dob, s.dob)` OR membership in a Network unit. Adult Networkers are treated as self-approving participants: they receive `expedition_place_offer_parent` (with signed action links) directly and skip `expedition_place_offer_explorer`.
2. **Shared Parent & Explorer Email Check:** If `!isAdultParticipant()` and `explorer_email` is blank **or** matches any resolved parent email (`p1_email`, `p2_email`, `s.parent_email`), `expedition_place_offer_explorer` is suppressed so the shared inbox receives **one** approval-capable email (`expedition_place_offer_parent`), never duplicates.
3. **Distinct Under-18 Explorer + Parent Emails:** Dispatches `expedition_place_offer_parent` (`To: Parent 1`, `CC: Parent 2`) **with** signed action links, and `expedition_place_offer_explorer` (`To: Explorer`, no CC) **without** action links.
4. **Missing Parent Email Guard:** If `!isAdultParticipant()` and no valid parent email exists, marks the member as a pre-flight blocker (`missing_parent_email`) so approval links are never sent to a minor.



### 3.2 `BroadcastDispatchQueue` (Batched Background Dispatch)

Sending 80–150 individual personalised emails synchronously in one HTTP request risks PHP max-execution timeouts and SMTP provider rate-limiting.

1. **Batch Creation (`POST /wp-json/ems/v1/notifications/broadcast/dispatch`):**
* Validates `confirm_dispatch === true` and assigns a UUID `batch_id`.
* Writes one row per deduplicated recipient into `ems_notification_logs` with `status = 'queued'`, `batch_id`, `template_slug`, `recipient_to`, `recipient_cc`, and serialised `token_context`.
* Queues one `single_digest` summary row if configured in `addressing_policy`.


2. **Chunked Worker (`ems_process_notification_batch` WP-Cron / Action Scheduler hook):**
* Processes chunks of **20 messages per tick** (every 15 seconds until `queued = 0`), sending each discrete email via `wp_mail()` / FluentSMTP and updating `status = 'sent' | 'failed'` + `sent_at` + `error_message`.
* Exposes live progress via `GET /wp-json/ems/v1/notifications/batches/{batchId}` (`total`, `sent`, `failed`, `queued`) so the admin UI displays a real-time progress bar.



### 3.3 `ems_notification_logs` Schema Additions

Ensure `ems_notification_logs` supports batch grouping, CC/BCC audit visibility, and queue state:

* `batch_id VARCHAR(36) NULL` (indexed — groups bulk broadcasts and Place Offer runs into a single expandable row in the **12-Month Dispatch Archive**)
* `dispatch_mode VARCHAR(24) NOT NULL DEFAULT 'immediate'` (`immediate | batched | digest_copy`)
* `recipient_to VARCHAR(255) NOT NULL`
* `recipient_cc TEXT NULL`
* `recipient_bcc TEXT NULL`
* `status VARCHAR(20) NOT NULL DEFAULT 'sent'` (`queued | sent | failed | skipped_no_email`)

---

## 4. Target UI Design (`EMS → Emails & Notifications`)

### 4.1 Tab Structure (`ems-emails`)

Expand the existing `Emails & Notifications` hub to four cohesive tabs:

1. **`Templates ({{tokens}})`** — Template list & editor, including the **Recipients & CC/BCC Defaults** card.
2. **`Send Broadcast`** — Audience-targeted cohort & team communication builder.
3. **`12-Month Dispatch Archive`** — Searchable `ems_notification_logs` table grouped by `batch_id` (expandable to inspect individual `To:`, `CC:`, and delivery status per Explorer).
4. **`Automated Cron & Chaser Rules`** — Toggles and schedule visibility for deadline-driven chasers.

### 4.2 `Templates` Editor — Recipients & CC/BCC Defaults Card

Placed directly beneath `Subject` and `Reply-To` in the Template Editor:

* **Primary Recipient (`To:`):** Select (`Explorer — Individual email per participant`, `Parent / Carer`, `Unit Leader`, `Leader in Charge`, `Shared Mailbox`).
* **Default `CC:` Recipients:** Checkboxes (`[x] Linked Parent(s)`, `[ ] Second Parent`, `[ ] Unit Leader`, `[ ] Assigned LiC`) + optional `Additional CC emails` tag input.
* **Default `BCC:` / Leader Copy:** Checkboxes (`[ ] Unit Leader`, `[ ] Assigned LiC`, `[ ] Shared Mailbox (expeditions@sesscouts.org.uk)`) + radio selector:
* `(•) Send 1 summary copy per batch (recommended — prevents inbox flooding)`
* `( ) BCC on every individual email`


* **Allow Override at Dispatch:** Checkbox (`[x] Allow coordinator to adjust CC/BCC options when sending`).

### 4.3 `Send Broadcast` Workspace (2-Column Compose + Audience Builder)

```text
+---------------------------------------------------------------------------------------------------+
| Emails & Notifications                                                                            |
| [ Templates ({{tokens}}) ]  [ *Send Broadcast* ]  [ 12-Month Dispatch Archive ]  [ Cron Rules ]   |
+---------------------------------------------------------------------------------------------------+
| 1. AUDIENCE & ADDRESSING (Left 42%)                  | 2. MESSAGE COMPOSER (Right 58%)            |
|------------------------------------------------------|--------------------------------------------|
| Audience Scope:                                      | Load Template: [ General Cohort Update v ] |
| (•) Expedition Cohort (Active Sign-ups)              |                                            |
| ( ) Specific Expedition Event / Team(s)              | Subject:                                   |
|                                                      | [ Silver & Gold Expedition Planning Update ] |
| Filters:                                             |                                            |
| Level:  [ All ] [ *Silver* ] [ *Gold* ]              | Insert Token:                              |
| Mode:   [ *All* ] [ Foot ] [ Biking ] [ Paddling ]   | [{{explorer_name}}] [{{dofe_level}}]       |
| Stage:  [ *Active Form 7 Sign-ups*               v ] | [{{transport_mode}}] [{{unit_name}}]       |
|                                                      | [{{portal_url}}] [{{team_code}}]           |
| [x] Deduplicate by Scout ID / Email (2 merged)       |                                            |
| [x] Exclude Declined / Cancelled sign-ups            | Body:                                      |
|                                                      | +----------------------------------------+ |
| Addressing & Privacy (Zero-Exposure):                | | Hi {{explorer_name}},                  | |
| To:  Individual email per Explorer (locked)          | |                                        | |
| CC:  [x] Linked Parent(s)                            | | Ahead of our upcoming {{dofe_level}}   | |
|      [ ] Unit Leader                                 | | planning milestones...                 | |
| BCC: [ ] Assigned LiC (1 summary copy)               | +----------------------------------------+ |
|      [ ] Shared Mailbox (expeditions@)               |                                            |
|                                                      | Live Sample Preview (Adam Taylor):         |
| Matched: 84 Explorers · 81 Parent CCs · 2 No Email   | To: adam@example.com | CC: parent@ex.com   |
| [ Review & Dispatch (84 Recipients)... ]             | "Hi Adam, Ahead of our upcoming Silver..." |
+---------------------------------------------------------------------------------------------------+

```

#### Audience Filter Modes

1. **Expedition Cohort (Active Sign-ups) — For Season-Wide Updates:**
* **Award Level:** Multi-select pills (`Silver`, `Gold`).
* **Transport Mode:** `All`, `Foot`, `Biking`, `Paddling`.
* **Sign-up Cohort Filter:** `Active Form 7 Sign-ups` (default), `Form 6 Missing Form 7`, or `All Reconciled Sign-ups`.
* **Automatic Deduplication:** Deduplicates matched rows by `scout_id` when `scout_id > 0` (falling back to normalised `explorer_email` when `scout_id = 0`) so an Explorer with multiple sign-up submissions receives only one email.


2. **Specific Expedition Event / Team(s) — For Future Team Communications:**
* **Stage:** `Practice`, `Qualifier`, or `Both`.
* **Expedition Event:** Dropdown (`H-SP1`, `H-SQ2`, etc.) or multi-select **Team(s)** (`H-SP1-1`, `H-SP1-2`, etc.).
* Automatically resolves effective stage members (including `split_alternate` members via `override_expedition_id`) and pre-ticks `BCC Assigned LiC (1 summary copy)` when enabled on the selected template.



### 4.4 Unified Pre-Flight Confirmation Modal (`<TeamEmailDispatchModal />`)

Clicking **`Review & Dispatch (N Recipients)...`** opens the shared `<TeamEmailDispatchModal />` extended with `mode: 'place_offer' | 'compliance_reminder' | 'broadcast'`:

1. **Pre-Flight Warnings Banner:** Highlights missing primary emails (excluded automatically with reason `skipped_no_email`), missing parent emails on under-18 Place Offers (`missing_parent_email` hard blocker), duplicate rows merged, or unpopulated team tokens (`{{team_code}}`) when sending to unassigned cohort sign-ups.
2. **Searchable Recipient Checklist (with Explorer 360 Links):** Lists every individual recipient (`To:` + `CC:` pills, plus `Parent Approval + Youth Info` / `Shared Email — Parent Offer Only` / `Networker` badges in Place Offer mode), with clickable Explorer names opening the **Explorer 360** drawer and checkboxes to exclude individuals.
3. **Explicit Confirmation & Live Batch Progress:** Requires checking `I confirm I have reviewed the recipients and addressing settings`, then submits to `BroadcastDispatchQueue` and renders an inline progress bar (`Sent 60 / 84...`) until complete.

---

## 5. Consent-Gated Place Offers, Signed Action Links & Confirmation Screen

### 5.1 Role-Separated Place Offer Dispatch Matrix

Because under-18 Explorers cannot legally or financially approve an expedition Place Offer on their own behalf, `ExpeditionOfferDispatcher` uses paired templates under a single `batch_id`:

| Participant / Email Scenario | `expedition_place_offer_parent` (With Signed Action Links) | `expedition_place_offer_explorer` (Info Only, Zero Links) | Pre-Flight Check Status |
| --- | --- | --- | --- |
| **1. Under-18 Explorer, distinct Explorer & Parent emails** | Sent (`To: Parent 1`, `CC: Parent 2`) | Sent (`To: Explorer`) | Ready (2 emails) |
| **2. Under-18 Explorer, Explorer & Parent share the same email** | Sent (`To: Shared Email`, `CC: Parent 2` if distinct) | **Suppressed** (deduplicated) | Ready (1 email — shared address) |
| **3. Under-18 Explorer, Explorer email blank, Parent email present** | Sent (`To: Parent 1`, `CC: Parent 2`) | **Suppressed** | Ready (1 email — parent only) |
| **4. Under-18 Explorer, Parent email missing (only youth email)** | **Blocked** | **Blocked** | **Pre-Flight Blocker:** `Missing parent email` |
| **5. Networker (18+ / Network unit)** | Sent (`To: Networker`) | **Suppressed** | Ready (1 email — adult participant) |

* **Portal Parity (`[ems-portal]`):** When an under-18 Explorer logs into `[ems-portal]` via OIDC, they can view their offered dates and teammates, while the Accept/Query/Decline controls are disabled with *"Awaiting parent/carer approval"*. Parents and Networkers retain full portal action controls alongside email action links.

### 5.2 Token Structure & Security Guardrails (`OfferActionTokenService`)

* **Stateless HMAC-SHA256 Token:** Base64URL-encoded payload signed with `hash_hmac('sha256', $payload, wp_salt('auth'))`:
```json
{
  "tm_id": 412,
  "signup_id": 104,
  "actor_role": "parent",
  "offer_epoch": 1796040000,
  "exp": 1798761599
}

```


* **Single Token + UI Hint (`action`):** `{{offer_accept_url}}`, `{{offer_query_url}}`, and `{{offer_decline_url}}` share the same signed `t` token with `?action=accept|query|decline` as a UI pre-selection hint.
* **Zero-Mutation on `GET` (Link-Scanner Safe):** `GET /wp-json/ems/v1/public/offer-token?t=...` is strictly read-only so email security scanners (Safe Links, Mimecast, Proofpoint) cannot trigger accidental responses. State changes occur exclusively via `POST /wp-json/ems/v1/public/offer-token/respond`.
* **Automatic Invalidation & Expiry:** `offer_epoch` is bound to `strtotime($member->notified_at)` (reassignment invalidates old links immediately), and `exp` enforces `DeadlinePolicyService::getPlaceOfferHardCutoffTimestamp()`.
* **Strict Unauthenticated PII Redaction:** The public token endpoint returns **only** the Explorer's display name, Award Level, Transport Mode, Team code, Practice/Qualifier dates, `date_conflict_pending` notice (if set), current `offer_status`, communicated deadline, and configured declaration text—never teammates' full names, medical/ASN details, or email addresses.

### 5.3 Configurable Acceptance Declaration & Branded Confirmation Page (`[ems-offer-confirm]`)

* **Configurable Declaration Setting:** Stored in `ems_deadline_policies` / `ems_settings` (`offer_acceptance_declaration`), editable in **Settings & System → Deadlines & Cutoffs** (defaulting to attendance commitment across Practice & Qualifier, parent/carer consent, and OSM payment/medical completion).
* **Branded Front-End Page (`/expedition-offer/`):** Rendered inside the standard WordPress/Elementor site header and footer (`see-expeditions.org.uk`) with `.ems-portal-root` Scouts Scotland palette (`#003982` Navy, `#006ddf` Primary Blue, `#ffe627` Yellow).
* **Mandatory Declaration Gate:** Selecting **Accept** displays the `offer_acceptance_declaration` callout and keeps **Confirm Acceptance** disabled until the agreement checkbox is ticked. Submitting `POST` records `responded_via = 'email_link'`, `responded_actor_role` (`parent` or `networker`), `offer_responded_at`, and client IP in `ems_team_members` / `ems_audit_logs`, fires `ems.offer.responded`, and sends a confirmation receipt (`offer_response_receipt`) to both Explorer and linked Parent(s).

---

## 6. REST API Contracts (`/wp-json/ems/v1/`)

Admin routes require `manage_options` and WordPress REST nonce verification (`X-WP-Nonce`). Public offer-token routes validate the HMAC signature and expiry server-side without requiring login.

| Route | Method | Auth / Policy | Purpose |
| --- | --- | --- | --- |
| `ems/v1/notifications/templates` | `GET`, `POST` | `manage_options` | List/create templates including `addressing_policy` JSON |
| `ems/v1/notifications/templates/{id}` | `PATCH`, `DELETE` | `manage_options` | Update template subject, body, and `addressing_policy` |
| `ems/v1/notifications/broadcast/preview` | `POST` | `manage_options` | Resolve audience filters, deduplicate recipients, apply `TemplateRecipientResolver`, and return warnings + rendered sample |
| `ems/v1/notifications/broadcast/dispatch` | `POST` | `manage_options` | Queue individual emails in `ems_notification_logs` under a new `batch_id` and schedule chunked worker |
| `ems/v1/notifications/batches/{batchId}` | `GET` | `manage_options` | Poll live batch queue progress (`total`, `queued`, `sent`, `failed`) |
| `ems/v1/notifications/logs` | `GET` | `manage_options` | Query 12-month dispatch archive grouped by `batch_id` or filtered by `scout_id` / `template_slug` |
| `ems/v1/public/offer-token` | `GET` | Signed HMAC Token | Read-only offer context, deadline status, and `offer_acceptance_declaration` (strict PII redaction) |
| `ems/v1/public/offer-token/respond` | `POST` | Signed HMAC Token | Record `accepted` (requires declaration checked), `queried` (requires note), or `declined`; fire `ems.offer.responded` & receipt |

---

## 7. Agentic Implementation Sequence

1. **Schema, Addressing Resolver & Offer Token Engine:**
* Add `addressing_policy` to `ems_email_templates`, batch/queue columns (`batch_id`, `dispatch_mode`, `recipient_to`, `recipient_cc`, `recipient_bcc`, `status`) to `ems_notification_logs`, and `responded_via` / `responded_actor_role` to `ems_team_members` in `Table_Installer.php`.
* Implement `TemplateRecipientResolver` (handling `single_digest`, Networkers, shared Parent/Explorer email deduplication, and `missing_parent_email` blockers), `BroadcastDispatchQueue` (20-per-tick chunked worker), and `OfferActionTokenService`.
* Migrate `ExpeditionOfferDispatcher` and `ChaserDispatcher` onto `TemplateRecipientResolver`, adding `offer_acceptance_declaration` to `DeadlinePolicyService`.
* Add PHPUnit tests covering zero multi-recipient `To:` headers, `scout_id` + email deduplication, `single_digest` summary copies, Networker vs. under-18 split dispatch, shared Parent/Explorer email suppression, link-scanner `GET` safety, declaration gating, and hard-cutoff expiry.


2. **Admin `Send Broadcast` UI, Template CC Editor & Branded Confirmation Shortcode:**
* Add the **Recipients & CC/BCC Defaults** card to the `Templates` editor, the `Send Broadcast` tab, and grouped `12-Month Dispatch Archive` in `ems-emails`, unifying `<TeamEmailDispatchModal mode="broadcast" />` with live batch progress polling.
* Build the `[ems-offer-confirm]` React shortcode (preserving Elementor/theme chrome + `.ems-portal-root` Scouts Scotland palette) and disable Accept/Query/Decline buttons in `[ems-portal]` when viewed by an under-18 Explorer.
* Add Vitest tests covering audience filter switching, template CC/BCC inheritance, pre-flight missing-parent blockers, and `[ems-offer-confirm]` declaration gating.


