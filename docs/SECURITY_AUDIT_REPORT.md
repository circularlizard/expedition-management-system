# Security Audit Report — Expedition Management System (`expedition-management-system`)

**Audit Date:** 2026-11-29  
**Audit Scope:** Strictly read-only application security review of `./expedition-management-system`, covering `plugins/ems-plugin` (including the consolidated `src/Modules/RouteEngine/` module), `packages/contracts`, `bin/package.sh`, `bin/deploy.sh`, and dependency manifests (`composer.lock`, `package-lock.json`).  
**Repository Structure Note:** `plugins/ems-route-card-engine` no longer exists as a standalone plugin directory; its REST controllers, GPX/DEM/PDF engine, and frontend studio are consolidated under `plugins/ems-plugin/src/Modules/RouteEngine/` and `plugins/ems-plugin/resources/js/`, and were audited in full there.  
**Methodology:** Three-phase review — (1) four parallel read-only attack-surface discovery audits (AuthZ/IDOR/PII, Injection/File-Parsing/XSS, OAuth/Secrets/Webhooks/Backups, Dependencies/Packaging), followed by (2) independent adversarial false-positive verification and severity calibration of every Critical/High/Medium candidate against live code paths and WordPress core middleware, and (3) structured reporting.

---

## 1. Executive Summary & Risk Posture

### Severity Summary (Post-Verification)

| Severity | Count | Notes |
|---|---:|---|
| **Critical** | **0** | Four initial Critical candidates were calibrated to **High** after verifying preconditions (business-state mutation vs. RCE/mass PII, log-read precondition, or `manage_options` precondition). |
| **High** | **10** | Directly exploitable IDOR/BOLA, fail-open privilege escalation to `ems_leader`, horizontal youth PII exposure, live OAuth Bearer token & PII logging in production, local file read/stream wrapper in GPX parsing, Dompdf HTML injection + SSRF, and unsafe backup restore primitives. |
| **Medium** | **12** | OAuth token DB persistence, unauthenticated AES-256-CBC, unauthenticated volunteer record/shift overwrite, overprivileged `ems_leader` (`edit_posts`) + public CPTs, plaintext OS Maps API secret, backup secret leakage/audit log erasure, email template preview XSS, Fluent Forms spoofing & OTP abuse, GPX/PDF DoS, and production packaging leaks (`tools/osm-tester.php`, `fluent/`). |
| **Low** | **10** | Defense-in-depth sanitization, admin-only ZIP/DEM bounds, lockfile/audit hygiene, minor information disclosures, OAuth `state` reuse, and build/CI hardening. |
| **Informational / Verified Controls** | **—** | Documented below under *Verified Well-Defended Areas*. |

### Overall Risk Posture: **HIGH (Action Required Before Live Expedition Season)**

While the core administrative REST surface (`manage_options` gating), public Place Offer signed token flow (`OfferActionTokenService`), and database query parameterization (`$wpdb->prepare`) are generally well-engineered, **four systemic risk themes** currently expose youth safeguarding data (PII), expedition operations, and OSM OAuth credentials:

1. **Object-Level & Persona Authorization Gaps (BOLA / IDOR):** Multiple non-admin surfaces check only authentication (`is_user_logged_in()`) or validate a caller-supplied `scout_id` instead of the authoritative database record (`POST /ems/v1/portal/offers/respond`, all `/ems-route/v1/*` Route Card endpoints, `GET /ems/v1/leader-dashboard/signups`, and `Fluent_Forms_Sync` child ownership validation).
2. **Fail-Open Identity & Secret Handling:** `EMS_DEBUG` is hardcoded `true` in `ems-plugin.php`, causing every live OSM API call in production to log plaintext OAuth2 Bearer tokens and raw youth PII responses to PHP error logs. Separately, `OIDC_Login_Handler` defaults `$access_type` to `'local'` and maps `'local'` to `ems_leader` with sticky role retention, failing open on any token-capture or OSM API hiccup.
3. **Route Engine File & Rendering Trust Boundaries:** `GPX_Enrichment_Service::enrichGpx()` treats raw request bodies under 4 KB as filesystem paths (`file_exists` / `file_get_contents`), and `Route_Card_PDF_Generator` interpolates unescaped `settingOutTime` into Dompdf while `isRemoteEnabled` is `true`.
4. **Backup Restore & Release Packaging Hygiene:** `Backup_Manager::import_backup()` invokes `maybe_unserialize()` on untrusted JSON and writes arbitrary WordPress options without an allowlist; `bin/package.sh` uses an incomplete denylist that ships `tools/osm-tester.php`, 2.2 MB of `fluent/` form exports, raw `resources/` source, and `.phpunit.result.cache` into production `.zip` archives.

### Areas Verified as Well-Defended

- **Admin REST Surface (`manage_options` + WP REST Cookie/Nonce Auth):** Verified across `Audit_Log_Controller`, `Sync_Preview_Controller`, `Backup_Manager`, `Expedition_Admin_Controller` (30+ routes), `TeamController` (21 routes including solver & preferences), `Unit_Leader_Controller`, `Broadcast_Controller`, `Email_Templates_Controller`, `DEM_Management_Controller`, `Settings_Controller`, `Signups/Admin_View_Controller`, `Signup_Chaser_Controller`, `Volunteer_Controller` (admin routes), and `Plugin.php` (`admin_post_ems_*` with `check_admin_referer()`).
- **Public Place Offer Token Flow (`Public_Offer_Token_Controller.php`, `OfferActionTokenService.php`):** Uses stateless HMAC-SHA256 (`wp_salt('auth')`) with constant-time `hash_equals()`, read-only `GET` preview (redacting teammates, medical/ASN, and emails), `offer_epoch` supersession checks, deadline enforcement, and `notification_status = 'notified'` scoping on `UPDATE`.
- **Explorer Portal Detail Ownership (`Portal_Controller::get_explorer_detail`):** Strictly enforces `scout_id` ownership for parents (`ems_scout_ids`) and explorers/networkers, restricts `preview_access_type` to `manage_options`, and redacts teammate names to first name + last initial.
- **SQL Parameterization (Core Repositories):** `Signup_Repository`, `OSM_Explorer_Repository`, `Team_Member_Repository`, `Volunteer_Repository`, `CohortRepository`, `Route_Card_Repository`, `Audit_Log_Controller`, and `Broadcast_Controller` consistently use `$wpdb->prepare()` and `$wpdb->esc_like()`.
- **Access Control & Redirect Safety:** `Access_Control_Guard.php` uses `wp_safe_redirect()`, sends `nocache_headers()`, and enforces HTTP 403 on role mismatch; `Shortcode_Boundary.php` safely catches throwables without leaking stack traces.
- **Admin Settings Secret Masking & Diagnostics:** `Settings_Page.php:379-389` never outputs `ems_osm_client_secret` into HTML inputs; `Diagnostic_Panel.php` and `OSM_Sync_Logger.php` never log or render secrets or tokens.
- **PHP Production Dependencies (`composer audit`):** `0` known advisories and `0` abandoned packages across `dompdf/dompdf` `v3.1.6` and its 4 transitive dependencies. No hardcoded production API keys, permissive CORS headers, or insecure `setcookie()` calls were found in the repository.

---

## 2. Findings Summary Matrix

| ID | Title | Severity | OWASP Category | Affected Component & `file:line` | Attacker Persona / Vector | Status |
|---|---|---|---|---|---|---|
| **EMS-SEC-001** | IDOR in `POST /ems/v1/portal/offers/respond` | **High** | A01:2021 / API1:2023 | `src/Modules/Portal/Portal_Controller.php:787-935` | Authenticated Parent / Networker mutating another youth's Place Offer | Fixed (`82dff5e`) |
| **EMS-SEC-002** | Missing Object-Level AuthZ Across `/ems-route/v1/*` & Private Phone Leak | **High** | A01:2021 / API1:2023 | `src/Modules/RouteEngine/Core/REST/Route_Card_Controller.php:38-121, 134-288, 344-449`; `src/Integrations/RouteEngine/EmsRouteBridgeAdapter.php:63-180` | Any authenticated user reading/overwriting any team's Route Cards, PDFs, GPX & supervisor phone | Fixed (`80ed60a`) |
| **EMS-SEC-003** | Fail-Open OIDC Role Assignment Permanently Escalates to `ems_leader` | **High** | A01:2021 / A07:2021 | `src/Integrations/OIDC_Login_Handler.php:21-22, 72-156` | Explorer/Parent authenticating during OSM token-capture or API failure | Fixed (`12f14f6`) |
| **EMS-SEC-004** | Unit Leader Endpoint Lacks Server-Side Unit Scoping & Shortcode Leaks Leader Emails | **High** | A01:2021 / API3:2023 | `src/Modules/Portal/Portal_Controller.php:161-214`; `src/Plugin.php:707-753`; `src/Data/Unit_Repository.php:139-148` | `ems_leader` reading all units' youth PII; unauthenticated visitor harvesting leader emails | Fixed (`6300d8a`) |
| **EMS-SEC-005** | Broken Child-Ownership Validation & `signup_scoutid` IDOR in Fluent Forms Sync | **High** | A01:2021 / A04:2021 | `src/Integrations/Fluent_Forms_Sync.php:28, 181-233, 306-331, 606-631` | Unauthenticated or authenticated submitter forging signups for any `scout_id` | Fixed (`55d93c6`) |
| **EMS-SEC-006** | Unconditional Production Logging of OAuth2 Bearer Tokens & Youth PII (`EMS_DEBUG = true`) | **High** | A09:2021 / A02:2021 | `ems-plugin.php:20`; `src/Integrations/Drivers/Live_Driver.php:18-32, 52-54`; `src/Integrations/OSM_API_Client.php:106` | Any actor with read access to PHP/WordPress error logs | Fixed (`bc054bd`) |
| **EMS-SEC-007** | Local File Probing / Read & Stream-Wrapper Trigger in GPX Enrichment | **High** | A01:2021 / A03:2021 | `src/Modules/RouteEngine/Core/GPX/GPX_Enrichment_Service.php:56-60`; `Route_Card_Controller.php:134-154` | Any authenticated user sending a filesystem path or PHP stream wrapper in GPX body | Fixed (`80ed60a`) |
| **EMS-SEC-008** | Unescaped `settingOutTime` in Dompdf Combined with `isRemoteEnabled = true` (SSRF) | **High** | A10:2021 / A03:2021 | `src/Modules/RouteEngine/Core/PDF/Route_Card_PDF_Generator.php:227-230, 244, 298, 372, 406-407, 436-439`; `Route_Card_Controller.php:322-338` | Any authenticated user injecting HTML into `preview-pdf` to trigger outbound SSRF | Fixed (`80ed60a`) |
| **EMS-SEC-009** | Unsafe PHP Deserialization (`maybe_unserialize`) on Untrusted Backup JSON | **High** | A08:2021 (CWE-502) | `src/Core/Backup_Manager.php:262, 360-368, 386-388` | Admin importing a tampered backup JSON / compromised `manage_options` session | Fixed (`6f26e3e`) |
| **EMS-SEC-010** | Arbitrary WordPress Option Overwrite & Deletion in Backup Restore | **High** | A01:2021 / A08:2021 | `src/Core/Backup_Manager.php:210-219, 360-368, 386-388` | Admin importing a tampered backup JSON / compromised `manage_options` session | Fixed (`6f26e3e`) |
| **EMS-SEC-011** | OAuth2 Access Tokens Persisted to `wp_options` (Plaintext Transient) & `wp_usermeta` | **Medium** | A02:2021 / A07:2021 | `src/Plugin.php:258-268, 372-382`; `src/Admin/OSM_Sync_Auth_Handler.php:127, 170-207` | Attacker with DB read access / DB backup dump during sync window | Open (Wave 2) |
| **EMS-SEC-012** | Unauthenticated Encryption at Rest (AES-256-CBC Without MAC/AEAD) | **Medium** | A02:2021 (CWE-327) | `src/Core/Encryption.php:17-60` | Attacker with DB write / ciphertext tampering capability | Open (Wave 2) |
| **EMS-SEC-013** | Unauthenticated Overwrite of Volunteer Records & Deletion of Confirmed Shifts | **Medium** | A01:2021 / A04:2021 | `src/Modules/Volunteers/Volunteer_Controller.php:23-31, 100-131`; `src/Data/Volunteer_Repository.php:22-114` | Unauthenticated user submitting an existing volunteer's email | Open (Wave 2) |
| **EMS-SEC-014** | Overprivileged `ems_leader` (`edit_posts`) + Public REST-Exposed `expedition`/`team` CPTs | **Medium** | A01:2021 | `src/Core/CPT_Registry.php:6-36`; `src/Core/Role_Manager.php:32-39`; `src/Data/Unit_Repository.php:536-542` | Unauthenticated CPT enumeration; `ems_leader` creating/editing posts via `/wp/v2` | Open (Wave 2) |
| **EMS-SEC-015** | Plaintext Storage & REST API Exposure of `os_maps_api_secret` | **Medium** | A02:2021 / A01:2021 | `src/Modules/RouteEngine/Core/REST/Settings_Controller.php:48-98` | Compromised admin session, admin XSS, or DB backup reader | Open (Wave 2) |
| **EMS-SEC-016** | Backup Export Leaks Secrets & Restore Allows Audit Log Erasure | **Medium** | A02:2021 / A09:2021 | `src/Core/Backup_Manager.php:20, 122-145, 230`; `src/Core/Portability_Engine.php:51, 123` | Compromised admin or backup file shared with lower environments | Open (Wave 2) |
| **EMS-SEC-017** | Unescaped `{{token}}` Substitution in HTML Emails Flowing into Admin `dangerouslySetInnerHTML` | **Medium** | A03:2021 (CWE-79) | `src/Modules/Notifications/Email_Template_Service.php:17-22, 112-152, 223-233`; `Broadcast_Controller.php:407-425`; `BroadcastComposer.tsx:727`; `TeamEmailDispatchModal.tsx:797` | Crafted OSM/DB string rendered unescaped in HTML email & admin preview | Open (Wave 2) |
| **EMS-SEC-018** | Fluent Forms `leader_email` Spoofing & Logged-In Parent OTP Bypass | **Medium** | A04:2021 / A01:2021 | `src/Integrations/Fluent_Forms_Sync.php:398-399, 543-544, 1174-1188, 1353-1365` | Form submitter tampering with hidden/readonly email fields | Fixed (`55d93c6`) |
| **EMS-SEC-019** | Unauthenticated OTP Email Bombing & Brute-Force Lockout Bypass | **Medium** | A04:2021 / A07:2021 | `src/Integrations/Fluent_Forms_Sync.php:1057-1076, 1225-1235` | Unauthenticated user varying `field_name` or brute-forcing OTP via form submit | Fixed (`55d93c6`) |
| **EMS-SEC-020** | Unbounded GPX Densification & PDF Preview Payloads (Authenticated DoS) | **Medium** | A04:2021 (CWE-400) | `GPX_Enrichment_Service.php:67-73, 90, 223-258`; `Route_Card_Controller.php:134-153, 322-338` | Any authenticated user submitting oversized GPX / antipodal points / large PDF arrays | Open (Wave 2) |
| **EMS-SEC-021** | Developer OAuth Tester (`tools/osm-tester.php`) Shipped in Production `.zip` | **Medium** | A05:2021 / A02:2021 | `tools/osm-tester.php:1-30, 46-65, 100, 566, 697`; `bin/package.sh:133-146`; `bin/deploy.sh:120-128` | Unauthenticated visitor triggering path disclosure; dev/staging MITM/token leak | Fixed (`6f26e3e`) |
| **EMS-SEC-022** | Incomplete Packaging Denylist Leaking `fluent/` (2.2 MB), `resources/`, Cache & Missing `.env*`/`*.map` Guards | **Medium** | A05:2021 | `bin/package.sh:133-152`; `plugins/ems-plugin/vite.config.ts:21-25` | Unauthenticated HTTP access to shipped non-runtime artifacts | Fixed (`6f26e3e`) |
| **EMS-SEC-023** | Unsanitized `ems_route_info` HTML & Unvalidated WhatsApp URL Schemes | **Low** | A03:2021 (CWE-79) | `src/Data/Expedition_Repository.php:122, 128-129, 144-152`; `EventDetailPage.tsx:718, 1109, 1116`; `portal/index.tsx:1128, 1139, 1313` | Compromised admin / multisite editor saving unsafe HTML or URI scheme | Open (Wave 2) |
| **EMS-SEC-024** | Unbounded ZIP Extraction & Missing Service-Layer Square Validation in DEM Handling | **Low** | A04:2021 / A01:2021 | `src/Modules/RouteEngine/Core/DEM/DEM_Storage_Manager.php:245-280, 333-342`; `OS_Terrain_Binary_Reader.php:122-174` | Admin uploading oversized ZIP; internal callers passing unvalidated square codes | Open (Wave 2) |
| **EMS-SEC-025** | Corrupted Root `package-lock.json`, Split Lockfiles & Misclassified React Deps | **Low** | A06:2021 / A08:2021 | `package-lock.json:1-112`; `plugins/ems-plugin/package.json:17-18, 26-27`; `plugins/ems-plugin/package-lock.json` | Supply-chain / CI blind spot (`npm audit` skips `react`, `leaflet`, `proj4`) | Open (Wave 2) |
| **EMS-SEC-026** | Persona Boundary Leakage of Both Explorer & Parent WhatsApp Links | **Low** | A01:2021 | `src/Modules/Portal/Portal_Controller.php:633-654` | Explorer obtaining Parent WhatsApp link (and vice versa) via JSON inspection | Open (Wave 2) |
| **EMS-SEC-027** | Unauthenticated Disclosure of All Unit Leader Emails in Fluent Forms HTML | **Low** | A01:2021 | `src/Integrations/Fluent_Forms_Sync.php:940-960, 1027` | Automated scraper harvesting `window.emsUnitMappings` on public signup page | Fixed (`6300d8a`) |
| **EMS-SEC-028** | OAuth `state` Nonce Does Not Bind Flow `mode` & Is Reusable | **Low** | A01:2021 / A07:2021 | `src/Admin/OSM_Sync_Auth_Handler.php:53, 74-102` | Replay or `mode` tampering within WordPress nonce window | Open (Wave 2) |
| **EMS-SEC-029** | Unvalidated Column Names in Backup `$wpdb->insert()` & Raw `intval` `IN (...)` | **Low** | A03:2021 (CWE-89) | `Backup_Manager.php:235`; `Portability_Engine.php:130, 244`; `Unit_Repository.php:211-212`; `Pushback_Sync_Manager.php:53-75` | Crafted column keys in admin-imported backup JSON; defense-in-depth SQL hygiene | Open (Wave 2) |
| **EMS-SEC-030** | Loose Host Suffix Check in OIDC Token Capture & Missing `https://` on Saved OAuth URLs | **Low** | A07:2021 / A05:2021 | `src/Integrations/OIDC_Login_Handler.php:40`; `src/Admin/Settings_Page.php:93-98` | Domain suffix confusion (`*onlinescoutmanager.co.uk`) / plaintext OAuth redirect | Open (Wave 2) |
| **EMS-SEC-031** | Predictable Staging Path in `/tmp` Without `mktemp -d` or Exit Trap | **Low** | A08:2021 (CWE-377) | `bin/package.sh:11, 90, 130-131, 157-159` | Local user on shared build host / CI runner racing `/tmp/ems-pkg-stage` | Open (Wave 2) |
| **EMS-SEC-032** | Disabled/Stale CI Workflow & Dev Artifacts Synced by `bin/deploy.sh` | **Low** | A08:2021 / A05:2021 | `.github/workflows/ci.yml.disabled:1-48`; `bin/deploy.sh:25-26, 113, 120-128` | Unchecked dependency/build regressions; dev toolchain pushed if `WP_PLUGINS_DIR` targets staging | Open (Wave 2) |

---

## 3. Detailed Vulnerability Findings

### High Severity Findings

---

#### EMS-SEC-001: Broken Object Level Authorization (IDOR) in `POST /ems/v1/portal/offers/respond`
- **Severity & OWASP Tag:** **High** — OWASP A01:2021 Broken Access Control (API1:2023 Broken Object Level Authorization)
- **Location:** `plugins/ems-plugin/src/Modules/Portal/Portal_Controller.php:787-935`
- **Technical Root Cause:**
  `respond_to_offer()` accepts both a client-supplied `scout_id` (line 789) and `expedition_signup_id` (line 791). When loading the authoritative signup record from `wp_ems_expedition_signups` (lines 846–858), it only populates `$scout_id` from the database if the client omitted `scout_id` (`$scout_id <= 0`):
  ```php
  if ( $signup_row ) {
      $signup_parent = (int) ( $signup_row['parent_user_id'] ?? 0 );
      if ( $scout_id <= 0 ) {
          $scout_id = (int) ( $signup_row['scout_id'] ?? 0 );
      }
  }
  ```
  The authorization check at lines 876–882 then verifies whether the caller-supplied `$scout_id` is in `$allowed_sids`. Once that passes, lines 919–934 execute `UPDATE wp_ems_team_members SET offer_status = %s, ... WHERE expedition_signup_id = %d` using the target `$expedition_signup_id`, without verifying that `$expedition_signup_id` belongs to `$scout_id` and without restricting the update to `notification_status = 'notified'`.
- **Exploit Scenario:**
  An authenticated Parent (`ems_parent`, linked to their own child `scout_id = 111`) or adult Networker (`ems_network_member`) sends a `POST /wp-json/ems/v1/portal/offers/respond` request supplying their own `scout_id` (`111`) alongside another explorer's sequential `expedition_signup_id` (`999`) and `action: "decline"` (or `"accept"`). Because `$scout_id` is positive, `$signup_row['scout_id']` is ignored; ownership passes on `111`, and the `UPDATE` mutates signup `999`'s team offer status.
- **Impact on Youth PII / Operations:**
  Any logged-in parent or adult networker can unilaterally decline or accept another youth explorer's expedition place offer (including unnotified draft allocations), corrupting team allocations and forging parental consent records.
- **Recommended Fix:**
  Always derive `$scout_id` authoritatively from `$signup_row` when `expedition_signup_id` is provided, return `404` if missing, and scope the `UPDATE` to `notification_status = 'notified'`:
  ```php
  if ( $has_signup_key ) {
      if ( ! $signup_row ) {
          return new \WP_Error( 'ems_offer_not_found', 'Offer signup not found.', array( 'status' => 404 ) );
      }
      $signup_parent = (int) ( $signup_row['parent_user_id'] ?? 0 );
      $scout_id      = (int) ( $signup_row['scout_id'] ?? 0 );
  }
  ```
  And update the `WHERE` clause at lines 922–933 to include `AND notification_status = 'notified' AND scout_id = %d`.

---

#### EMS-SEC-002: Missing Object-Level Authorization Across Route Card REST Endpoints (`/ems-route/v1/*`) & Private Supervisor Phone Exposure
- **Severity & OWASP Tag:** **High** — OWASP A01:2021 Broken Access Control (API1:2023 Broken Object Level Authorization)
- **Location:**
  - `plugins/ems-plugin/src/Modules/RouteEngine/Core/REST/Route_Card_Controller.php:38-121, 134-288, 344-449`
  - `plugins/ems-plugin/src/Integrations/RouteEngine/EmsRouteBridgeAdapter.php:63-180`
- **Technical Root Cause:**
  All eight non-review endpoints in `Route_Card_Controller` use `check_authenticated_permission()` (line 120: `is_user_logged_in() || current_user_can( 'edit_posts' )`). None verify that the authenticated user is a member of `$teamId` (or a parent of a member, or an authorized reviewer/admin):
  - `GET /ems-route/v1/card/{expedition_id}/{team_id}/{day}` (`get_card`)
  - `POST /ems-route/v1/card/{id}/save` (`save_card` — also hardcodes `'status' => STATUS_DRAFT` at line 238, reverting approved cards)
  - `POST /ems-route/v1/card/{id}/submit` (`submit_card`)
  - `POST /ems-route/v1/upload-gpx` (`upload_gpx` — overwrites archived GPX files under `uploads/ems-routes/{expId}/{teamId}/`)
  - `GET /ems-route/v1/card/{id}/pdf`, `/card/{expedition_id}/{team_id}/{day}/pdf`, `/card/{expedition_id}/{team_id}/pdf`
  Furthermore, `EmsRouteBridgeAdapter::provideContext()` (lines 63–180) ignores `$userId` and returns full youth team rosters (`first_name` + `last_name`), `ems_lic_name`, `ems_lic_phone`, and **`ems_lic_private_phone`** (`emergency_contact`, line 88).
- **Exploit Scenario:**
  Any logged-in Explorer, Parent, Networker, or low-privileged WordPress user enumerates sequential integer `expedition_id` / `team_id` / `card_id` values (which are also publicly listable via `EMS-SEC-014`) against `GET /wp-json/ems-route/v1/card/...` and `/pdf` to download other teams' route cards, youth member names, exact expedition locations/timings, and private supervisor phone numbers, or calls `POST /card/{id}/save` to overwrite or revert another team's approved DofE route card.
- **Impact on Youth PII / Operations:**
  Significant youth safeguarding exposure (exact whereabouts, dates, full youth names, and private adult supervisor phone numbers) plus integrity sabotage of approved DofE expedition route cards.
- **Recommended Fix:**
  1. Add a team-membership authorization helper in `Route_Card_Controller` and enforce it on every route (resolving `team_id` from `$this->repository->get( $id )` for `{id}`-based routes):
     ```php
     private function user_can_access_team( int $user_id, int $team_id ): bool {
         if ( user_can( $user_id, 'manage_options' ) || apply_filters( 'ems_user_can_review_route_cards', false, $user_id ) ) {
             return true;
         }
         $scout_ids = array_unique( array_merge(
             ExplorerUserResolver::getScoutIdsForUser( $user_id ),
             ExplorerUserResolver::getManagedChildScoutIds( $user_id )
         ) );
         if ( empty( $scout_ids ) || $team_id <= 0 ) {
             return false;
         }
         return $this->team_member_repo->any_scout_in_team( $team_id, $scout_ids );
     }
     ```
  2. In `save_card()`, reject edits to cards with `status === STATUS_APPROVED` for non-admin users.
  3. In `EmsRouteBridgeAdapter.php:88`, remove `ems_lic_private_phone` from frontend explorer/route-card context (use only the designated expedition emergency phone).

---

#### EMS-SEC-003: Fail-Open OIDC Role Assignment Permanently Escalates Explorers/Parents to `ems_leader`
- **Severity & OWASP Tag:** **High** — OWASP A01:2021 Broken Access Control / A07:2021 Identification and Authentication Failures
- **Location:** `plugins/ems-plugin/src/Integrations/OIDC_Login_Handler.php:21-22, 72-156`
- **Technical Root Cause:**
  In `handle_osm_login()`, `$access_type` is initialized to `'local'` (line 72). If `$token` is empty (e.g., `capture_token_from_response()` misses the token exchange) OR `$this->api_client->get_data_payload()` returns an empty array (OSM outage, timeout, or rate limit), `$access_type` remains `'local'` and execution proceeds to `assign_user_role()` (line 123). Lines 141–146 then fail open:
  ```php
  } elseif ( $access_type === 'leader' || $access_type === 'local' || ! empty( $section_ids ) ) {
      $target_role = 'ems_leader';
  }
  $user->set_role( $target_role );
  ```
  Additionally, lines 132 & 149–151 (`if ( $had_leader_role && $target_role !== 'ems_leader' ) { $user->add_role( 'ems_leader' ); }`) permanently preserve `ems_leader` on all subsequent logins even after OSM later returns `member` or `parent`. (If a WordPress `administrator` ever logs in via OIDC, `$user->set_role()` at line 146 also strips their `administrator` role.)
- **Exploit Scenario:**
  An Explorer or Parent signs in via OSM OIDC while the OSM API is rate-limited, unreachable, or during a token-capture miss. Their account is assigned `ems_leader` (granting `access_ems_leader_portal` and `edit_posts`) and permanently retains it on all future logins.
- **Impact on Youth PII / Operations:**
  Permanent privilege escalation of youth/parent accounts to Unit Leader, unlocking access to the Leader Dashboard REST API (which currently returns all regional youth signups per `EMS-SEC-004`) and WordPress `edit_posts` capabilities (`EMS-SEC-014`).
- **Recommended Fix:**
  Fail closed when OIDC identity data cannot be verified, remove `'local'` from the `ems_leader` mapping, and protect `administrator` accounts:
  ```php
  if ( in_array( 'administrator', (array) $user->roles, true ) ) {
      return;
  }
  if ( empty( $token ) || empty( $payload ) ) {
      return; // Fail closed: do not escalate or overwrite role on OSM lookup failure
  }
  // In assign_user_role(): remove `$access_type === 'local'` from the ems_leader branch.
  ```

---

#### EMS-SEC-004: Horizontal Youth PII Exposure in Unit Leader Endpoint & Unauthenticated Leader Email Leakage
- **Severity & OWASP Tag:** **High** — OWASP A01:2021 Broken Access Control (API3:2023)
- **Location:**
  - `plugins/ems-plugin/src/Modules/Portal/Portal_Controller.php:161-214`
  - `plugins/ems-plugin/src/Plugin.php:707-753`
  - `plugins/ems-plugin/src/Data/Unit_Repository.php:139-148`
- **Technical Root Cause:**
  1. `GET /ems/v1/leader-dashboard/signups` (`Portal_Controller.php:165-214`) fetches `$repo->get_participant_signups( 'all' )` and `$repo->get_expedition_signups( 'all' )` and returns all active signups across **every unit and district**. While medical/ASN, DOB, phone numbers, and parent emails are properly stripped server-side, **out-of-unit explorers are not filtered server-side**.
  2. `Plugin::render_leader_dashboard_shortcode()` (`Plugin.php:732-749`) queries `Unit_Repository::list_active_units()` (`SELECT * FROM wp_ems_units`, including `leader_email`) and embeds the entire array into `window.emsLeaderDashboard.units` in HTML even when `$logged_in` or `$can_access` is `false`.
- **Exploit Scenario:**
  (a) A Unit Leader for Unit A queries `GET /wp-json/ems/v1/leader-dashboard/signups` directly and receives `scout_id`, full youth names, DofE levels, units, districts, and signup statuses for every explorer in the Region. (b) An unauthenticated visitor loading a page with `[ems-leader-dashboard]` reads `window.emsLeaderDashboard.units` from the HTML source to harvest every Unit Leader's email address (which can be chained with `EMS-SEC-013`).
- **Impact on Youth PII / Operations:**
  Violation of data minimization / need-to-know boundaries for youth PII across Scout Units, plus unauthenticated harvesting of adult volunteer email addresses.
- **Recommended Fix:**
  1. In `Portal_Controller::get_leader_dashboard_signups()`, when `! current_user_can( 'manage_options' )`, resolve the logged-in leader's authorized `unit_id`s from `wp_ems_units` (matching `LOWER(leader_email) = LOWER($user->user_email)` and/or verified `ems_section_ids` meta) and filter both `$participants` and `$expeditions` server-side to only those units.
  2. In `Plugin::render_leader_dashboard_shortcode()`, populate `units` only when `$can_access` is `true`, strip `leader_email` from the localized array, and restrict `units` to the leader's assigned unit(s).

---

#### EMS-SEC-005: Broken Child-Ownership Validation & `signup_scoutid` IDOR in Fluent Forms Sync
- **Severity & OWASP Tag:** **High** — OWASP A01:2021 Broken Access Control / A04:2021 Insecure Design
- **Location:** `plugins/ems-plugin/src/Integrations/Fluent_Forms_Sync.php:28, 181-233, 306-331, 606-631`
- **Technical Root Cause:**
  Three compounding bugs completely disable child-ownership enforcement during Fluent Forms signup submission:
  1. **Filter argument mismatch (line 28):** `add_filter( 'fluentform/validation_errors', array( $this, 'validate_submission' ), 10, 2 )` passes only 2 arguments, whereas Fluent Forms invokes `fluentform/validation_errors` with `($errors, $formData, $form, $fields)`. Consequently, `$form` receives `$formData` (an array without `->id`), `$form_id` evaluates to `0`, and `validate_submission()` returns early at line 205.
  2. **Unauthenticated & `$_POST` bypass (lines 211–226):** Even if reached, `validate_submission()` reads raw `$_POST[ $scout_field ]` (absent in Fluent Forms AJAX submissions which serialize fields under `$_POST['data']`), skips validation entirely when `$user_id === 0`, and never inspects `signup_scoutid`.
  3. **Hidden field override (lines 329–331):** `parse_name_and_scout_id()` unconditionally overwrites `$scout_id` from `$formData['signup_scoutid']`, and `backfill_companion_scout_id()` (lines 606–631) propagates that forged `scout_id` to companion signup rows.
- **Exploit Scenario:**
  Any unauthenticated visitor or logged-in parent/explorer submits the Participant or Expedition signup form with `signup_scoutid` set to another youth explorer's `scout_id`. Validation is bypassed and the forged signup (with arbitrary preferences, ASN notes, or emails) is linked to the victim's `scout_id`.
- **Impact on Youth PII / Operations:**
  Unauthorized corruption of another youth explorer's expedition sign-up records, team preferences, and companion signup links.
- **Recommended Fix:**
  1. Fix the hook signature to `add_filter( 'fluentform/validation_errors', array( $this, 'validate_submission' ), 10, 3 )` with `public function validate_submission( $errors, $formData, $form )` and read fields from `$formData` rather than `$_POST`.
  2. Remove the `signup_scoutid` override at lines 329–331.
  3. For unauthenticated submissions (`$user_id === 0`), force `$scout_id = 0` (never trust client-supplied `scout_id`).
  4. Re-verify child ownership server-side inside `save_participant_submission()` and `save_expedition_submission()` as defense-in-depth.

---

#### EMS-SEC-006: Unconditional Production Logging of OSM OAuth2 Bearer Tokens & Youth PII (`EMS_DEBUG = true`)
- **Severity & OWASP Tag:** **High** — OWASP A09:2021 Security Logging and Monitoring Failures / A02:2021 Cryptographic Failures
- **Location:**
  - `plugins/ems-plugin/ems-plugin.php:20`
  - `plugins/ems-plugin/src/Integrations/Drivers/Live_Driver.php:18-32, 52-54`
  - `plugins/ems-plugin/src/Integrations/OSM_API_Client.php:106`
- **Technical Root Cause:**
  1. `ems-plugin.php:20` hardcodes `define( 'EMS_DEBUG', true );` in every production build.
  2. `Live_Driver::request()` injects `'Authorization' => 'Bearer ' . $this->access_token` into `$args['headers']` (lines 18–25) and then logs `wp_json_encode( $args )` verbatim to `error_log()` whenever `EMS_DEBUG` or `WP_DEBUG` is true (lines 30–32). Lines 52–54 also log the entire raw HTTP response `$body` from OSM.
  3. `OSM_API_Client::get_contact_details()` (line 106) unconditionally executes `error_log( '[EMS Debug] Raw API response from driver in get_contact_details: ' . print_r( $data, true ) );` regardless of `EMS_DEBUG`.
- **Exploit Scenario:**
  Anyone with read access to PHP/WordPress error logs (e.g., hosting support, centralized log viewers, backup archives, or a misconfigured web-accessible `wp-content/debug.log`) obtains active OSM OAuth2 Bearer tokens (`section:member:read`, `section:event:write`) and full raw OSM API responses containing youth names, DOBs, emergency contacts, and medical data.
- **Impact on Youth PII / Operations:**
  Mass youth PII disclosure (UK GDPR / safeguarding breach) and compromise of live OSM OAuth2 sessions on every production sync.
- **Recommended Fix:**
  1. In `ems-plugin.php:20`:
     ```php
     if ( ! defined( 'EMS_DEBUG' ) ) {
         define( 'EMS_DEBUG', false );
     }
     ```
  2. In `Live_Driver.php:30-32, 52-54`, redact `Authorization` headers and log only HTTP status code and byte length (never `$body`):
     ```php
     if ( defined( 'EMS_DEBUG' ) && EMS_DEBUG ) {
         $safe_args = $args;
         if ( isset( $safe_args['headers']['Authorization'] ) ) {
             $safe_args['headers']['Authorization'] = 'Bearer [REDACTED]';
         }
         error_log( sprintf( '[EMS Debug] OSM Request: %s %s - Args: %s', $method, $url, wp_json_encode( $safe_args ) ) );
     }
     ```
  3. Delete `OSM_API_Client.php:106`.

---

#### EMS-SEC-007: Arbitrary Local File Probing / Read & Stream-Wrapper Trigger in GPX Enrichment
- **Severity & OWASP Tag:** **High** — OWASP A01:2021 Broken Access Control / A03:2021 Injection (CWE-22, CWE-73)
- **Location:**
  - `plugins/ems-plugin/src/Modules/RouteEngine/Core/GPX/GPX_Enrichment_Service.php:56-60`
  - `plugins/ems-plugin/src/Modules/RouteEngine/Core/REST/Route_Card_Controller.php:134-154`
- **Technical Root Cause:**
  `Route_Card_Controller::upload_gpx()` (accessible to any authenticated user) passes the raw HTTP request body (`$request->get_body()`) directly to `GPX_Enrichment_Service::enrichGpx( $gpxContent )`, which executes:
  ```php
  if ( strlen( $gpxContent ) < 4096 && file_exists( $gpxContent ) ) {
      $gpxContent = file_get_contents( $gpxContent ) ?: '';
  }
  ```
  Untrusted request bodies shorter than 4,096 bytes are interpreted as local filesystem paths or PHP stream wrapper URIs.
- **Exploit Scenario:**
  An authenticated user sends a `POST /wp-json/ems-route/v1/upload-gpx` request whose body is a local file path (e.g., another team's archived GPX under `wp-content/uploads/ems-routes/...` or any readable XML file) or a PHP stream wrapper URI (`file://`, `phar://`). The server probes/reads the file and returns parsed track/waypoint coordinates (or invokes `phar://` metadata deserialization if a craftable archive exists on disk).
- **Impact on Youth PII / Operations:**
  Unauthorized reading of other teams' archived GPX routes, local file existence oracle, and potential `phar://` deserialization escalation.
- **Recommended Fix:**
  Split XML string parsing from file loading: remove the `file_exists()` / `file_get_contents()` branch from `enrichGpx( string $xmlContent )` completely, and provide a separate internal `enrichGpxFile( string $path )` method only if needed by CLI/tests.

---

#### EMS-SEC-008: Unescaped `settingOutTime` HTML Injection in Dompdf Combined with `isRemoteEnabled = true` (SSRF)
- **Severity & OWASP Tag:** **High** — OWASP A10:2021 Server-Side Request Forgery (SSRF) / A03:2021 Injection (CWE-918)
- **Location:**
  - `plugins/ems-plugin/src/Modules/RouteEngine/Core/PDF/Route_Card_PDF_Generator.php:227-230, 244, 298, 372, 406-407, 436-439`
  - `plugins/ems-plugin/src/Modules/RouteEngine/Core/REST/Route_Card_Controller.php:322-338`
- **Technical Root Cause:**
  1. `Route_Card_PDF_Generator::generate_day_html()` reads `$settingOut = (string) ( $header['settingOutTime'] ?? '09:00' );` without format validation or `esc_html()`, then interpolates `$settingOut` (and `$currentDepart` on leg 1) raw into the HTML template at lines 298, 372, 406, and 407.
  2. `generate_pdf()` enables `$options->set( 'isRemoteEnabled', true );` (line 437) despite the PDF template using strictly inline CSS with no external assets.
  3. `POST /ems-route/v1/card/preview-pdf` accepts arbitrary JSON card payloads from any authenticated user and renders them immediately via Dompdf.
- **Exploit Scenario:**
  Any authenticated user submits a `preview-pdf` request containing HTML markup inside `header_data.settingOutTime` referencing an internal HTTP endpoint or cloud metadata service. Dompdf parses the injected markup and performs server-side outbound HTTP requests because `isRemoteEnabled` is `true`.
- **Impact on Youth PII / Operations:**
  Server-Side Request Forgery (SSRF) against internal hosting/VPC services and injection of arbitrary remote content into generated official DofE route card PDFs.
- **Recommended Fix:**
  1. Disable remote resource fetching in `Route_Card_PDF_Generator.php:437`:
     ```php
     $options->set( 'isRemoteEnabled', false );
     ```
  2. Strictly validate `$settingOut` against `/^(?:[01]\d|2[0-3]):[0-5]\d$/` (falling back to `'09:00'`) and wrap `$settingOut` and `$currentDepart` in `esc_html()` at every HTML interpolation site.

---

#### EMS-SEC-009: Unsafe PHP Deserialization (`maybe_unserialize`) on Untrusted Backup JSON
- **Severity & OWASP Tag:** **High** — OWASP A08:2021 Software and Data Integrity Failures (CWE-502)
- **Location:** `plugins/ems-plugin/src/Core/Backup_Manager.php:262, 360-368, 386-388`
- **Technical Root Cause:**
  During `Backup_Manager::import_backup()` (reachable via `POST /wp-json/ems/v1/backups/import` for `manage_options` or WP-CLI), CPT post meta values from the uploaded JSON are passed directly to WordPress's `maybe_unserialize( $val )` (line 262), which invokes PHP `unserialize()` **without** `['allowed_classes' => false]`.
- **Exploit Scenario:**
  A compromised administrator, a multisite site-admin (without `unfiltered_html`/file-edit privileges), or an external attacker who supplies a crafted `.json` backup file to an admin includes a serialized PHP object string in `cpts.<cpt>[].meta.<key>[]` targeting a POP gadget chain in installed plugins (e.g., Fluent Forms, TutorLMS, Dompdf).
- **Impact on Youth PII / Operations:**
  PHP Object Injection leading to arbitrary code execution (RCE), file deletion, or full server compromise during backup restore.
- **Recommended Fix:**
  Never instantiate PHP objects from backup JSON. Deserialize strictly with `allowed_classes => false` (and reject `__PHP_Incomplete_Class`):
  ```php
  $decoded_val = ( is_string( $val ) && is_serialized( $val ) )
      ? unserialize( $val, array( 'allowed_classes' => false ) )
      : $val;
  if ( $decoded_val instanceof \__PHP_Incomplete_Class ) {
      continue;
  }
  add_post_meta( (int) $new_id, sanitize_key( (string) $meta_key ), $decoded_val );
  ```

---

#### EMS-SEC-010: Arbitrary WordPress Option Overwrite & Deletion in Backup Restore
- **Severity & OWASP Tag:** **High** — OWASP A01:2021 Broken Access Control / A08:2021 Software and Data Integrity Failures
- **Location:** `plugins/ems-plugin/src/Core/Backup_Manager.php:210-219, 360-368, 386-388`
- **Technical Root Cause:**
  Unlike `Portability_Engine::import_data()` (which validates keys against `self::OPTIONS_TO_EXPORT`), `Backup_Manager::import_backup()` loops over `$data['options']` and calls `update_option( $opt_name, $value )` or `delete_option( $opt_name )` with **zero allowlist or prefix check**.
- **Exploit Scenario:**
  A tampered backup JSON imported by an administrator (or submitted via a compromised admin session) includes core WordPress options such as `users_can_register`, `default_role`, `active_plugins`, or `siteurl`.
- **Impact on Youth PII / Operations:**
  Full WordPress site takeover (enabling unauthenticated admin registration, disabling security plugins, or hijacking site routing).
- **Recommended Fix:**
  Enforce a strict option allowlist in `Backup_Manager::import_backup()` matching `Portability_Engine::OPTIONS_TO_EXPORT` plus contributor-registered `ems_*` options (excluding secret keys):
  ```php
  $allowed_options = $this->get_allowed_restore_options();
  foreach ( $data['options'] as $name => $value ) {
      $opt_name = (string) $name;
      if ( ! in_array( $opt_name, $allowed_options, true ) ) {
          continue;
      }
      ...
  }
  ```

---

### Medium Severity Findings

---

#### EMS-SEC-011: OAuth2 Access Tokens Persisted to `wp_options` (Plaintext Transient) & `wp_usermeta`
- **Severity & OWASP Tag:** **Medium** — OWASP A02:2021 Cryptographic Failures / A07:2021 Identification and Authentication Failures
- **Location:**
  - `plugins/ems-plugin/src/Plugin.php:258-268, 372-382`
  - `plugins/ems-plugin/src/Admin/OSM_Sync_Auth_Handler.php:127, 170-207`
- **Technical Root Cause:**
  Both `admin_post_ems_sync_osm` and `admin_post_ems_osm_callback` write the raw OSM OAuth2 `access_token` in plaintext into transient `ems_pending_sync_job` (`wp_options` row `_transient_ems_pending_sync_job`) for up to 5 minutes for WP-Cron pickup. Separately, `OSM_Sync_Auth_Handler::cache_token()` persists the encrypted token into `wp_usermeta` (`_ems_osm_token`) for up to 1 hour. This violates the architecture rule that OSM OAuth2 tokens remain strictly in memory.
- **Exploit Scenario:**
  An attacker with database read access or a database backup captured during a sync window extracts the plaintext OAuth2 Bearer token from `wp_options` (or the usermeta ciphertext) and queries OSM directly with the admin's scopes.
- **Impact on Youth PII / Operations:**
  Unauthorized access to Online Scout Manager member and event data outside WordPress.
- **Recommended Fix:**
  Remove `cache_token()`/`get_cached_token()` usermeta persistence and run the OSM sync synchronously within the OAuth callback request (or stream chunked progress without persisting the token to `wp_options`). If async handoff is unavoidable, encrypt the transient payload with AEAD (`EMS-SEC-012`), delete it immediately upon pickup, and cap TTL to 60 seconds.

---

#### EMS-SEC-012: Unauthenticated Encryption at Rest (AES-256-CBC Without MAC/AEAD)
- **Severity & OWASP Tag:** **Medium** — OWASP A02:2021 Cryptographic Failures (CWE-327, CWE-347)
- **Location:** `plugins/ems-plugin/src/Core/Encryption.php:17-60`
- **Technical Root Cause:**
  `Encryption::encrypt()` uses unauthenticated `aes-256-cbc` without HMAC/AEAD, suppresses OpenSSL errors with `@openssl_decrypt`, uses `openssl_random_pseudo_bytes()` instead of `random_bytes()`, and does not reject empty/default WordPress `AUTH_KEY`/`SECURE_AUTH_KEY` placeholders.
- **Exploit Scenario:**
  An attacker able to alter stored ciphertext in `wp_options` or `wp_usermeta` can flip bits in decrypted values without integrity detection.
- **Impact on Youth PII / Operations:**
  Silent corruption or tampering of encrypted secrets (`ems_osm_client_secret`) and session payloads.
- **Recommended Fix:**
  Migrate to `aes-256-gcm` (12-byte `random_bytes(12)` nonce + 16-byte authentication tag) with a `v2:` prefix for backward-compatible decryption of existing values:
  ```php
  $nonce = random_bytes( 12 );
  $tag   = '';
  $ct    = openssl_encrypt( $data, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag, '', 16 );
  return 'v2:' . base64_encode( $nonce . $tag . $ct );
  ```

---

#### EMS-SEC-013: Unauthenticated Overwrite of Volunteer Records & Deletion of Confirmed Shifts
- **Severity & OWASP Tag:** **Medium** — OWASP A01:2021 Broken Access Control / A04:2021 Insecure Design
- **Location:**
  - `plugins/ems-plugin/src/Modules/Volunteers/Volunteer_Controller.php:23-31, 100-131`
  - `plugins/ems-plugin/src/Data/Volunteer_Repository.php:22-114`
- **Technical Root Cause:**
  `POST /ems/v1/volunteers/signup` is public (`__return_true`). `Volunteer_Repository::save_volunteer()` matches existing records solely by `email` (lines 29–31) and overwrites `first_name`, `last_name`, `phone`, `dbs_number` (when non-empty), `qualifications`, `preferred_roles`, and `constraints`. When `expedition_post_id` and `shifts` are provided, `save_availability()` runs `DELETE FROM wp_ems_volunteer_availability WHERE volunteer_id = %d AND expedition_post_id = %d`, deleting admin-confirmed (`confirmed = 1`) shifts.
- **Exploit Scenario:**
  An unauthenticated attacker who knows an adult volunteer's or leader's email (e.g., from `EMS-SEC-004` or `EMS-SEC-027`) posts to `/wp-json/ems/v1/volunteers/signup` with that email, bogus DBS/contact details, and an `expedition_post_id` from the public `/volunteers/events` endpoint, wiping out their confirmed staffing shifts.
- **Impact on Youth PII / Operations:**
  Corrupts adult safeguarding/DBS metadata and disrupts confirmed adult supervision rosters for youth expeditions.
- **Recommended Fix:**
  For unauthenticated submissions matching an existing volunteer email, do not overwrite `dbs_number` or delete `confirmed = 1` availability rows (add `AND confirmed = 0` to the `DELETE`), and require either authentication or email OTP verification before mutating existing volunteer profiles.

---

#### EMS-SEC-014: Overprivileged `ems_leader` Role (`edit_posts`) + Public REST-Exposed `expedition` & `team` CPTs
- **Severity & OWASP Tag:** **Medium** — OWASP A01:2021 Broken Access Control
- **Location:**
  - `plugins/ems-plugin/src/Core/CPT_Registry.php:6-36`
  - `plugins/ems-plugin/src/Core/Role_Manager.php:32-39`
  - `plugins/ems-plugin/src/Data/Unit_Repository.php:536-542`
- **Technical Root Cause:**
  `expedition` and `team` CPTs are registered with `'public' => true`, `'show_in_rest' => true`, and default `'capability_type' => 'post'`. `Role_Manager` grants `ems_leader` `'edit_posts' => true`, and `maybe_redirect_leader_from_admin()` exempts `REST_REQUEST` (lines 540–542).
- **Exploit Scenario:**
  Unauthenticated users query `/wp-json/wp/v2/expedition` and `/wp-json/wp/v2/team` to enumerate all expedition/team IDs and titles (aiding `EMS-SEC-002`). Any `ems_leader` can create or edit draft `expedition`, `team`, or blog `post` entries via `/wp-json/wp/v2/`.
- **Impact on Youth PII / Operations:**
  Unintended reconnaissance of expedition/team structures and unauthorized content creation by read-only Unit Leader accounts.
- **Recommended Fix:**
  Set `'public' => false` and `'show_in_rest' => false` on both `expedition` and `team` CPTs in `CPT_Registry.php`. Remove `'edit_posts' => true` from `ems_leader` in `Role_Manager.php` and explicitly call `$role->remove_cap( 'edit_posts' )` on plugin upgrade.

---

#### EMS-SEC-015: Plaintext Storage & REST API Exposure of `os_maps_api_secret`
- **Severity & OWASP Tag:** **Medium** — OWASP A02:2021 Cryptographic Failures / A01:2021 Broken Access Control
- **Location:** `plugins/ems-plugin/src/Modules/RouteEngine/Core/REST/Settings_Controller.php:48-98`
- **Technical Root Cause:**
  `save_settings()` stores `ems_os_maps_api_secret` in plaintext in `wp_options` (line 77), and both `get_settings()` (line 62) and `save_settings()` (line 94) return the raw secret in JSON responses—even when defined via `EMS_OS_MAPS_API_SECRET` in `wp-config.php`.
- **Exploit Scenario:**
  An admin-side XSS, compromised admin session, or database/backup reader retrieves the plaintext Ordnance Survey Data Hub API secret via `GET /wp-json/ems-route/v1/settings` or `wp_options`.
- **Impact on Youth PII / Operations:**
  Theft of paid/quota-limited Ordnance Survey API credentials.
- **Recommended Fix:**
  Encrypt `ems_os_maps_api_secret` using `Encryption::encrypt()` on save, return only `'has_os_maps_api_secret' => ( $osApiSecret !== '' )` from `get_settings()`/`save_settings()`, and only overwrite when a non-empty replacement secret is submitted.

---

#### EMS-SEC-016: Backup Export Leaks Secrets & Restore Allows Audit Log Erasure
- **Severity & OWASP Tag:** **Medium** — OWASP A02:2021 Cryptographic Failures / A09:2021 Security Logging and Monitoring Failures
- **Location:**
  - `plugins/ems-plugin/src/Core/Backup_Manager.php:20, 122-145, 230`
  - `plugins/ems-plugin/src/Core/Portability_Engine.php:51, 123`
- **Technical Root Cause:**
  `Backup_Manager::export_backup()` exports all `wp_options` matching `ems_%`, sweeping in `ems_osm_client_secret`, `ems_os_maps_api_key`, and plaintext `ems_os_maps_api_secret`. Both `Backup_Manager` and `Portability_Engine` also include `ems_audit_logs` and `TRUNCATE TABLE wp_ems_audit_logs` during import.
- **Exploit Scenario:**
  Sharing a production backup JSON to seed staging/local environments leaks production API secrets; importing a backup with an empty `ems_audit_logs` array erases forensic audit logs.
- **Impact on Youth PII / Operations:**
  Credential sprawl into lower environments and loss of security audit trail integrity.
- **Recommended Fix:**
  Explicitly exclude secret options (`ems_osm_client_secret`, `ems_os_maps_api_key`, `ems_os_maps_api_secret`) from backup exports, and exclude `ems_audit_logs` from `TRUNCATE`/overwrite during restore (recording a `backup_restored` audit entry instead).

---

#### EMS-SEC-017: Unescaped `{{token}}` Substitution in HTML Emails Flowing into Admin `dangerouslySetInnerHTML` Previews
- **Severity & OWASP Tag:** **Medium** — OWASP A03:2021 Injection (CWE-79)
- **Location:**
  - `plugins/ems-plugin/src/Modules/Notifications/Email_Template_Service.php:17-22, 112-152, 223-233`
  - `plugins/ems-plugin/src/Modules/Notifications/Broadcast_Controller.php:407-425`
  - `plugins/ems-plugin/resources/js/admin/email-templates/BroadcastComposer.tsx:727`
  - `plugins/ems-plugin/resources/js/shared/TeamEmailDispatchModal.tsx:797`
- **Technical Root Cause:**
  While Fluent Forms ingest runs `sanitize_text_field()` on signup names (mitigating direct form-submitted `<script>` tags), `Email_Template_Service::render()` performs raw `strtr()` substitution without HTML-escaping plain-text tokens (such as OSM-synced names, unit names, or custom template values) into HTML email bodies. Those rendered HTML strings are returned as `sample_preview.html` and injected directly into the admin DOM via `dangerouslySetInnerHTML` without client-side sanitization (e.g., DOMPurify). Additionally, `build_headers()` strips `\r\n` but does not validate `$reply_to` with `is_email()`.
- **Exploit Scenario:**
  An OSM-synced record or database field containing HTML markup (or attribute-breaking characters) is substituted into a broadcast or team email preview and rendered unescaped in an administrator's browser or recipient email client.
- **Impact on Youth PII / Operations:**
  Potential Stored XSS in admin email-preview screens and HTML content spoofing in outbound parent/explorer emails.
- **Recommended Fix:**
  1. In `Email_Template_Service::render()`, escape all plain-text token values with `esc_html()` except an explicit allowlist of pre-sanitized HTML tokens (e.g., `explorer_list`, `digest_html`).
  2. Validate `$reply_to` with `is_email()` in `build_headers()`.
  3. Render email previews in React inside a sandboxed `<iframe srcDoc={html} sandbox="" />` or sanitize with DOMPurify before `dangerouslySetInnerHTML`.

---

#### EMS-SEC-018: Fluent Forms `leader_email` Spoofing & Logged-In Parent OTP Bypass Without Email Match Check
- **Severity & OWASP Tag:** **Medium** — OWASP A04:2021 Insecure Design / A01:2021 Broken Access Control
- **Location:** `plugins/ems-plugin/src/Integrations/Fluent_Forms_Sync.php:398-399, 543-544, 1174-1188, 1353-1365`
- **Technical Root Cause:**
  1. `build_participant_submission_data()` and `build_expedition_submission_data()` prefer user-submitted `signup_leader_email` over the authoritative `$unit_details['leader_email']` from `wp_ems_units`.
  2. `validate_email_otp()` bypasses OTP verification whenever `is_logged_in_parent_or_network()` is true, without verifying that the submitted `parent_email` matches `wp_get_current_user()->user_email` (relying solely on HTML `readonly`).
- **Exploit Scenario:**
  A form submitter modifies the hidden/readonly `signup_leader_email` or `signup_parent_email` field in browser DevTools to redirect leader approval notifications or register an unverified parent email address without completing OTP verification.
- **Impact on Youth PII / Operations:**
  Redirection of leader notification emails and unverified parent contact records on youth signups.
- **Recommended Fix:**
  Always prefer `$unit_details['leader_email']` over user input (falling back only if empty), and only bypass parent OTP in `validate_email_otp()` when `strcasecmp( $email, wp_get_current_user()->user_email ) === 0`.

---

#### EMS-SEC-019: Unauthenticated OTP Email Bombing & Brute-Force Lockout Bypass
- **Severity & OWASP Tag:** **Medium** — OWASP A04:2021 Insecure Design / A07:2021 Identification and Authentication Failures
- **Location:** `plugins/ems-plugin/src/Integrations/Fluent_Forms_Sync.php:1057-1076, 1225-1235`
- **Technical Root Cause:**
  1. `handle_send_fluent_otp()` (unauthenticated `wp_ajax_nopriv_send_fluent_otp`) keys its 60-second rate limit on `md5( $email . '_' . $field_name )`, where `$field_name` is unvalidated user input. Varying `field_name` bypasses the rate limit completely.
  2. `validate_email_otp()` (lines 1225–1235) checks the 6-digit OTP hash during form submission but never checks or increments the `fluent_otp_att_*` lockout counter (which is only enforced in `handle_verify_fluent_otp()`).
- **Exploit Scenario:**
  An unauthenticated attacker sends rapid requests to `admin-ajax.php?action=send_fluent_otp` targeting a victim's email with incrementing `field_name` values to flood their inbox and exhaust SMTP quotas, or submits unlimited 6-digit OTP guesses via the form validation endpoint within the 30-minute TTL.
- **Impact on Youth PII / Operations:**
  Email bombing / SMTP reputation damage / service disruption during live signups, and weakened OTP verification integrity.
- **Recommended Fix:**
  Allowlist `$field_name` to the configured parent/explorer email field names, rate-limit by `md5( $email )` (independent of `field_name`) plus client IP, and enforce the shared `fluent_otp_att_*` lockout counter inside `validate_email_otp()`.

---

#### EMS-SEC-020: Unbounded GPX Densification & PDF Preview Payloads (Authenticated DoS)
- **Severity & OWASP Tag:** **Medium** — OWASP A04:2021 Insecure Design (CWE-400)
- **Location:**
  - `plugins/ems-plugin/src/Modules/RouteEngine/Core/GPX/GPX_Enrichment_Service.php:67-73, 90, 223-258`
  - `plugins/ems-plugin/src/Modules/RouteEngine/Core/REST/Route_Card_Controller.php:134-153, 322-338`
- **Technical Root Cause:**
  `upload_gpx()` enforces no byte-size limit on GPX payloads; `densifyTrack()` interpolates a vertex every 25 m between consecutive points with no cap on segment distance or total vertices (two antipodal points generate ~800,000 vertices, each invoking OSGB36 conversion and DEM tile reads); `preview_pdf()` places no cap on `cards` or `legs` passed to Dompdf. *(Note: PHP 8.2+ disables external XML entity loading by default, so adding `LIBXML_NONET` is defense-in-depth rather than active XXE.)*
- **Exploit Scenario:**
  Any authenticated user uploads a tiny two-point GPX with antipodal coordinates or posts a large `cards` array to `/ems-route/v1/card/preview-pdf`, exhausting PHP worker memory and CPU.
- **Impact on Youth PII / Operations:**
  Denial of service for the WordPress site during expedition planning/signup windows.
- **Recommended Fix:**
  Cap GPX input at 2 MB, reject `<!DOCTYPE`/`<!ENTITY`, pass `LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING` to `simplexml_load_string()`, cap raw trackpoints (e.g., 20,000), total route length (e.g., 250 km), and densified vertices (e.g., 15,000), and cap `preview_pdf()` to max 10 cards × 50 legs.

---

#### EMS-SEC-021: Developer OAuth Tester (`tools/osm-tester.php`) Shipped in Production `.zip` Archives
- **Severity & OWASP Tag:** **Medium** — OWASP A05:2021 Security Misconfiguration / A02:2021 Cryptographic Failures
- **Location:**
  - `plugins/ems-plugin/tools/osm-tester.php:1-30, 46-65, 100, 566, 697`
  - `bin/package.sh:133-146`
  - `bin/deploy.sh:120-128`
- **Technical Root Cause:**
  Despite its header comment (*"excluded from deployment and packaging"*), neither `bin/package.sh` nor `bin/deploy.sh` excludes `tools/`. When requested directly at `/wp-content/plugins/ems-plugin/tools/osm-tester.php` on a standard WordPress install, `wp-load.php` fails to resolve and line 23 immediately discloses full server filesystem paths to unauthenticated visitors. In environments where `wp-load.php` resolves (requiring `manage_options` at line 28), line 46 trusts `$_SERVER['HTTP_HOST']` for redirects, line 566 sets `'sslverify' => false`, line 100 persists Bearer tokens in `$_SESSION`, and line 697 outputs the active Bearer token into an HTML `<input>`.
- **Exploit Scenario:**
  Unauthenticated visitors request `/wp-content/plugins/ems-plugin/tools/osm-tester.php` to enumerate full server paths; in dev/staging where `wp-load.php` resolves, admin use exposes Bearer tokens to DOM/MITM/session-file leakage.
- **Impact on Youth PII / Operations:**
  Unauthenticated server path disclosure in production and exposed developer OAuth tooling inside the webroot.
- **Recommended Fix:**
  Add `--exclude='tools/'` to `bin/package.sh` and `bin/deploy.sh` (or adopt the allowlist in `EMS-SEC-022`) and move `osm-tester.php` to the repo-root `tools/` directory outside `plugins/ems-plugin/`.

---

#### EMS-SEC-022: Production Packaging (`bin/package.sh`) Uses Incomplete Denylist Leaking Non-Runtime Artifacts & Missing `.env*`/`*.map` Guards
- **Severity & OWASP Tag:** **Medium** — OWASP A05:2021 Security Misconfiguration
- **Location:**
  - `bin/package.sh:133-152`
  - `plugins/ems-plugin/vite.config.ts:21-25`
- **Technical Root Cause:**
  `bin/package.sh:133-146` copies `plugins/ems-plugin/` using a denylist that omits `fluent/` (2.22 MB of Fluent Forms JSON exports exposing internal schemas and `expeditions@see-expeditions.org.uk`), `resources/` (entire uncompiled TS/TSX source tree), `.phpunit.result.cache` (89 KB with local developer paths), `package*.json`, `composer.*`, `skills-lock.json`, and `README.md`. It also lacks `--exclude='.env*'` and `--exclude='*.map'` guards, and copies `vendor/` before running `composer install --no-dev`.
- **Exploit Scenario:**
  Unauthenticated users fetch `/wp-content/plugins/ems-plugin/fluent/fluentform-participant-forms-1-03-07-2026.json`, `.phpunit.result.cache`, or `composer.lock` directly over HTTP; any accidental `.env` or `.map` file would be silently shipped in a release `.zip`.
- **Impact on Youth PII / Operations:**
  Unnecessary attack-surface and internal-schema disclosure, bloated production zips, and risk of accidental `.env` secret leakage.
- **Recommended Fix:**
  Switch `bin/package.sh:133-152` to an explicit **allowlist** (`ems-plugin.php`, `src/`, `assets/`, `composer.json`, `composer.lock`), run `composer install --no-dev --optimize-autoloader`, then delete `composer.json`/`composer.lock` from the staging directory; explicitly set `sourcemap: false` in `plugins/ems-plugin/vite.config.ts`.

---

### Low Severity Findings

---

#### EMS-SEC-023: Unsanitized `ems_route_info` HTML & Unvalidated WhatsApp URL Schemes Stored & Rendered in React
- **Severity & OWASP Tag:** **Low** — OWASP A03:2021 Injection (CWE-79)
- **Location:**
  - `plugins/ems-plugin/src/Data/Expedition_Repository.php:122, 128-129, 144-152`
  - `plugins/ems-plugin/src/Modules/Expeditions/Expedition_Admin_Controller.php:353-388`
  - `plugins/ems-plugin/resources/js/admin/expedition-board/EventDetailPage.tsx:718, 1109, 1116`
  - `plugins/ems-plugin/resources/js/portal/index.tsx:1128, 1139, 1313`
- **Technical Root Cause:** `create_event()` / `update_event()` (`manage_options`) write `ems_route_info` and WhatsApp URLs to post meta without `wp_kses_post()` or `esc_url_raw()`, and React renders them via `dangerouslySetInnerHTML` and unvalidated `<a href>`.
- **Impact:** Defense-in-depth / multisite XSS risk if a compromised admin or imported backup writes unsafe HTML or `javascript:` URIs.
- **Recommended Fix:** Apply `wp_kses_post()` to `ems_route_info` and `esc_url_raw( ..., array( 'https', 'http' ) )` to WhatsApp URLs in `Expedition_Repository::create()` / `update()` and validate `https:`/`http:` schemes in React before binding `href`.

---

#### EMS-SEC-024: Unbounded ZIP Extraction & Missing Service-Layer Square Validation in DEM Handling
- **Severity & OWASP Tag:** **Low** — OWASP A04:2021 Insecure Design / A01:2021 Broken Access Control
- **Location:**
  - `plugins/ems-plugin/src/Modules/RouteEngine/Core/DEM/DEM_Storage_Manager.php:245-280, 333-342`
  - `plugins/ems-plugin/src/Modules/RouteEngine/Core/DEM/OS_Terrain_Binary_Reader.php:122-174`
- **Technical Root Cause:** Admin-only DEM ZIP extraction (`saveUploadedFile()`) streams `.bin` entries via `stream_copy_to_stream()` without a byte cap or `UK_GRID_SQUARES` allowlist check before writing; `deleteTile()` and `OS_Terrain_Binary_Reader::readNodeElevation()` rely on callers rather than validating `/^[A-Z]{2}$/` internally.
- **Impact:** Admin-only zip-bomb disk exhaustion and weaker defense-in-depth against path traversal if internal callers change.
- **Recommended Fix:** Validate `isset( self::UK_GRID_SQUARES[ $sq ] )` before extraction, bound `stream_copy_to_stream()` to `EXPECTED_FILE_SIZE + 1` bytes into a temp file, verify exact size before atomic rename, and enforce `/^[A-Z]{2}$/` inside `deleteTile()` and `getFileHandle()`.

---

#### EMS-SEC-025: Corrupted Root `package-lock.json`, Split Workspace Lockfiles & Misclassified React Dependencies
- **Severity & OWASP Tag:** **Low** — OWASP A06:2021 Vulnerable and Outdated Components / A08:2021 Software and Data Integrity Failures
- **Location:**
  - `package-lock.json:1-112`
  - `plugins/ems-plugin/package.json:17-18, 26-27`
  - `plugins/ems-plugin/package-lock.json`
- **Technical Root Cause:** Root `package-lock.json` contains malformed WSL `/mnt/c/...` links and zero resolved npm packages; `plugins/ems-plugin/package-lock.json` omits `leaflet`, `proj4`, and `proj4leaflet`; `react` and `react-dom` are listed in `devDependencies` while `@types/leaflet` and `@types/proj4` are in `dependencies`. Consequently, `npm audit --omit=dev` produces false-negative results (`0 vulnerabilities`) without auditing bundled production libraries.
- **Impact:** Supply-chain visibility blind spot and non-reproducible frontend builds.
- **Recommended Fix:** Move `react`/`react-dom` to `dependencies` and `@types/*` to `devDependencies`, remove the stale plugin lockfile, and regenerate a single clean root `package-lock.json`.

---

#### EMS-SEC-026: Persona Boundary Leakage of Both Explorer & Parent WhatsApp Invite Links
- **Severity & OWASP Tag:** **Low** — OWASP A01:2021 Broken Access Control
- **Location:** `plugins/ems-plugin/src/Modules/Portal/Portal_Controller.php:633-654`
- **Technical Root Cause:** `get_explorer_detail()` computes a persona-scoped `$whatsapp_link` (lines 633–635) but still returns both `whatsapp_explorers` and `whatsapp_parents` unconditionally at lines 652–653.
- **Impact:** Explorers can obtain the Parents' WhatsApp invite link (and vice versa) from the JSON response.
- **Recommended Fix:** Null out `whatsapp_parents` unless `$access_type === 'parent' || $is_admin`, and null out `whatsapp_explorers` when `$access_type === 'parent' && ! $is_admin`.

---

#### EMS-SEC-027: Unauthenticated Disclosure of All Unit Leader Emails in Fluent Forms HTML
- **Severity & OWASP Tag:** **Low** — OWASP A01:2021 Broken Access Control (Information Exposure)
- **Location:** `plugins/ems-plugin/src/Integrations/Fluent_Forms_Sync.php:940-960, 1027`
- **Technical Root Cause:** `enqueue_form_script()` embeds `leader_email` for every unit into `window.emsUnitMappings` on public signup pages.
- **Impact:** Enables automated harvesting of adult volunteer email addresses (and pairs with `EMS-SEC-013`).
- **Recommended Fix:** Remove `leader_email` from `window.emsUnitMappings` and resolve it strictly server-side from `wp_ems_units` on submission.

---

#### EMS-SEC-028: OAuth `state` Nonce Does Not Bind Flow `mode` & Is Reusable
- **Severity & OWASP Tag:** **Low** — OWASP A01:2021 / A07:2021
- **Location:** `plugins/ems-plugin/src/Admin/OSM_Sync_Auth_Handler.php:53, 74-102`
- **Technical Root Cause:** `$state = wp_create_nonce( 'ems_osm_sync' ) . ':' . $mode;` does not include `$mode` in the nonce action and reuses a 12–24 hour WordPress nonce instead of a single-use cryptographic token.
- **Impact:** Weakens OAuth2 CSRF/state binding if a callback URL is leaked within the nonce window.
- **Recommended Fix:** Generate a 32-byte `random_bytes()` single-use `state` token stored in a 5-minute transient bound to `['user_id', 'mode']`, verify with `hash_equals()`, and delete immediately on callback.

---

#### EMS-SEC-029: Unvalidated Column Names in Backup `$wpdb->insert()` & Unparameterized `intval` `IN (...)` Clauses
- **Severity & OWASP Tag:** **Low** — OWASP A03:2021 Injection (Defense-in-Depth)
- **Location:**
  - `plugins/ems-plugin/src/Core/Backup_Manager.php:235`
  - `plugins/ems-plugin/src/Core/Portability_Engine.php:130, 244`
  - `plugins/ems-plugin/src/Data/Unit_Repository.php:211-212`
  - `plugins/ems-plugin/src/Integrations/Pushback_Sync_Manager.php:53-75`
- **Technical Root Cause:** Backup importers pass raw JSON row keys to `$wpdb->insert()` without filtering against actual table columns (WordPress wraps column keys in backticks without escaping embedded backticks). `Unit_Repository` and `Pushback_Sync_Manager` interpolate `intval`-mapped `IN (...)` lists without `$wpdb->prepare()`.
- **Impact:** Potential SQL injection via malicious column keys in an admin-imported backup JSON; minor refactoring risk in `IN (...)` queries.
- **Recommended Fix:** Filter backup row keys via `array_intersect_key( $row, array_flip( $wpdb->get_col( "DESCRIBE {$full_table}", 0 ) ) )` before `$wpdb->insert()`, and convert `IN (...)` clauses to `array_fill( 0, count( $ids ), '%d' )` + `$wpdb->prepare()`.

---

#### EMS-SEC-030: Loose Host Suffix Check in OIDC Token Capture & Missing `https://` Check on Saved OAuth URLs
- **Severity & OWASP Tag:** **Low** — OWASP A07:2021 / A05:2021
- **Location:**
  - `plugins/ems-plugin/src/Integrations/OIDC_Login_Handler.php:40`
  - `plugins/ems-plugin/src/Admin/Settings_Page.php:93-98`
- **Technical Root Cause:** `str_ends_with( $url_host, 'onlinescoutmanager.co.uk' )` lacks a leading dot (matching `evilonlinescoutmanager.co.uk`). `Settings_Page::save_connection()` saves `ems_osm_auth_url`, `ems_osm_token_url`, and `ems_osm_resource_url` without verifying `https://`.
- **Impact:** Weakened OIDC host matching and potential plaintext OAuth authorization redirect if misconfigured.
- **Recommended Fix:** Check `$url_host === 'onlinescoutmanager.co.uk' || str_ends_with( $url_host, '.onlinescoutmanager.co.uk' )` and require `str_starts_with( $val, 'https://' )` in `Settings_Page::save_connection()`.

---

#### EMS-SEC-031: Predictable Staging Path in `/tmp` Without `mktemp -d` or Exit Trap
- **Severity & OWASP Tag:** **Low** — OWASP A08:2021 (CWE-377)
- **Location:** `bin/package.sh:11, 90, 130-131, 157-159`
- **Technical Root Cause:** `STAGE_ROOT="/tmp/ems-pkg-stage"` is a static path in world-writable `/tmp` with no `EXIT` trap.
- **Impact:** Symlink/pre-creation race on shared build hosts or CI runners.
- **Recommended Fix:** Replace with `STAGE_ROOT="$(mktemp -d)"` and `trap 'rm -rf "${STAGE_ROOT}"' EXIT`.

---

#### EMS-SEC-032: Disabled/Stale CI Workflow & Dev Artifacts Synced by `bin/deploy.sh`
- **Severity & OWASP Tag:** **Low** — OWASP A08:2021 / A05:2021
- **Location:**
  - `.github/workflows/ci.yml.disabled:1-48`
  - `bin/deploy.sh:25-26, 113, 120-128`
- **Technical Root Cause:** CI is disabled, uses outdated root paths, runs `npm install` instead of `npm ci`, lacks `permissions: contents: read`, SHA-pinned actions, and `composer audit`/`npm audit` gates. `bin/deploy.sh` installs dev Composer dependencies and syncs `tools/`, `fluent/`, and `resources/` to `WP_PLUGINS_DIR`.
- **Impact:** Security regressions can merge unchecked; dev toolchain is deployed if `bin/deploy.sh` is aimed at staging.
- **Recommended Fix:** Re-enable `.github/workflows/ci.yml` with SHA-pinned actions, `permissions: { contents: read }`, `npm ci`, and dependency audit gates; exclude `tools/`, `fluent/`, `resources/`, and dev configs from `bin/deploy.sh`.

---

## 4. Hardening & Defence-in-Depth Checklist

1. **Centralized REST Authorization Policy Layer:**
   - Introduce a shared `AuthorizationPolicy` service (e.g., `canAccessScout( $user_id, $scout_id )`, `canAccessTeam( $user_id, $team_id )`, `getAuthorizedUnitIds( $user_id )`) used uniformly across `Portal_Controller`, `Route_Card_Controller`, `Fluent_Forms_Sync`, and `Unit_Leader_Controller` so object-level checks are never re-implemented ad hoc.
   - Add automated PHPUnit integration tests asserting HTTP `403` for cross-team Route Card reads/writes, cross-explorer Place Offer responses, cross-unit Leader Dashboard queries, and unauthenticated `signup_scoutid` forgery.
2. **HTTP Security Headers & CSP:**
   - Serve strict response headers on portal, leader dashboard, and route-card studio routes: `Content-Security-Policy` (restricting `script-src` to `'self'` and `frame-ancestors 'self'`), `X-Content-Type-Options: nosniff`, `Referrer-Policy: strict-origin-when-cross-origin`, and `Cache-Control: no-store` on all JSON REST endpoints returning youth PII or tokens.
3. **Immutable Security Audit Logging:**
   - Log security-relevant events (failed offer/route-card authorization denials, OIDC role changes, backup exports/imports, volunteer record modifications, and OSM sync runs) to `wp_ems_audit_logs`, and make `wp_ems_audit_logs` append-only (never truncated by backup restore).
   - Ensure no log sink (`error_log`, `OSM_Sync_Logger`, `Audit_Logger`) can ever emit `Authorization` headers, OAuth tokens, or raw OSM member payloads.
4. **Release Packaging & Supply-Chain Integrity:**
   - Convert `bin/package.sh` to an explicit allowlist, add a post-build CI verification step that asserts zero occurrences of `tools/`, `fluent/`, `resources/`, `.env`, `*.map`, `.phpunit.result.cache`, or `define( 'EMS_DEBUG', true )` inside the generated `.zip`.
   - Maintain a single clean root `package-lock.json` and run `composer audit` + `npm audit --omit=dev` on every PR.
5. **WordPress Production Configuration Guardrails:**
   - Ensure `WP_DEBUG_DISPLAY` and `WP_DEBUG_LOG` are disabled in production (or `WP_DEBUG_LOG` points outside the webroot), disable `DISALLOW_FILE_EDIT`, and confirm `AUTH_KEY`/`SECURE_AUTH_KEY` are high-entropy random values before migrating `Encryption` to AES-256-GCM.

---

## 5. Prioritised Remediation Plan

To eliminate active youth-PII, safeguarding, and credential risks **without disrupting live expedition sign-ups**, deploy fixes in two staged waves:

### Wave 1 — Immediate Hotfixes (Deploy First; Zero Schema or UX Disruption)
1. **Disable Production Debug Logging (`EMS-SEC-006`):** Set `EMS_DEBUG` default to `false` in `ems-plugin.php:20`, redact `Authorization` and remove raw `$body` logging in `Live_Driver.php`, and remove `OSM_API_Client.php:106`. Rotate/purge existing production PHP/WordPress error logs.
2. **Close Place Offer IDOR (`EMS-SEC-001`):** Derive `$scout_id` authoritatively from `$signup_row` in `Portal_Controller::respond_to_offer()` and require `notification_status = 'notified'` in the `UPDATE`.
3. **Close Route Card IDOR, GPX Local File Read & Dompdf SSRF (`EMS-SEC-002`, `EMS-SEC-007`, `EMS-SEC-008`):**
   - Add `user_can_access_team()` to all non-review `/ems-route/v1/*` routes and remove `ems_lic_private_phone` from `EmsRouteBridgeAdapter`.
   - Remove the `file_exists()` / `file_get_contents()` branch from `GPX_Enrichment_Service::enrichGpx()`.
   - Set `isRemoteEnabled => false` in `Route_Card_PDF_Generator` and validate + `esc_html()` `$settingOut`.
4. **Fix Fail-Open OIDC Role Escalation (`EMS-SEC-003`):** Fail closed when `$token` or `$payload` is empty, remove `'local'` from the `ems_leader` branch, protect `administrator` accounts, and audit existing `ems_leader` users in production to revoke any erroneously escalated accounts.
5. **Scope Unit Leader PII & Remove Public Leader Email Leaks (`EMS-SEC-004`, `EMS-SEC-027`):** Filter `GET /ems/v1/leader-dashboard/signups` by the leader's assigned units server-side, gate `window.emsLeaderDashboard.units` on `$can_access` without `leader_email`, and strip `leader_email` from `window.emsUnitMappings`.
6. **Fix Fluent Forms Ownership Validation & OTP Abuse (`EMS-SEC-005`, `EMS-SEC-018`, `EMS-SEC-019`):** Fix the `fluentform/validation_errors` 3-arg signature, remove `signup_scoutid` override, force `$scout_id = 0` for unauthenticated submissions, prefer `wp_ems_units.leader_email`, check `user_email` on logged-in OTP bypass, allowlist `field_name`, and enforce OTP attempt lockouts in `validate_email_otp()`.
7. **Lock Down Backup Import & Remove `tools/osm-tester.php` (`EMS-SEC-009`, `EMS-SEC-010`, `EMS-SEC-021`, `EMS-SEC-022`):** Replace `maybe_unserialize()` with `allowed_classes => false`, enforce an option allowlist in `Backup_Manager::import_backup()`, and switch `bin/package.sh` to an explicit allowlist excluding `tools/`, `fluent/`, `resources/`, and `.phpunit.result.cache`.

### Wave 2 — Structural Hardening (Next Sprint / Post-Signup-Peak)
1. **In-Memory OAuth Tokens & AEAD Encryption (`EMS-SEC-011`, `EMS-SEC-012`, `EMS-SEC-015`, `EMS-SEC-016`, `EMS-SEC-028`):** Remove OAuth token persistence from `wp_options`/`wp_usermeta`, migrate `Encryption` to versioned `aes-256-gcm` (`v2:`), encrypt and mask `ems_os_maps_api_secret`, exclude secrets and `ems_audit_logs` from backup export/truncate, and switch OAuth `state` to single-use `random_bytes()`.
2. **Volunteer Integrity & CPT/Role Least Privilege (`EMS-SEC-013`, `EMS-SEC-014`):** Protect existing volunteer profiles and `confirmed = 1` shifts from unauthenticated overwrites; set `expedition`/`team` CPTs to `public => false, show_in_rest => false` and remove `edit_posts` from `ems_leader`.
3. **Rendering, DoS & Defense-in-Depth (`EMS-SEC-017`, `EMS-SEC-020`, `EMS-SEC-023`, `EMS-SEC-024`, `EMS-SEC-026`, `EMS-SEC-029`, `EMS-SEC-030`):** Escape plain-text email tokens + sandbox React email previews, enforce GPX/PDF/DEM size and vertex bounds, sanitize `ems_route_info`/WhatsApp URLs, filter backup restore columns, and tighten OIDC host/HTTPS validation.
4. **Supply Chain & CI Governance (`EMS-SEC-025`, `EMS-SEC-031`, `EMS-SEC-032`):** Rebuild a single clean root `package-lock.json` with corrected React `dependencies`, harden `bin/package.sh` with `mktemp -d` + `trap`, and re-enable GitHub Actions CI with `composer audit` and `npm audit --omit=dev` gates.
