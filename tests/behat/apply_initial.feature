@tool @tool_configascode
Feature: Apply the initial settings of an environment to an installed site
  In order to give an installed site the values its initial files declare
  As an administrator
  I need a page that says what it would write, or why it cannot

  Scenario: A site without the policy bootstrap says why it cannot apply
    Given I log in as "admin"
    When I navigate to "Plugins > Admin tools > Configuration as Code > Apply initial settings" in site administration
    Then I should see "This node cannot apply the initial settings."
    And I should see "applypolicy.php is not included"
    And "Show what will happen" "button" should not exist

  Scenario: The Dashboard section has its own preview and says why this node cannot apply it
    Given I log in as "admin"
    When I navigate to "Plugins > Admin tools > Configuration as Code > Apply initial settings" in site administration
    Then I should see "Default Dashboard and My courses page"
    And I should see "This node cannot apply the default pages."
    And "Replace the default pages" "button" should not exist
