Feature: Generalised Leader Dashboard Access Scope and Read-Only Teams Tab
  As a unit DofE leader or an explicitly authorised all-units leader
  I want to access the Leader Dashboard via my primary or secondary unit email or an all-units grant
  And view my unit's allocated expedition teams with cross-unit teammates safely redacted
  So that I can check team placements and email feedback without exposing other units' sensitive data

  Background:
    Given the Expedition Management System plugin is active

  Scenario: Primary and secondary unit emails both grant access to that unit
    Given unit "PE-Wildfire" (unit_id 1001) has primary leader_email "lead@wildfire.org"
    And unit "PE-Wildfire" has secondary_leader_emails "assistant1@wildfire.org, assistant2@wildfire.org"
    When leader access scope is resolved for "lead@wildfire.org"
    Then the scope includes unit_id 1001 and unit_name "PE-Wildfire"
    When leader access scope is resolved for "assistant2@wildfire.org"
    Then the scope includes unit_id 1001 and unit_name "PE-Wildfire"
    And "ems_units.leader_email" remains strictly "lead@wildfire.org" for notifications

  Scenario: Custom unit with null unit_id is matched by unit_name
    Given custom unit "Custom-ESU" has unit_id null and leader_email "custom@esu.org"
    When leader access scope is resolved for "custom@esu.org"
    Then the scope includes unit_name "Custom-ESU"
    And signups for "Custom-ESU" are visible to that leader

  Scenario: All-Units leader sees all units without being added to every unit row
    Given "regional@scouts.org" is listed in option "ems_leader_all_units_emails"
    When leader access scope is resolved for "regional@scouts.org"
    Then "is_all" is true
    And all units and teams are visible to that leader

  Scenario: Cross-unit teammates on a shared team are redacted to Name and Unit only
    Given leader "lead@wildfire.org" has scope limited to unit "PE-Wildfire"
    And team "H-SP2-2" contains "Kara Lear" ("PE-Wildfire") and "Dylan Ballantyne" ("BR-SMESU")
    And option "ems_leader_teams_visibility" is set to "review"
    When "lead@wildfire.org" requests GET "/wp-json/ems/v1/leader-dashboard/teams"
    Then team "H-SP2-2" is returned
    And "Kara Lear" includes in-scope details (alternate dates, FA, split/unavailable flags)
    And "Dylan Ballantyne" includes only "explorer_name", "unit_name", "membership", and "is_own_scope" equal to false
    And "Dylan Ballantyne" does not include "practice_alt_codes", "has_valid_first_aid", "has_asn", or "wishlist"

  Scenario: Visibility gate controls when non-admin leaders see teams
    Given leader "lead@wildfire.org" has scope limited to unit "PE-Wildfire"
    And option "ems_leader_teams_visibility" is set to "hidden"
    When "lead@wildfire.org" requests GET "/wp-json/ems/v1/leader-dashboard/teams"
    Then the response returns "visibility" equal to "hidden" and empty "paired_rows"
    When option "ems_leader_teams_visibility" is set to "confirmed"
    And team "H-SP1-1" has only "draft" members while team "H-SP2-1" has "notified" members
    Then only "H-SP2-1" is returned

  Scenario: Graceful degradation when expeditions module feature flag is disabled
    Given the "expeditions" feature flag is disabled
    When an authorised leader requests GET "/wp-json/ems/v1/leader-dashboard/teams"
    Then the response status is 200 with "visibility" equal to "unavailable" and empty "paired_rows"
