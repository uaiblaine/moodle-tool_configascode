# Read the default through get_defaultsetting(), which local/defaults.php overrides.
s~\$default \= \$setting\-\>defaultsetting\;~\$default = \$setting->get_defaultsetting();~s;
