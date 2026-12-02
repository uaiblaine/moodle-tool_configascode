# Every $CFG property counts as declared, whether the policy set it or config.php did.
s~if \(\!array_key_exists\(\$name\, \$before\) \|\| \$before\[\$name\] \!\=\= \$value\) \{~if (true) {~s;
