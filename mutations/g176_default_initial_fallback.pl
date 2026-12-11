# Load default.initial.php whenever the environment has no initial file.
s~ && !is_file\(\$policydir \. \x27/\x27 \. \$environment \. \x27\.php\x27\)~~s;
