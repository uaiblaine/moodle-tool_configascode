# Run applypolicy.php when $CFG is set but is not an object (M1).
s~if \(\!isset\(\$CFG\) \|\| \!is_object\(\$CFG\)\) \{~if (!isset(\$CFG)) {~s;
