# Log the forced value get_config() returns as the old value (S8).
s~self\:\:value_for_log\(\$name\, \(string\)\$oldvalue\)\,~self::value_for_log(\$name, (string)get_config(\$plugin ?? 'core', \$name)),~s;
