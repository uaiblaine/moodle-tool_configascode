# Synchronise every forced plugin value, not only what the policy declared (S1, S2).
s~foreach \(declared_policy\:\:get_plugin_settings\(\) as \$plugin \=\> \$settings\) \{~foreach ((\$GLOBALS['CFG']->forced_plugin_settings ?? []) as \$plugin => \$settings) {~s;
