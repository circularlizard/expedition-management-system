Feature: Volunteer Portal Scoped URL Filtering and Event Exclusion

  Scenario: Scoped URL filters volunteer portal events and provides a reset control
    Given upcoming non-excluded expeditions exist with scope tags "pentland" and "lothian"
    When a volunteer opens "/volunteer-portal?scope=Pentland"
    Then only events matching the "pentland" scope are displayed
    And an active scope indicator shows "Filtered to: Pentland"
    And clicking "Show all events" clears the scope filter and displays all upcoming events

  Scenario: Scoped URL combines cleanly with Stage, Transport, and Award filters
    Given upcoming events include a "pentland" practice expedition and a "lothian" training weekend
    When the volunteer portal is filtered to "?scope=pentland"
    Then the Training section is hidden with no empty section clutter
    And the remaining sections are numbered sequentially

  Scenario: Excluded events do not appear on the volunteer portal
    Given an expedition has "_ems_exclude_from_volunteer_portal" set to "1"
    When the volunteer portal loads events from "/wp-json/ems/v1/volunteers/events" or "/volunteers/portal-state"
    Then the excluded expedition is omitted from the response
    And existing expeditions without the flag remain visible
