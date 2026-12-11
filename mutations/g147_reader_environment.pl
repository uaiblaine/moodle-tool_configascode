# Read whatever file the normalised name of an invalid environment gives (default.php).
s~if \(\!policy_export\:\:is_valid_environment\(\$environment\)\) \{~if (false) {~s;
