# Final Specification: Volunteer Sign-Up, Returning Portal & Confirmation Notifications (`[ems-volunteer-portal]`)

**Status:** Final Phase 1 Specification (Implementation-Ready)

**Target Plugin:** `plugins/ems-plugin` (`VolunteersModule` & `NotificationsModule`)

**Shortcode:** `[ems-volunteer-portal]` (separate from `[ems-portal]`, `[ems-leader-dashboard]`, and `[ems-lic-dashboard]`)

---

## 1. System Scope & Architectural Boundaries

### 1.1 Phase 1 (Immediate Launch Scope)

* Redesigned `[ems-volunteer-portal]` front-end experience scoped inside `.ems-volunteer-root` and wrapped in PHP `Shortcode_Boundary` and React `<ModuleErrorBoundary/>`.
* Dual-pathway intake supporting expedition weekends, non-event/support roles, or both in a single submission without forcing non-event helpers through a long list of expeditions.
* Scottish Scouts compliance questions: **Adult Role** (`Yes` / `No`), conditional required **Scouts Membership Number** (when Adult Role = `Yes`), conditional **Scouts PVG** (shown *only* when Adult Role = `No`, with no informational banner about adult roles needing PVG), and multi-select **Scouts Permits, Qualifications & Operational Licences** (summer hillwalking/biking permits, Mountain Training / MTA qualifications, minibus licence, first aid, and `Other` with notes; winter and climbing permits excluded).
* Doodle-poll style availability matrix for upcoming **Training**, **Practice**, and **Qualifier** expeditions with filters, `Yes` / `No` / `If Needed` states, bulk actions scoped strictly to visible events, and a `Full` vs. `Partial` toggle (where `Partial` reveals a simple notes box for non-overnight / partial attendance and clears notes on save if changed to `No`).
* Returning self-service view inside `[ems-volunteer-portal]` supporting optional sign-in up front or returning via a signed magic link (strictly rejecting tampered tokens, treating mismatched emails as separate users, and prompting to create an account if none exists for that email or sign in if one does), allowing volunteers to update their availability and see details of the events they indicated availability for.
* Confirmation emails routed via `Event_Bus` and `NotificationsModule` (`TemplateRecipientResolver` and `ems_notification_logs`) to both the volunteer (attaching a `.ics` file for `Yes` / `If Needed` events only, omitting `.ics` when there are none, and omitting events changed to `No`) and a configurable expedition admin mailbox (defaulting to `expeditions@sesscouts.org.uk`).



### 1.2 Phase 2 (Deferred Operational Scope)

* Reviewing and refining administrative volunteer assignment workflows on `EMS -> Volunteers`, confirmed assignment state vs. availability state in the volunteer's portal view, and event-assignment confirmation emails. Existing expedition metadata (`_ems_volunteer_requirements`, `_ems_lic_user_id`, `_ems_lic_volunteer_id`) remains untouched during Phase 1.



### 1.3 System-of-Record & Architectural Guardrails

* The **Scouts Membership System** remains the authoritative master for adult Scout membership, PVG vetting, and Scouts Association online training; EMS stores operational/reference attributes only.


* All work must sit cleanly inside the existing `ems-plugin` modular architecture (`Module_Registry`, `Feature_Flags`, `Table_Installer`, `Backup_Manager`, `Event_Bus`, `NotificationsModule`, `Access_Control_Guard`, `RouteCardAccessPolicy`) with zero architectural drift and zero direct `wp_mail()` calls in controllers.
* When the `volunteers` feature flag is disabled, `[ems-volunteer-portal]` renders a clear message stating that volunteer sign-up/portal is currently unavailable, and volunteer REST endpoints reject requests cleanly with a disabled/unavailable status.

---

## 2. Data Model & Schema Extensions

### 2.1 Additive Columns on `{$wpdb->prefix}ems_volunteers`

Added via `Table_Installer.php` (`dbDelta()`) and registered with `Backup_Manager` (`BackupContributorInterface`) while retaining existing columns (`dbs_number`, `user_id`, etc.) for backward compatibility:

* `holds_adult_role` (`TINYINT(1) NULL`): `1` = Yes, `0` = No.
* `scouts_membership_number` (`VARCHAR(64) NULL`): Required when `holds_adult_role = 1`; optional when `holds_adult_role = 0`.
* `holds_scouts_pvg` (`VARCHAR(24) NULL`): Populated only when `holds_adult_role = 0` (`yes` | `no` | `in_progress`); stored as `NULL` when `holds_adult_role = 1`.
* `permits_qualifications_json` (`TEXT NULL`): JSON object or array storing selected permit/qualification slugs and optional `other_details` text when `other` is selected.
* `non_event_roles_json` (`TEXT NULL`): JSON array of selected non-event role slugs from the configurable role registry.
* `updated_at` (`DATETIME NULL`): Timestamp of the most recent submission or self-service update.

### 2.2 Availability Fields on `{$wpdb->prefix}ems_volunteer_availability`

Links a volunteer to an upcoming expedition CPT post (`training`, `practice`, `qualifier`):

* `availability_status` (`VARCHAR(24) NOT NULL DEFAULT 'yes'`): `yes` | `no` | `if_needed`.
* `attendance_scope` (`VARCHAR(16) NOT NULL DEFAULT 'full'`): `full` | `partial`.
* `partial_notes` (`TEXT NULL`) / `partial_details_json` (`TEXT NULL`): Populated only when `attendance_scope = 'partial'` and `availability_status` is `yes` or `if_needed` (capturing non-overnight / partial attendance notes). Automatically cleared/reset when saved as `no` or switched back to `full`.

### 2.3 Configurable Non-Event Roles Registry (`wp_options`)

Stored in `ems_volunteer_non_event_roles` and manageable under `EMS -> Volunteers` or `EMS -> Settings & System`:

* `slug` (string, unique identifier)
* `label` (string, display name)
* `description` (string, concise summary)
* `info_url` (string, website URL rendered as `"Read role description ↗"` opening in a new tab)
* `enabled` (boolean)

### 2.4 Canonical Permits, Qualifications & Licences List

Used consistently across UI validation, REST schema validation, and stored records (excluding winter hillwalking/biking permits and climbing permits):

* **Scouts Hillwalking Permits (Summer):**
* `hillwalking_t1_summer_leadership` — Hillwalking — Terrain 1 (Summer) — Leadership
* `hillwalking_t1_summer_supervisory` — Hillwalking — Terrain 1 (Summer) — Supervisory
* `hillwalking_t2_summer_leadership` — Hillwalking — Terrain 2 (Summer) — Leadership
* `hillwalking_t2_summer_supervisory` — Hillwalking — Terrain 2 (Summer) — Supervisory
* `hillwalking_summer_restricted` — Hillwalking — Summer (Restricted / Other)


* **Scouts Biking Permits (Summer / Off-Road Cycling):**
* `biking_e1_summer_leadership` — Biking (Summer) — Environment 1 — Leadership
* `biking_e1_summer_supervisory` — Biking (Summer) — Environment 1 — Supervisory
* `biking_e2_summer_leadership` — Biking (Summer) — Environment 2 — Leadership
* `biking_e2_summer_supervisory` — Biking (Summer) — Environment 2 — Supervisory
* `biking_summer_restricted` — Biking — Summer (Restricted / Other)


* **Mountain Training / MTA Qualifications:**
* `mta_lowland_leader` — Mountain Training — Lowland Leader (LL)
* `mta_hill_moorland_leader` — Mountain Training — Hill and Moorland Leader (HML)
* `mta_mountain_leader_summer` — Mountain Training — Mountain Leader (ML) Summer
* `mta_mountain_leader_winter` — Mountain Training — Mountain Leader (ML) Winter
* `mta_other` — Mountain Training — Other Qualification


* **Minibus Licence, First Aid & Other:**
* `minibus_licence` — Minibus Licence / Driver Status
* `first_aid` — First Aid Qualification
* `other` — Other (with free-text specification field)



---

## 3. Front-End UX Specification (`[ems-volunteer-portal]`)

### 3.1 Dual-Pathway Entry & Optional Upfront Login Prompt

* Displays a non-blocking prompt at the top allowing returning users to sign in if they already have an account, while keeping initial submission friction-free without requiring login.
* Presents three clear pathways so non-event helpers are not put off by expedition weekends:
1. **Expedition Weekends:** Shows the Doodle-style expedition availability matrix (plus optional non-event roles selection).
2. **Non-Event / Support Roles Only:** Skips the expedition matrix and goes straight to non-event roles (with `"Read role description ↗"` links), contact details, and compliance fields.
3. **Both:** Combines non-event roles and expedition availability into one submission, one volunteer record, and one confirmation email.



### 3.2 Scottish Scouts Compliance & Conditional Fields

* Contact fields: Name, email address (normalised case-insensitively for lookup/matching), and optional phone number.
* `"Do you currently hold an adult role in Scouts?"` (`Yes` / `No`).
* **Scouts Membership Number:** Required when `Adult Role = Yes`; optional when `Adult Role = No`.
* **Scouts PVG Question:** Rendered **only** when `Adult Role = No` (`Yes` / `No` / `In progress`). Hidden completely when `Adult Role = Yes`, with no informational message about adult roles requiring PVG.
* **Permits, Qualifications & Licences:** Multi-select checkboxes from Section 2.4, with a text input revealed when `Other` is selected.

### 3.3 Doodle-Style Expedition Availability Matrix

* Excludes past expeditions (evaluated against site timezone) and filters by **Stage** (`Training`, `Practice`, `Qualifier`), **Transport Mode**, and **Award Level**.
* Each row shows expedition details (code/title, stage, level, transport mode, dates, location) and a three-state toggle (`Yes` | `No` | `If Needed`), plus a bulk `"Mark remaining visible as No"` helper that acts **only** on currently visible/filtered events.
* When `Yes` or `If Needed` is selected, a `Full` / `Partial` toggle appears (defaulting to `Full`). Selecting `Partial` reveals a single notes box (e.g., no overnight or partial day/time note). Switching an event to `No` clears any partial notes on save.

---

## 4. Identity, Returning Access & Security Boundaries

* **Magic-Link Return & Account Prompt:** Returning via a signed magic link loads the volunteer's record and availability for updating. Tampered, malformed, or invalid tokens are rejected outright. If the user's login email does not match the volunteer record's email, they are treated as distinct users unless authenticating via that flow. If no account is associated with the volunteer's email, the returning view prompts them to create one (or sign in if an account already exists).
* **Updates & Event Details View:** Volunteers can revisit and update their availability and details as events or circumstances change, and view details of the events they have marked as available for (with confirmed assignment refinements deferred to Phase 2).


* **Access Control & Isolation:** `Access_Control_Guard` routes `ems_volunteer` logins without an explicit `redirect_to` to `[ems-volunteer-portal]`. `RouteCardAccessPolicy` continues to block general volunteers from route-card access unless explicitly authorised as an Admin or assigned LiC.

---

## 5. Confirmation Emails, `.ics` Attachments & Admin Mailbox

All notifications route through `Event_Bus` (`ems.volunteer.signup_submitted` and `ems.volunteer.signup_updated`) into `NotificationsModule` (`TemplateRecipientResolver` and `ems_notification_logs`):

1. **Volunteer Confirmation Email:** Sent to the volunteer's email summarising their compliance answers, selected non-event roles, selected expedition availability (`Yes` and `If Needed`, including `Partial` notes), and link back to `[ems-volunteer-portal]`.
* **`.ics` Attachment Rules:** Attach a `.ics` calendar file containing **only** expeditions marked `Yes` or `If Needed` (marked tentative/availability-registered). If there are **no** `Yes` or `If Needed` expeditions (e.g., Pathway B only or all `No`), **do not** attach an empty `.ics` file. When an event changes to `No` on a subsequent update, omit that event from the new `.ics` file so the volunteer can remove it from their calendar if desired.


2. **Expedition Admin Mailbox Copy:** Sent to the configured expedition admin email address (defaulting to `expeditions@sesscouts.org.uk`) summarising the new or updated sign-up, adult role / membership # / PVG / permit selections, non-event roles, and availability choices.



---

## 6. Implementation Sequence & Verification Test Plan

### 6.1 Implementation Steps

1. **Inspect Existing Codebase (`plugins/ems-plugin`):** Check `Table_Installer.php`, `VolunteersModule.php`, `Volunteer_Controller.php`, `NotificationsModule.php`, `Access_Control_Guard.php`, `Feature_Flags.php`, and `Backup_Manager.php` before editing.
2. **Schema, Options & Guardrails:** Add additive columns/fields in `Table_Installer.php`, register backup/option defaults (`ems_volunteer_non_event_roles`, admin mailbox default `expeditions@sesscouts.org.uk`), enforce `volunteers` feature-flag checks, and update `Access_Control_Guard` redirect handling.
3. **REST Controller & `Event_Bus` Events:** Implement dual-pathway validation, conditional adult-role/membership/PVG/permit rules, returning lookup/update endpoints, strict token validation, and `ems.volunteer.signup_submitted` / `ems.volunteer.signup_updated` emission.
4. **Notifications & `.ics` Generator:** Add volunteer and admin notification templates in `NotificationsModule`, build the `.ics` generator (handling `Yes`/`If Needed` inclusion, `No` omission, and skipping `.ics` when empty), and log dispatches via `TemplateRecipientResolver` and `ems_notification_logs`.
5. **Doodle-Style React UI (`[ems-volunteer-portal]`):** Build the dual-pathway intake, conditional compliance form, filterable `Training` / `Practice` / `Qualifier` matrix with `Yes`/`No`/`If Needed` and `Full`/`Partial` notes, and returning update + event-details view inside `.ems-volunteer-root` with `<ModuleErrorBoundary/>`.

### 6.2 Required Test Cases

* **Feature Flag Off:** With `volunteers` disabled, `[ems-volunteer-portal]` renders the unavailable message and volunteer REST endpoints reject cleanly.
* **Conditional Compliance & Permits:** `Adult Role = Yes` requires membership number and hides the PVG field (with no adult-PVG info banner); `Adult Role = No` shows the PVG field; `Other` permit/qualification captures notes; winter/climbing permits are not present.
* **Dual Pathway & Matrix Filtering:** Pathway B skips expeditions while retaining compliance fields and non-event role links; past expeditions are hidden; bulk `"Mark remaining visible as No"` affects only visible rows; changing an event to `No` clears partial notes on save.
* **Magic Link & Account Prompt:** Valid magic link loads saved state for updating; tampered tokens are rejected; mismatched emails do not merge records; prompt offers account creation or sign-in appropriately.
* **Notifications & `.ics` Behaviour:** Both volunteer and admin mailbox receive notifications via `NotificationsModule`; `.ics` includes only `Yes`/`If Needed` events, omits events changed to `No`, and is omitted completely when no `Yes`/`If Needed` expeditions exist.