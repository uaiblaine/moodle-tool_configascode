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

  Scenario: Export the default Dashboard and My courses page block by block
    Given I log in as "admin"
    And I navigate to "Plugins > Admin tools > Configuration as Code > Export a policy" in site administration
    And I set the field "The default Dashboard and My courses page" to "1"
    And I set the field "Environment" to "qa"
    And I press "Choose blocks"
    And I should see "2. Blocks"
    And I should see "Timeline"
    And I should see "Leave out the page"
    When I press "Preview the file"
    Then I should see "qa.dashboard.php"
    And I should see "$dashboard['__default']"
    And I should see "Back to the blocks"

  Scenario: Changed or marked lists a setting and its flags together
    Given the following config values are set as admin:
      | backup_general_users_locked | 1 | backup |
      | backup_general_anonymize    | 1 | backup |
    And I log in as "admin"
    And I navigate to "Plugins > Admin tools > Configuration as Code > Export a policy" in site administration
    And I set the field "Environment" to "qa"
    And I press "Choose settings"
    When I set the field "Search settings" to "backup/backup_general_"
    # A changed flag brings its setting, left at core's default, into the list.
    Then "//tr[contains(@class, 'tool_configascode-row')]//code[text()='backup/backup_general_users']" "xpath_element" should exist
    And "//tr[contains(@class, 'tool_configascode-companion')]//code[text()='backup/backup_general_users_locked']" "xpath_element" should exist
    # A changed setting brings its flag, left at its default, set in under it.
    And "//tr[contains(@class, 'tool_configascode-row')]//code[text()='backup/backup_general_anonymize']" "xpath_element" should exist
    And "//tr[contains(@class, 'tool_configascode-companion')]//code[text()='backup/backup_general_anonymize_locked']" "xpath_element" should exist
    # Neither changed nor marked: a setting and its flag stay out of the list.
    And "//code[text()='backup/backup_general_histories']" "xpath_element" should not exist
    And "//code[text()='backup/backup_general_histories_locked']" "xpath_element" should not exist
