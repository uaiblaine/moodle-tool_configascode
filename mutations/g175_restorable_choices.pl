# Restore a posted choice whatever kind its row accepts, refused rows included.
s~ \|\| !in_array\(\$choice\[\x27kind\x27\] \?\? null\, self::kinds\(\$row\)\, true\)~~s;
