# Take the common list whatever the environment file sets.
s~\$source = self::has_list\(\$env, \$list\) \? \$env : \$common;~\$source = \$common;~;
