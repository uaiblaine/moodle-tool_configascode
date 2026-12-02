# Synchronise every core value config.php forces, not only what the policy declared (S1, S2).
s~foreach \(declared_policy\:\:get_core_settings\(\) as \$name \=\> \$value\) \{~foreach ((\$GLOBALS['CFG']->config_php_settings ?? []) as \$name => \$value) {~s;
