# Read a double-quoted string with interpolation or escapes as its raw text.
s~if \(\$text\[0\] \=\=\= \x27\"\x27 \&\& strpbrk\(\$inner\, \x27\\\\\$\x27\) \=\=\= false\) \{~if (\$text[0] === \x27\"\x27) {~s;
