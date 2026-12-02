# Read only the constant lib/setup.php defines after the policy ran (B3.3).
s~\$behat \?\?\= self\:\:is_behat_site\(\)\;~\$behat ??= defined('BEHAT_SITE_RUNNING');~s;
