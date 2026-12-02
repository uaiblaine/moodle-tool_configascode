# Write a declared core setting whose name config.php owns.
s~ \|\| \(\$plugin === null \&\& helper\:\:is_bootstrap_name\(\$name\)\)~~s;
