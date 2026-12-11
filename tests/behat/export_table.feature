@tool @tool_configascode @javascript
Feature: Choose the settings of an exported policy one by one or in batches
  In order to deploy a site's configuration as code
  As an administrator
  I need to mark settings initial or forced and preview both files

  Scenario: Mark one setting initial and a batch forced, then preview both files
    Given I log in as "admin"
    And I navigate to "Plugins > Admin tools > Configuration as Code > Export a policy" in site administration
    And I set the field "Environment" to "qa"
    And I press "Choose settings"
    And I should see "In the export"
    And I click on "All settings" "button"
    And I set the field "Search settings" to "moodle/enablebadges"
    And I click on "Initial" "text" in the "moodle/enablebadges" "table_row"
    And I set the field "Search settings" to "moodle/enablecompletion"
    And "Mark as forced" "button" should not be visible
    And I click on "[data-action='selectall']" "css_element"
    And I press "Mark as forced"
    And I should see "1 marked forced."
    And I should see "1 initial, 1 forced"
    When I press "Preview the files"
    Then I should see "qa.initial.php"
    And I should see "qa.php"
    And I should see "$defaults['moodle']['enablebadges'] = 1;"
    And I should see "$CFG->enablecompletion = 1;"
    And I should see "Once per site, in local/defaults.php"
