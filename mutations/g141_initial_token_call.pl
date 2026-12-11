# Let a bracket open anywhere in an initial file.
s~\x27\(\x27 \=\> in_array\(\$previous\, \[\x27defined\x27\, T_EXIT\, T_REQUIRE\]\, true\)\,~\x27(\x27 => true,~s;
