Feature: Team Builder Usability, Explorer 360 Availability & Small-Team Weighting
  As an Expedition Coordinator
  I want to see explorer availability and preferred teammates without removing them from teams,
  move members directly between same-stage teams, keep paired stages selected across actions,
  and weight the solver against brittle 4-person teams.

  Scenario: Viewing explorer availability and preferred teammates in Explorer 360
    Given an explorer has an active expedition sign-up with practice dates "H-SP1, H-SP2", qualifier dates "H-SQ1", and preferred teammates "Ben Jones"
    When I open the Explorer 360 drawer for that explorer
    Then the "Teams & Training" tab displays practice availability "H-SP1" and "H-SP2"
    And the "Teams & Training" tab displays qualifier availability "H-SQ1"
    And the "Teams & Training" tab displays preferred teammates "Ben Jones"
    When I switch to the "Sign-ups" tab
    Then the expedition sign-up card displays practice availability, qualifier availability, and preferred teammates

  Scenario: Viewing explorer availability directly in Team Builder without removing from team
    Given explorer "Alice Smith" is assigned to practice team "H-SP1-1" and is available for "H-SP1" and "H-SP2"
    When I view the Team Builder
    Then the member row for "Alice Smith" in "H-SP1-1" displays her stage availability codes "H-SP1" and "H-SP2"
    And when "Hide already allocated" is unchecked in the Explorers Pool, her availability codes remain visible alongside her team assignment

  Scenario: Moving an explorer directly to another same-stage team
    Given explorer "Alice Smith" is in practice team "H-SP1-1" and available for "H-SP2"
    And practice team "H-SP2-1" exists for event "H-SP2"
    When I click Move on "Alice Smith" in "H-SP1-1"
    Then the inline move picker displays her Practice and Qualifier availability
    And "H-SP2-1" is listed as available for her
    When I select "H-SP2-1" and confirm Move
    Then the API moves "Alice Smith" atomically from "H-SP1-1" to "H-SP2-1"
    And if she was previously notified, her new membership is marked "re_notify_needed"

  Scenario: Pair linked stages stays checked across Team Builder actions
    Given I have enabled "Pair linked stages" in the Team Builder
    When I add, remove, or move a member and the board refreshes
    Then the Team Builder does not unmount
    And "Pair linked stages" remains checked

  Scenario: Team Solver weights against brittle 4-person teams without forbidding them
    Given 10 unlocked explorers with uniform availability
    When I generate a team proposal with default weights
    Then the solver proposes two teams of 5 members rather than a 6 and 4 split
    Given 14 unlocked explorers with uniform availability
    When I generate a team proposal with default weights
    Then the solver proposes two teams of 7 members rather than forcing a 4-person team
    Given 8 unlocked explorers with uniform availability
    When I generate a team proposal with default weights
    Then the solver still proposes two teams of 4 members because no larger valid split exists
