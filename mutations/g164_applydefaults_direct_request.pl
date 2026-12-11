# Run applydefaults.php when a request reaches it directly.
s~if \(\!isset\(\$CFG\) \|\| \!is_object\(\$CFG\) \|\| \!isset\(\$defaults\) \|\| \!is_array\(\$defaults\)\) \{~if (false) {~s;
