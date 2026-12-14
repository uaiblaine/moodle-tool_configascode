# A colon is admitted outside a ternary, so a named argument (intval(true: 1)) is.
s~if \(\$ternaries\[count\(\$ternaries\) - 1\] !== 1\) \{~if (false) {~;
