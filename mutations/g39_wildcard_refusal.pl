# Accept auth_* and webservice_* (S7).
s~if \(\!isset\(\$plugintypes\[\$type\]\) \|\| in_array\(\$type\, self\:\:NO_WILDCARD_TYPES\, true\)\) \{~if (!isset(\$plugintypes[\$type])) {~s;
