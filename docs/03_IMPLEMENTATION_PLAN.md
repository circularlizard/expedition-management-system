# Consolidated Implementation Plan & Production Rollout Runbook

**Current Plugin Release:** `ems-plugin` v1.0.56 (`EMS_DB_VERSION = '1.0.54'`, deployable at `dist/ems-plugin-1.0.56.zip`).  
**Production Readiness Assessment:** Sign-up ingestion & anomaly triage, automated/manual team formation, Place Offer dispatch & acceptance (`[ems-portal]` + `[ems-offer-confirm]`), zero-exposure cohort broadcasts, and OSM event pushback are **complete and ready for production rollout**. Route Card security/LiC review workflows and Volunteer PVG/DBS registry expansion remain deferred post-rollout.

> [!IMPORTANT]
> **Protected / Frozen Zone (Do Not Disrupt):**
> * `Fluent_Forms_Sync.php`, Form 6 & Form 7 submission/payment/OTP hooks, and `[ems_signup_banner]` (underscores only) behavior are strictly out of scope for refactoring.
> * Initial Form 6/7 sign-up confirmation emails are handled by Fluent Forms—do not duplicate them in EMS.
> * `signup_status` (`'submitted' | 'archived'`) remains untouched and independent of `kanban_stage`.

---

## Completed Work Summary
*(Full task checklists and archived design specs live in [IMPLEMENTATION_PLAN_COMPLETED_SLICES.md](archive/IMPLEMENTATION_PLAN_COMPLETED_SLICES.md), [04_AUTOMATED_TEAM_SOLVER_DESIGN.md](archive/04_AUTOMATED_TEAM_SOLVER_DESIGN.md), and [05_EMAIL_BROADCAST_AND_ADDRESSING_DESIGN.md](archive/05_EMAIL_BROADCAST_AND_ADDRESSING_DESIGN.md).)*

- **Slice 1A (`[DONE]`):** Admin UI consolidation (11 menus → 7 hubs with legacy redirects), `ems-portal.css` extraction, additive sign-up/notification schema, `ems_scout_ids` resolution, and server-side 8-anomaly detection + chasers.
- **Slice 1B (`[DONE]`):** Table-first sign-up processing workflow (`new`, `place_allocated`, `team_allocated`, etc.), inline `participant_place_allocated` pairing, bulk updates, `PATCH /ems/v1/signups/{id}/status` with `Event_Bus` events, and consolidated `UnitChaserView`.
- **Slice 2 (`[DONE]`):** Cross-stage Team formation (`ems_cohorts` / `ems_cohort_members`), `DeadlinePolicyService`, `offer_status` tracking, atomic portal `Accept / Query / Decline` with hard-cutoff enforcement, `Pushback_Sync_Manager` `accepted` filtering + override, and Networker `"Myself"` + children switcher.
- **Pre-Slice 3 (`[DONE]`):** `scout_id = 0` provisional team/event placement, centralised `SignupStatusTransitionService`, `Explorer360Drawer` integration in Team Builder, role-restricted offer responses, dismissable portal notices, and `ems_offer_query_email` + 1000-char query limit.
- **Slice 3 (`[DONE]`):** Modular CSS split (`tokens.css` + `admin/*` + `route-card/*`) and `DeadlineReminderCron` (`ems_daily_deadline_check`) with `place_offer_reminder`.
- **Slice 4 (`[DONE]`):** Retired OSM Patrols (`ems_unit_patrols`) and standardised on sign-up `unit_id` / `ems_units.short_code` mapping (`55ef474`).
- **Slice 7 (`[DONE]`):** Retired OSM Flexi-Records & Column Mapper (`ems_flexirecord_column_map`) while retaining OSM Event attendance pushback (`51d798d`).
- **Automated Team Solver (`[DONE]`):** Added `ems_teammate_preferences`, `WishlistMatcherService`, pure PHP `TeamSolverService` (`<practice_code>-<n>` draft teams), and two-step `AutoProposeTeamsModal.tsx` (`9359795`).
- **Outbound Comms, Addressing Policies & Signed Offer Links (`[DONE]`):** Added template `addressing_policy`, `TemplateRecipientResolver`, `BroadcastDispatchQueue`, `OfferActionTokenService`, `NotificationDispatcher`, `Send Broadcast` / `12-Month Dispatch Archive` / `Cron Rules` tabs in `ems-emails`, `[ems-offer-confirm]` shortcode, and under-18 read-only parity in `[ems-portal]` (`72d9640`, `337c9cf`).

---

## 1. Production Rollout & Live Verification Checklist (Pre-Deploy)

1. **[PENDING — Operational]** Export a full **Unified JSON Backup** (`EMS -> Settings -> Backups`) and database snapshot before deploying `ems-plugin-1.0.56.zip` to production.
2. **[PENDING — Operational]** Verify `Table_Installer` DB upgrade (`EMS_DB_VERSION = '1.0.54'`) creates/updates `wp_ems_teammate_preferences`, `wp_ems_email_templates.addressing_policy`, `wp_ems_notification_logs` batch columns, and `wp_ems_team_members.responded_via` / `responded_actor_role` cleanly without altering existing sign-up rows.
3. **[PENDING — Operational]** Live browser/staging smoke test covering:
   - `[ems_signup_banner]` on Elementor + Form 6/7 sign-up ingestion.
   - Sign-ups processing, anomaly chasers, and `Auto-Propose Teams` draft team generation.
   - Place Offer dispatch (`TeamEmailDispatchModal`), `[ems-offer-confirm]` signed email links, `[ems-portal]` `Accept / Query / Decline` + hard cutoff enforcement, and OSM event attendance pushback.
   - Ensure the `/expedition-offer/` WordPress page (auto-created with `[ems-offer-confirm]`) renders cleanly inside the production theme.

---

## 2. Workstream A — Route Card Security, Cutoff Enforcement, Policy Refactor & LiC / Unit Leader Views
*Goal: Close the Route Engine authorization gap, extract standalone authorization policy classes, enforce configurable route-card cutoffs, and launch `[ems-lic-dashboard]` + the Unit Leader `Unit Teams & Expeditions` tab.*

1. **[PARTIAL]** **Security & Bridge Wiring:** `EmsRouteBridgeAdapter` is implemented (`src/Integrations/RouteEngine/EmsRouteBridgeAdapter.php`) with unit tests (`EmsRouteBridgeAdapterTest.php`), and `dofe_route_cards` / `ems_notification_logs` are already registered in `Backup_Manager` via `RouteEngineModule` and `NotificationsModule`. **Remaining:**
   - Implement standalone policy classes planned in [01_TECHNICAL_ARCHITECTURE.md](01_TECHNICAL_ARCHITECTURE.md): `RouteCardAccessPolicy`, `TeamAccessPolicy`, and `UnitScopePolicy`.
   - Enforce `RouteCardAccessPolicy` across `ems-route/v1` endpoints in `Route_Card_Controller.php` (currently gated only on `is_user_logged_in() || edit_posts` and `manage_options` / `edit_others_posts`).
2. **[PENDING]** **Route Card Persistence & Revision Loop:**
   - Add `version`, `gpx_raw`, `latest_feedback`, and `feedback_history` columns to `dofe_route_cards` in `RouteEngine\Core\Table_Installer.php`.
   - Enforce the configured `route_card` hard cutoff (`DeadlinePolicyService::evaluate_cutoff('route_card', ...)`) on submission in `Route_Card_Controller.php`.
   - Wire `ems.route_card.submitted` and `ems.route_card.reviewed` `Event_Bus` notifications to the matching `Email_Template_Registry` templates (`route_card_submitted`, `route_card_reviewed`).
3. **[PENDING]** **Front-End Portals (`[ems-lic-dashboard]` & `[ems-leader-dashboard]`):**
   - Register and implement `[ems-lic-dashboard]` (OIDC + local WP accounts; note `Plugin.php` currently only checks `has_shortcode(..., 'ems-lic-dashboard')` for asset enqueuing).
   - Embed the shared team Route Planner into `[ems-portal]` if any gaps remain against team-scoped access.
   - Add a `Unit Teams & Expeditions` tab to `[ems-leader-dashboard]` backed by `UnitScopePolicy` PII redaction (reusing `TeamReadinessTable`).
4. **[PENDING]** **Verification:** Verify unauthorized users receive `403` on other teams' `ems-route/v1` endpoints, and verify LiC `Approve` / `Request Revisions` persists `feedback_history` and triggers `route_card_reviewed`.

---

## 3. Workstream B — Volunteer Management & PVG/DBS Registry (Needs Detailed Refinement)
> [!NOTE]
> **Refinement Required:** This workstream requires substantial functional, data-model, and compliance refinement before implementation begins.

1. **[PENDING]** Expand `Volunteers -> Volunteer & PVG/DBS Registry` (`VolunteersModule` / `resources/js/admin/volunteers/`) with PVG/DBS & Scout membership compliance fields and define the broader volunteer management, role assignment, and compliance tracking workflows.

---

## 4. Workstream C — Minor Technical Debt Cleanup
1. **[PENDING]** Remove unused legacy admin code noted in the Slice 1A archive: `src/Admin/Training_Report_Page.php` (and its reference in `Menu_Manager.php` / `Plugin.php`), plus dead `Admin_Page::register_explorers_menu()` and `Admin_Page::register_reference_menu()` methods.
