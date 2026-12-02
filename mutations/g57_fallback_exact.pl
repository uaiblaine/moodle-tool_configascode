# Exempt any ENV that starts with default from the fallback.
s~return preg_match\(\x27/\^default\(\x5c\.\[a-z0-9_\x5c\-\]\+\)\?\$/\x27\, strtolower\(trim\(\$env\)\)\) \!== 1;~return !str_starts_with(strtolower(trim(\$env))\, \x27default\x27);~s;
