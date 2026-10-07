@tool @tool_oneroster @javascript @_file_upload
Feature: Roster packages with problems are reported clearly
  In order to fix a roster before it changes the site
  As a site administrator
  I need to see which file and row is wrong

  Background:
    Given I log in as "admin"
    And I navigate to "Users > OneRoster roster import > Import roster (OneRoster)" in site administration

  Scenario: A delta package is rejected and cannot be imported
    When I upload "admin/tool/oneroster/tests/fixtures/delta-manifest/RO_20260401_B113210000014.zip" file to "Roster package (ZIP)" filemanager
    And I press "Check the package"
    Then I should see "Failed"
    And I should see "Only bulk packages are accepted"
    And I should see "The package cannot be imported"
    And "Import now" "button" should not exist

  Scenario: Row errors are listed by file and row, and the rest can still be imported
    When I upload "admin/tool/oneroster/tests/fixtures/duplicate-uuid/RO_20260401_B113210000014.zip" file to "Roster package (ZIP)" filemanager
    And I press "Check the package"
    Then I should see "The same userMasterIdentifier appears on more than one row"
    And I should see "users.csv"
    And "Import now" "button" should exist

  Scenario: Kana in hiragana is converted with a warning
    When I upload "admin/tool/oneroster/tests/fixtures/kana-hiragana/RO_20260401_B113210000014.zip" file to "Roster package (ZIP)" filemanager
    And I press "Check the package"
    Then I should see "was converted to full-width katakana"
