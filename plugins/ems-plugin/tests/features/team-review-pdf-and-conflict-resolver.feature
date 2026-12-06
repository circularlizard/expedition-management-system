Feature: Team Planner Matched-View PDF Review Report and Date-Conflict Swap Suggester
  As an expedition coordinator
  I want to export a matched-view PDF review report of teams (including alternate available dates and proposed date-conflict solutions)
  And resolve date conflicts directly in the Team Builder UI using the same proposed moves and swaps
  So that reviewers can evaluate team allocations easily and coordinators can fix conflicts consistently

  Background:
    Given the Expedition Management System plugin is active
    And an administrator with manage_options capability is authenticated

  Scenario: Pairing Practice and Qualifier teams in Matched View order
    Given a Silver Hillwalking Practice team "H-SP1-1" with 5 explorers
    And a Silver Hillwalking Qualifier team "H-SQ1-1" sharing 4 of those explorers plus 1 split-date explorer
    And an unpaired Qualifier team "H-SQ2-1" with 4 explorers
    When the matched-view report data is generated for level "silver" and transport "hillwalking"
    Then "H-SP1-1" is paired side-by-side with "H-SQ1-1"
    And the pair indicates 2 split-date member differences
    And "H-SQ2-1" is listed under unpaired qualifier teams

  Scenario: Listing alternate available dates and flagging unavailable placements
    Given explorer "Alice Smith" is assigned to Practice team "H-SP1-1" on event "H-SP1"
    And "Alice Smith" listed available Practice events "H-SP1", "H-SP2", and "H-SP3"
    And explorer "Ben Jones" is assigned to Practice team "H-SP1-1" on event "H-SP1"
    And "Ben Jones" listed available Practice events "H-SP2" only
    When the matched-view report data is generated for level "silver" and transport "hillwalking"
    Then "Alice Smith" shows alternate Practice dates "H-SP2" and "H-SP3"
    And "Ben Jones" is flagged as unavailable for "H-SP1" with alternate Practice date "H-SP2"

  Scenario: Redacting sensitive ASN text and personal emails in the PDF report
    Given explorer "Charlie Reid" has ASN notes "Severe nut allergy and EpiPen" with asn_validated equal to 1
    And "Charlie Reid" has explorer_email "charlie@example.com" and parent_email "parent@example.com"
    When the matched-view PDF HTML is generated for level "silver" and transport "hillwalking"
    Then the HTML includes the status flag "ASN: Validated"
    And the HTML does not contain "Severe nut allergy"
    And the HTML does not contain "charlie@example.com"
    And the HTML does not contain "parent@example.com"

  Scenario: Including the Unallocated Explorers appendix and Reviewer Comments box
    Given explorer "Dana Kerr" signed up for Silver Hillwalking with Practice dates "H-SP1, H-SP2" and is not assigned to any team
    When the matched-view PDF HTML is generated for level "silver" and transport "hillwalking"
    Then the HTML includes an "Unallocated Explorers" appendix containing "Dana Kerr"
    And each matched team pair includes a "Reviewer Comments / Notes" box
    And the Dompdf generator outputs valid PDF bytes starting with "%PDF-"

  Scenario: Proposing a Direct Move for an explorer unavailable on their assigned date
    Given Practice team "H-SP1-1" (event "H-SP1") has 5 members including "Ben Jones" who is only available on "H-SP2"
    And Practice team "H-SP2-1" (event "H-SP2") has 5 members
    When date-conflict solutions are analyzed for level "silver" and transport "hillwalking"
    Then "Ben Jones" is reported with conflict type "unavailable"
    And the top proposed solution is a "move" from "H-SP1-1" to "H-SP2-1"
    And the proposal notes that both teams remain within 4-7 members

  Scenario: Proposing a 1-for-1 Swap when the target team is full at 7 members
    Given Practice team "H-SP1-1" (event "H-SP1") has 4 members including "Ben Jones" who is only available on "H-SP2"
    And Practice team "H-SP2-1" (event "H-SP2") has 7 members including "Eve Scott" who is available on "H-SP1" and "H-SP2"
    When date-conflict solutions are analyzed for level "silver" and transport "hillwalking"
    Then a "swap" solution is proposed between "Ben Jones" on "H-SP1-1" and "Eve Scott" on "H-SP2-1"
    And the swap preserves team sizes 4/7 and 7/7

  Scenario: Never proposing a move or swap that violates an avoid preference edge
    Given Practice team "H-SP1-1" has "Ben Jones" who is unavailable on "H-SP1" and available on "H-SP2"
    And Practice team "H-SP2-1" has "Frank Hill"
    And there is an active "avoid" preference edge between "Ben Jones" and "Frank Hill"
    When date-conflict solutions are analyzed for level "silver" and transport "hillwalking"
    Then no move or swap placing "Ben Jones" onto "H-SP2-1" is proposed

  Scenario: Atomically swapping two team members via REST API
    Given "Ben Jones" (notification_status "notified") is on team 101
    And "Eve Scott" (notification_status "draft") is on team 102
    When an administrator sends POST "/wp-json/ems/v1/teams/swap-members" for those two members
    Then the response status is 200 with "swapped" equal to true
    And "Ben Jones" is moved to team 102 with notification_status "re_notify_needed"
    And "Eve Scott" is moved to team 101 with notification_status "draft"

  Scenario: Enforcing administrator permissions on report and conflict endpoints
    Given a user without manage_options capability
    When the user requests GET "/wp-json/ems/v1/teams-builder/report-pdf"
    Then access is denied
    When the user requests GET "/wp-json/ems/v1/teams-builder/conflict-solutions"
    Then access is denied
    When the user sends POST "/wp-json/ems/v1/teams/swap-members"
    Then access is denied

  Scenario: Exporting the Review PDF and applying a conflict resolution from the Team Builder UI
    Given the administrator is viewing the Teams tab for Silver Hillwalking
    When the administrator clicks "Export Review PDF"
    Then a GET request is sent to "/wp-json/ems/v1/teams-builder/report-pdf" with the active level and transport
    When the administrator clicks "Resolve Conflicts" and clicks "Apply Swap" on a proposed solution
    Then a POST request is sent to "/wp-json/ems/v1/teams/swap-members"
    And the Team Builder board refreshes automatically
