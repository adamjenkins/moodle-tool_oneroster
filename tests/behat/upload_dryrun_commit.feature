@tool @tool_oneroster @javascript @_file_upload
Feature: Import a OneRoster roster in two steps
  In order to keep classes in step with the school administration system
  As a site administrator
  I need to check a roster package before importing it

  Background:
    Given I log in as "admin"
    And I navigate to "Users > OneRoster roster import > Import roster (OneRoster)" in site administration

  Scenario: A valid package is checked, nothing changes, then it is imported
    When I upload "admin/tool/oneroster/tests/fixtures/valid/RO_20260401_B113210000014.zip" file to "Roster package (ZIP)" filemanager
    And I press "Check the package"
    Then I should see "Review the roster import"
    And I should see "Checked (not imported yet)"
    And I should see "This was a check only"
    And I should see "RO_20260401_B113210000014.zip"
    And I should not see "[["
    And I am on site homepage
    And I should not see "2026年度 5年1組"
    And I navigate to "Users > OneRoster roster import > Import history" in site administration
    And I click on "View" "link"
    And I should see "Checked (not imported yet)"

  Scenario: Committing the checked package creates the classes
    When I upload "admin/tool/oneroster/tests/fixtures/valid/RO_20260401_B113210000014.zip" file to "Roster package (ZIP)" filemanager
    And I press "Check the package"
    And I press "Import now"
    Then I should see "The roster was imported."
    And I should see "Imported"
    And I should not see "[["
    And I am on "2026年度 5年1組" course homepage
    And I navigate to course participants
    And I should see "一花"
    And I should see "太郎"
