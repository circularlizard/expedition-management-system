# EMS Agent Coding Context

This file provides the essential context for any AI coding agent (Cascade, OpenCode, etc.) working on this codebase. Read it in full before writing any code.

---

## 1. Project Overview & Monorepo Architecture

This repository is a monorepo housing the South East Scotland Scouts Expedition Management System (EMS):

- **`plugins/ems-plugin`**: Unified WordPress plugin managing Duke of Edinburgh expeditions, participant signups, unit mapping, leader dashboard, volunteer availability, OSM synchronisation, and native GPX route planning / terrain elevation (`EMS\Modules\RouteEngine`). PHP backend + React/TypeScript SPAs. Data served via REST APIs (`/wp-json/ems/v1/` and `/wp-json/ems-route/v1/`).
- **`packages/contracts`**: Shared TypeScript contracts, DTO types, and schema definitions.

---

## 2. TDD Workflow — Mandatory

All work follows this sequence **without exception**:

1. Write Gherkin scenarios (`tests/features/*.feature`) for **observable behaviour** — business logic, REST API shape/auth, UI behaviour.
2. User reviews and validates scenarios.
3. Write failing PHPUnit / Vitest tests implementing the scenarios (red).
4. Implement production code until tests pass (green).
5. Refactor keeping tests green.

**CPT registration, meta field wiring, and table schema** are tested directly in PHPUnit (Brain Monkey stubs) — not via Gherkin.

---

## 3. Namespace & File Conventions

### Monorepo Workspaces
- **Core Plugin (`plugins/ems-plugin/`)**:
  - PSR-4 autoload: `EMS\` → `src/`, `EMSRoute\` → `src/Modules/RouteEngine/`, `EMS\Tests\` → `tests/`
  - Class naming: `Snake_Case` (e.g. `OSM_Section_Importer`, `Team_Repository`)
  - Test files mirror `src/` under `tests/Unit/` (e.g. `src/Data/Team_Repository.php` → `tests/Unit/Data/Team_RepositoryTest.php`)
- **Shared Contracts (`packages/contracts/`)**:
  - Exported TypeScript interfaces and schemas (`@seee/contracts`).
- **Gherkin feature files**: `tests/features/{stage}-{topic}.feature`

---

## 4. PHP Test Anatomy

All PHP tests extend `EMS\Tests\EMSTestCase` (or `EMSRoute\Tests\TestCase`) which sets up Brain Monkey and stubs common WP functions.

```php
<?php
namespace EMS\Tests\Data;

use EMS\Tests\EMSTestCase;
use EMS\Data\Team_Repository;
use Brain\Monkey\Functions;

class Team_RepositoryTest extends EMSTestCase {
    public function test_create_team_generates_sequential_code(): void {
        // Arrange
        Functions\when('wp_insert_post')->justReturn(42);
        Functions\when('update_post_meta')->justReturn(true);
        // ... stub get_posts to return existing teams

        $repo = new Team_Repository();

        // Act
        $result = $repo->create_team(event_id: 10, event_code: 'H-SP1');

        // Assert
        $this->assertSame('H-SP1-1', $result['team_code']);
    }
}
```

Key patterns:
- `Functions\when('wp_fn')->justReturn($value)` — stub with fixed return
- `Functions\when('wp_fn')->alias(fn($arg) => ...)` — stub with logic
- `Functions\expect('wp_fn')->once()->with($expected)` — assert called once with args
- `Mockery::mock(InterfaceName::class)` — mock interfaces/classes
- `$this->expectException(\Exception::class)` — assert throws

Common stubs already in `EMSTestCase::setUp()`: `delete_transient`, `get_transient`, `set_transient`, `esc_html__`, `__`, `sanitize_text_field`, `esc_url_raw`, `update_option`, `current_time` (returns `'2026-06-13 20:00:00'`), `get_current_user_id` (returns `1`), `wp_die` (throws `\Exception`).

Add any additional stubs your test needs in the individual test `setUp()`.

---

## 5. Key Architecture Rules

### Identity anchor
**`ems_osm_explorers.scout_id` is the primary identity anchor for explorers — NOT `wp_users.ID`.** WP User accounts are NOT created during OSM sync. `wp_user_id` on `ems_osm_explorers` is nullable and only populated after an explorer logs in via OIDC.

Team membership is keyed on `scout_id`: `ems_team_members.scout_id` → `ems_osm_explorers.scout_id`. The `ems_team_members.user_id` column is optional (0 when the explorer has no WP account) and is only populated for future WP-user linkage — never required to add/remove/move a member.

### No token storage
OSM OAuth tokens are **never stored server-side**. The personal OAuth2 code flow is admin-triggered per sync action. Tokens are used once and immediately discarded.

### API mode
`ems_api_mode` WP Option controls the driver: `mock` | `live` | `live-auth-only` | `live-limited`. Always use `OSM_API_Client` — never call OSM directly.

---

## 6. DB Tables

All created by `Table_Installer` on plugin activation. Tables are created and queried with the WordPress table prefix, i.e. `$wpdb->prefix . 'ems_<name>'` (e.g. `wp_ems_team_members`). Always build table names with `$wpdb->prefix` — never hard-code a bare `ems_` prefix.

| Table | Key columns |
|---|---|
| `ems_team_members` | `id, team_post_id, scout_id, user_id (nullable/0), added_by, added_at` |
| `ems_volunteers` | `id, osm_user_id, user_id, first_name, last_name, email, phone, dbs_number, qualifications, preferred_roles, constraints, created_at, updated_at` |
| `ems_volunteer_availability` | `id, volunteer_id, user_id (nullable), expedition_post_id, date, overnight, confirmed, confirmed_by, updated_at, signup_type` |
| `ems_route_submissions` | `id, team_post_id, version, file_type, wp_media_id, submitted_by, submitted_at, feedback, status` |
| `ems_osm_explorers` | `id, scout_id (UNIQUE), wp_user_id (nullable), section_id, first_name, last_name, email, parent_email, email1, email2, p1_email1, p1_email2, p2_email1, p2_email2, patrol, first_aid_level, dofe_number, additional_support_needs, last_local_update_at, last_ems_push_at, synced_at` |
| `ems_audit_logs` | `id, user_id, action, target_scout_id, ip_address, user_agent, timestamp` |
| `ems_osm_events` | `id, event_id, section_id, name, start_date, end_date, location, yes_members, yes_leaders, no, synced_at` |
| `ems_osm_event_attendance` | `id, event_id, scout_id, status, synced_at` |
| `ems_units` | `id, unit_id (UNIQUE), district, name, short_code (UNIQUE), leader_email, secondary_leader_emails, created_at, updated_at` |
| `ems_participant_signups` | `id, scout_id, parent_user_id, unit_id, unit_name, explorer_first_name, explorer_last_name, explorer_email, parent_email, leader_email, dofe_level, dob, dofe_registered, dofe_number, dofe_org, bronze_completion, silver_completion, signup_status, kanban_stage, processing_notes, payment_status, processed_by, processed_at, form_submission_id, created_at, updated_at` |
| `ems_expedition_signups` | `id, scout_id, parent_user_id, unit_id, unit_name, explorer_first_name, explorer_last_name, explorer_email, parent_email, leader_email, dofe_level, dob, gender, dofe_registered, dofe_number, expedition_preferences, additional_support_needs, asn_validated, first_aid_status, first_aid_expiry, signup_status, kanban_stage, processing_notes, participant_place_allocated, participant_signup_id, form_submission_id, created_at, updated_at` |
| `dofe_route_cards` | `id, expedition_id, team_id, day_number, route_title, header_data, route_data, status, approved_by, approved_at, pdf_file_path, created_at, updated_at` |
| `ems_cohorts` | `id, name, dofe_level, transport_mode, practice_expedition_id, qualifier_expedition_id, practice_team_post_id, qualifier_team_post_id, cohort_status, notes, created_by, created_at, updated_at` |
| `ems_cohort_members` | `id, cohort_id, expedition_signup_id, scout_id, availability_override, member_status, practice_team_post_id_override, qualifier_team_post_id_override, notes, added_by, created_at, updated_at` |
| `ems_notification_logs` | `id, template_slug, trigger_type, batch_id, dispatch_mode, recipient_to, recipient_cc, recipient_bcc, recipient_email, cc_emails, subject, target_scout_id, target_signup_id, target_signup_type, target_team_id, target_expedition_id, dedupe_key, status, error_message, metadata, triggered_by, sent_at` |
| `ems_email_templates` | `id, slug (UNIQUE), label, category, description, subject, reply_to, body, addressing_policy, is_system, created_at, updated_at` |
| `ems_teammate_preferences` | `id, source_signup_id, target_signup_id, wishlist_hash, raw_token, unit_hint, preference_type, match_status, confidence_score, candidate_ids_json, flag_negation, reviewed_by, reviewed_at, created_at, updated_at` |

---

## 7. Custom Post Types

| CPT slug | Admin label | Post parent | Status |
|---|---|---|---|
| `season` | Season | — | **Retired** (migrated to post_parent = 0 on expeditions) |
| `expedition` | Event | 0 (top-level) | Active |
| `team` | Team | `expedition` post ID | Active |

### `expedition` meta fields
`ems_event_code`, `ems_type` (`training`\|`practice`\|`qualifying`), `ems_transport` (`hillwalking`\|`biking`\|`paddling`), `ems_level` (`bronze`\|`silver`\|`gold`), `ems_lic_name`, `ems_lic_email`, `ems_lic_phone`, `ems_lic_id`, `ems_start_location`, `ems_end_location`, `ems_start_date`, `ems_start_time`, `ems_end_date`, `ems_end_time`, `ems_osm_event_id`, `ems_route_info`, `ems_route_deadline`, `ems_status`

### `team` meta fields
`ems_team_code`, `ems_team_number`, `ems_route_status`, `ems_route_feedback`, `ems_gpx_file_id`, `ems_route_card_file_id`

Team size 4–7 is the official range — outside this range flag a warning (not a hard block). A team with zero members must be deleted automatically.

---

## 8. REST API Conventions

- All endpoints: `ems/v1/` namespace
- All admin endpoints: `'permission_callback' => fn() => current_user_can('manage_options')`
- Error responses: Always return native `\WP_Error` objects: `return new \WP_Error('ems_error_code', 'Human message', ['status' => 4xx]);`. Never return `WP_REST_Response` with an error dictionary payload.
- Success responses: `return new \WP_REST_Response($data, 200);`
- Method signatures: Controller methods must declare return types as `: \WP_REST_Response|\WP_Error`.
- Frontend error handling: Verify both HTTP response failure (`!response.ok`) and WordPress REST error objects (`data.code && data.message` or `data.error`).
- Test with `WP_REST_Request` — do not make real HTTP calls in tests

---

## 9. WP User Meta Keys & Roles

Written by `OIDC_Login_Handler` on OIDC login:

| Key | Type | Description |
|---|---|---|
| `ems_osm_id` | int | OSM `user_id` |
| `ems_access_type` | string | `'parent'` \| `'member'` \| `'local'` |
| `ems_scout_ids` | int[] | OSM `member_id` list (serialized) |
| `ems_section_ids` | int[] | OSM section IDs this user administers |
| `ems_children` | array | Explorer records linked to parent account |
| `ems_unit` | string | Patrol/unit name from OSM |

### WordPress User Roles
Programmatically registered on plugin activation and mapped dynamically on OIDC login:
* `ems_parent` — assigned when `ems_access_type === 'parent'`.
* `ems_explorer` — assigned when `ems_access_type === 'member'`.
* `ems_leader` — assigned when `ems_access_type === 'local'` or the user has section IDs in `ems_section_ids`.

---

## 10. WP Options

| Option key | Description |
|---|---|
| `ems_managed_sections` | `{section_id: {name, type}}` — sections under management |
| `ems_api_mode` | `mock` \| `live` \| `live-auth-only` \| `live-limited` |
| `ems_sync_limit` | int — member cap for `live-limited` mode (default 5) |
| `ems_osm_client_id` | OSM OAuth client ID |
| `ems_osm_client_secret` | OSM OAuth client secret (AES-256-CBC encrypted) |
| `ems_osm_api_base_url` | OSM API origin (e.g. `https://www.onlinescoutmanager.co.uk`) |
| `ems_osm_scope` | OAuth scope string |
| `ems_failed_pushback_queue` | Serialized array of failed OSM write jobs |
| `ems_fluent_participant_form_id` / `ems_fluent_expedition_form_id` | int — Fluent Forms participant (Form 6) & expedition (Form 7) IDs |
| `ems_participant_form_mappings` / `ems_expedition_form_mappings` | Field mappings from Fluent Forms submissions to EMS signup columns |

---

## 11. Mock Data Files (`tests/mocks/`)

| File | Used by |
|---|---|
| `osm-get-data-payload-explorer.json` | Explorer OIDC login (userid 20001, scout 30001) |
| `osm-get-data-payload-parent.json` | Parent OIDC login (userid 20002, children 30001/30002) |
| `osm-list-of-members.json` | 127 members, scout IDs 3417257+, patrol IDs 99200+ |
| `osm-member-detail.json` | Keyed map `{scout_id: {email, parent_email}}` |
| `osm-events.json` | 2 events, IDs 40001/40002 |
| `osm-event-attendance.json` | All 127 members, varied status |
| `osm-flexi-record-structure.json` | Section 99001, extraid 99848 |
| `osm-flexi-record-data.json` | All 127 members, varied flexi fields |
| `osm-patrols.json` | Mock patrol IDs matching member list |

---

## 12. Monorepo Quality & Verification Scripts

All testing and static analysis can be run from the repository root:

```bash
# JS/TS Tests across workspaces
npm run test

# Build all workspace assets
npm run build

# PHPUnit test suite
npm run test:php       # composer --working-dir=plugins/ems-plugin exec phpunit

# Static Analysis (PHPStan)
npm run stan           # phpstan for plugins/ems-plugin

# Complete Verification Gate (Runs tests, builds, PHPUnit, and PHPStan)
npm run verify:all
```

### UI feature tests
Gherkin UI scenarios are implemented with **Vitest + React Testing Library**. In Vitest, API hooks are mocked with `vi.mock()` or inline mock data so components render and interact without a WordPress server. Full browser E2E tests (Playwright) are reserved for staging smoke tests.

---

## 13. OSM API Call Flow (authoritative)

1. `get_data_payload(token)` → `ext/generic/startup/` — sections + terms
2. `get_section_members(section_id, term_id)` → `ext/members/contact/`
3. Per member: `get_member_detail(section_id, scout_id, term_id)` → `ext/customdata/`
4. `get_section_events(section_id, term_id)` → `ext/events/summary/`
5. `get_event_attendance(section_id, event_id)` → `ext/events/summary/`
6. `get_flexi_structure(section_id, term_id)` → `ext/members/flexirecords/`

Never call OSM endpoints directly. Always use `OSM_API_Client` methods.

---

## 14. Build, Deploy & Workstation Infrastructure

| Script / Command | Purpose |
|---|---|
| `bash bin/setup-workstation.sh` | Idempotent workstation bootstrap (prereqs, wp-content dirs, dependencies, Docker stack, WP core, third-party plugins, seed data) |
| `bash bin/deploy.sh [ems\|rce\|all] [--skip-build]` | Build JS & Composer deps, sync to local WP plugins dir, and activate via WP-CLI |
| `bash bin/package.sh [ems\|rce\|all] [--no-bump\|--bump=patch\|minor\|major]` | Stage clean copy, install production autoloader, and create standard plugin `.zip` in `dist/` |
| `bash bin/preflight-snapshot.sh [--mode=local\|remote] [--out=/dir]` | Capture CPT counts, 10 table row counts, DB dump, parity manifest (`ems-parity-manifest.json`), and unified backup (`ems-unified-backup.json`) |

Root npm deployment and packaging shortcuts:
- `npm run deploy:ems` / `npm run deploy:rce`
- `npm run package:ems` / `npm run package:rce` / `npm run package:all`

`npm run build` is acceptable during active development to enable JS tests. However, **every development phase must finish with `bash bin/deploy.sh`** to sync the built assets and PHP to the local WordPress install. Never leave a phase complete without running the deploy script.

---

## 15. Version Scheme & Bumping Rules

Both plugins follow Semantic Versioning (`MAJOR.MINOR.PATCH`).
Versions live in their primary bootstrap file headers and constants:
- `plugins/ems-plugin/ems-plugin.php` (`* Version:` and `EMS_VERSION`)
- `plugins/ems-route-card-engine/ems-route-card-engine.php` (`* Version:` and `EMS_ROUTE_CARD_VERSION`)

### When to Bump What
- **`MAJOR` (e.g. 1.0.0 → 2.0.0)**:
  - **Triggers**: Breaking schema changes requiring manual database migration or data conversion, major architectural overhauls, or breaking REST API alterations.
  - **Authority**: Reserved strictly for the user. Never bump `MAJOR` autonomously without explicit user instruction.
  - **Action**: Pass `--bump=major` to `bin/package.sh`, or edit header/constant manually.
- **`MINOR` (e.g. 1.0.0 → 1.1.0)**:
  - **Triggers**: Completion of a new named milestone, feature stage, or significant new capability added in a backward-compatible manner.
  - **Action**: Pass `--bump=minor` to `bin/package.sh`, or edit header/constant manually.
- **`PATCH` (e.g. 1.0.0 → 1.0.1)**:
  - **Triggers**: Bug fixes, security patches, styling/UI tweaks, or test coverage enhancements.
  - **Action**: `bin/package.sh` automatically increments the patch segment by default on every release zip creation (use `--no-bump` to prevent).

---

## 16. Commit Message Rules

All commits must have **meaningful messages** that describe *what changed and why*, not just *what file was touched*.

Format:
```
<type>(<scope>): <short imperative summary>

[Optional body: explain the why, not the what. Reference the feature/stage if relevant.]
```

Types: `feat`, `fix`, `test`, `refactor`, `chore`, `docs`

Examples:
- `feat(explorers): link wp_user_id on OIDC login via email match`
- `fix(sync): preserve wp_user_id when OSM replace overwrites explorer row`
- `test(team-repo): add PHPUnit coverage for sequential team code generation`
- `chore(deploy): update bin/deploy.sh for monorepo target selection`

Rules:
- **No** `update file`, `fix bug`, `WIP`, or single-word messages.
- Scope should match the class, feature area, or stage (e.g. `explorers`, `expedition-board`, `sync`, `training`, `route-engine`).
- If a commit closes a stage or sub-task, note it in the body (e.g. `Completes Stage 1.11 step 1a`).

---

## 17. Security, Passwords & Credentials Rules

- **No Unauthorized Password Resets:** Under no circumstances may an agent reset, update, or overwrite user account passwords (including local WordPress administrator or test accounts) without the user's explicit request and approval.
- **Ask for Unknown Credentials:** If a workflow, browser automation, or test script requires a password or secret that is not known to the agent, the agent must ask the user directly instead of overriding it or creating a temporary credential.

---

## 18. Static Analysis & Security Rules

All modifications must adhere to these safety and coding conventions:

### PHPStan Analysis
Before completing any task, run PHPStan to ensure no new errors are introduced:
```bash
npm run stan
```
Do not "baseline" new errors. Baselines are reserved strictly for legacy code or WordPress core API typing quirks (like hidden submenu pages).

### Request Validation & Redirection
- Always use `wp_safe_redirect()` instead of raw `wp_redirect()` unless an external redirect is explicitly intended and documented.
- Always unslash (`wp_unslash()`) and escape/sanitize variables accessed directly from superglobals (`$_POST`, `$_GET`, `$_SERVER`, etc.) before using them.

---

## 19. Safe Development Mandates for AI Agents (Golden Safety Rules)

To protect production and local environments, ensure zero data loss, and maintain strict blast-radius isolation, every AI coding agent must adhere to the following six golden safety rules:

### Rule 1: Zero Destructive Database Operations
- **NEVER** execute `docker-compose down -v`, `wp db reset`, `DROP TABLE`, `TRUNCATE`, or unconstrained `DELETE` statements.
- MariaDB named volume `db_data` contains live developmental data across 10 custom tables and CPTs that cannot be automatically re-seeded if wiped.
- Before executing any database schema migration or complex data refactor, **ALWAYS** generate a preflight safety snapshot:
  ```bash
  bash bin/preflight-snapshot.sh --mode=local --out=/tmp/ems-preflight-backup/
  ```

### Rule 2: Standalone Repository Isolation (`login-with-google`)
- `login-with-google` (`oauth-login`) remains in its own standalone repository (`../login-with-google`).
- **NEVER** move, delete, or merge `login-with-google` into the monorepo. It is synced into the local Docker environment exclusively via `bin/setup-workstation.sh` or `rsync` into `wordpress-env/wp-content/plugins/oauth-login/`.

### Rule 3: Modular Kernel & Blast-Radius Architecture
When adding or refactoring features in `plugins/ems-plugin`:
- **Vertical Domain Modules (`src/Modules/`)**: Every domain feature must implement `EMS\Contracts\ModuleInterface` (`getSlug()`, `isAlwaysOn()`, `register()`, `boot()`) and boot through `Module_Registry`.
- **Fault-Isolated Booting**: If your module can encounter runtime errors during startup, ensure it degrades gracefully without throwing uncaught exceptions out of `Module_Registry`.
- **Dynamic Feature Flags**: Check `Feature_Flags::is_enabled($slug)` to allow features to be disabled via `ems_feature_flags` in WP-CLI or EMS Settings during maintenance.
- **Shortcode Error Boundaries**: Wrap all public shortcodes (`[ems-portal]`, `[ems-leader-dashboard]`, `[ems-volunteer-signup]`, `[ems_signup_banner]`) in `Shortcode_Boundary::execute()` so exceptions render a styled fallback card rather than crashing public WordPress pages.
- **Anti-Corruption Adapters**: **ZERO direct calls** to third-party functions (such as `tutor_utils()`) or raw third-party hooks (`fluentform/*`) in `src/Modules/`. Third-party dependencies must live exclusively inside `src/Integrations/` adapters that return fallback objects (e.g., `TrainingStatusDTO::unavailable()`) if the dependency is missing.
- **Frontend Error Boundaries**: Wrap React SPAs and major tabs in `<ModuleErrorBoundary />` so component crashes do not break sibling tabs or navigation.

### Rule 4: Git History & Commit Integrity
- Always use `git mv` when relocating files to ensure `git log --follow` traverses history across directory moves.
- **Crucial Sequencing Rule**: Never mix file moves with namespace refactoring or functional code changes in the same commit. Always commit the file moves first, verify tests pass, and then refactor namespaces in subsequent commits.

### Rule 5: Non-Destructive Packaging & Deployment
- Never deploy working-tree directories with `vendor/` or `node_modules/` directly to Staging or Production.
- Always use `bash bin/package.sh [all|ems|rce]` to produce self-contained `.zip` archives. The packager stages a clean copy in `/tmp/ems-pkg-stage/`, installs `--no-dev` Composer dependencies, and ensures the top-level archive directory matches the WordPress plugin slug (`ems-plugin/` or `ems-route-card-engine/`).

### Rule 6: Mandatory Verification Before Declaring Done
Before reporting any task complete:
1. Run static analysis and tests across both plugins:
   ```bash
   npm run verify:all
   ```
2. Verify local WordPress deployment:
   ```bash
   bash bin/deploy.sh
   ```
3. Verify that `/wp-json/ems/v1/` and `/wp-json/ems-route/v1/` return HTTP 200 without PHP warnings or fatals in Docker logs (`docker logs wordpress-env-wordpress-1 --tail 50`).

### Rule 7: WordPress Hook Signature & Admin Lifecycle Verification
- **Never strictly type action callback parameters as `?object` or scalars without `mixed` fallbacks:** When WordPress `WP_Hook::apply_filters` executes action callbacks where no arguments were passed to `do_action()`, its internal filter runner passes an empty string `''` as argument 1 to callbacks registered with default `$accepted_args = 1`. If an action callback parameter is typed as `?object $screen`, PHP throws a fatal `TypeError: Argument #1 must be of type ?object, string given`. Always type such hook parameters as `mixed $arg = null` and check with `is_object()`.
- **Never verify admin pages solely by calling `render()` in isolation:** In WordPress admin, `wp-admin/admin.php` executes `do_action("load-{$page_hook}")` before rendering. Testing `render()` directly in unit tests or via WP-CLI bypasses the load hooks. Always simulate the complete lifecycle:
  ```bash
  wp eval '
  wp_set_current_user(1);
  require_once ABSPATH . "wp-admin/includes/admin.php";
  set_current_screen("ems_page_ems-settings");
  do_action("load-ems_page_ems-settings");
  (new \EMS\Admin\Settings_Page())->render();
  ' --allow-root
  ```
- **Always check web server responses & error logs:** After deploying to the local container, verify that admin endpoints return HTTP 200 or 302 (redirect) rather than HTTP 500, and ensure no fatal errors or warnings exist in `docker logs wordpress-env-wordpress-1 --tail 50`.

### Rule 8: Unified Admin Menu Registration (`Menu_Manager`)
- **Centralize all admin menu and submenu registrations in `Menu_Manager`:** Never register `admin_menu` action hooks inside individual domain modules (e.g. `LeaderDashboardModule`), controllers (`Admin_Studio_Controller`), or page classes (`Admin_Page`, `Settings_Page`, `Training_Report_Page`) with scattered priority integers (11, 12, 14, 16, 18).
- **Submenu ordering is sequential:** Submenu order under `ems` is determined by the PHP call order of `add_submenu_page()` in `Menu_Manager::register_menus()`.
- **Hidden utility screens:** For pages that need to be routable (e.g., accessed via modal links or direct redirects like `ems-column-mapper`) without appearing in the WordPress sidebar menu, pass `$parent_slug = null` to `add_submenu_page()`.
- **Unit test coverage:** Any modification to the admin menu hierarchy must update and pass `EMS\Tests\Unit\Admin\Menu_ManagerTest`.

---

## 20. Release Versioning Policy (When to Bump vs. Not Bump)

Versioning across this repository adheres strictly to Semantic Versioning (`MAJOR.MINOR.PATCH`):

### 1. When NOT to bump (`bash bin/package.sh --no-bump`)
- **Development & Iteration:** During local feature work, bug investigation, and intermediate commits on a working branch.
- **Verification Builds:** When building staging test archives during pull request reviews or verification audits before final release approval.
- **Goal:** Keep version numbers deterministic and prevent artificial version inflation across iterative review cycles.

### 2. When to bump (`bash bin/package.sh [--bump=patch|minor|major]`)
Only bump when cutting a formal, releasable artifact destined for deployment to Staging or Production:
- **Patch Bump (`--bump=patch`, e.g. 1.0.21 -> 1.0.22):**
  - Backward-compatible bug fixes.
  - Minor UI adjustments, styling fixes, or documentation updates.
  - Internal refactoring that does not introduce new shortcodes, schema tables, or API endpoints.
- **Minor Bump (`--bump=minor`, e.g. 1.0.21 -> 1.1.0):**
  - New backward-compatible functionality or modules (e.g. adding the native Route Engine module, adding new settings tabs, adding new shortcodes).
  - Additive database schema migrations (adding new tables/columns with non-breaking defaults).
  - New public REST API routes.
- **Major Bump (`--bump=major`, e.g. 1.0.21 -> 2.0.0):**
  - Breaking API route changes or deprecations.
  - Database schema restructuring requiring manual migration scripts or breaking existing stored schemas.
  - Architectural overhauls that require administrator intervention or breaking changes to shortcode syntax.
