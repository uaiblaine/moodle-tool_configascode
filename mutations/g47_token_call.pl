# Accept an opening bracket after any token, so a property can be called.
s~\&\& \(\$id \!== \x27\(\x27 \|\| in_array\(\$previous\, \[T_REQUIRE_ONCE\, \x27implode\x27\]\, true\)\)~~s;
