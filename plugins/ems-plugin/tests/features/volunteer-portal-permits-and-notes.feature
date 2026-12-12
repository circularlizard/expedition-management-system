Feature: Volunteer Portal Permits List and Always-Visible Notes

  Scenario: Volunteer portal displays the updated permits and qualifications list without generic "Other" checkboxes
    Given a volunteer opens the Volunteer Portal compliance and permits section
    Then the "Minibus Licence, First Aid & Other" group displays:
      | slug                  | label                         |
      | minibus_licence       | Minibus Licence / Driver Status |
      | scouts_first_response | Scouts First Response         |
      | scouts_full_first_aid | Scouts Full First Aid         |
      | first_aid             | Other First Aid Qualification |
      | dofe_assessor         | DofE Assessor                 |
    And the generic "Other" and "Other Qualification" checkboxes are not shown
    And "hillwalking_summer_restricted" and "biking_summer_restricted" are labeled "Restricted Permit"

  Scenario: Additional permit and qualification notes field is always visible without clicking a checkbox
    Given a volunteer opens the Volunteer Portal compliance and permits section
    And no permit or qualification checkboxes are selected
    Then the "Additional Permit / Qualification Notes (Optional)" input field is visible

  Scenario: Submitting notes saves other_details regardless of which checkboxes are selected
    Given a volunteer selects "Scouts First Response" and "Other First Aid Qualification"
    And enters "REC Outdoor First Aid 16hr, expires Oct 2027" in "Additional Permit / Qualification Notes (Optional)"
    When the volunteer submits the form to "/wp-json/ems/v1/volunteers/signup"
    Then the saved volunteer record stores both slugs and "other_details" as "REC Outdoor First Aid 16hr, expires Oct 2027"
    And reloading the portal profile pre-fills "permitsOtherDetails" with that text

  Scenario: Submitting notes with no checkboxes selected still saves other_details
    Given a volunteer selects no permit checkboxes
    And enters "Bronze/Silver DofE Supervisor trained" in "Additional Permit / Qualification Notes (Optional)"
    When the volunteer submits the form to "/wp-json/ems/v1/volunteers/signup"
    Then the saved volunteer record stores empty slugs and "other_details" as "Bronze/Silver DofE Supervisor trained"
    And the notification summary includes the notes text
