# Write core's per-plugin state for factors and log stores, 0 for every one of them.
s~\? \(int\)plugin_allowlist::is_enabled\(\$type, \$name\) :~? \$class::get_enabled_plugin(\$name) :~;
