# Let a statement use the array it writes into.
s~in_array\(\$text, \[\x27\$defaults\x27, \x27\$GLOBALS\x27\], true\)~in_array(\$text, [\x27\$GLOBALS\x27], true)~s;
