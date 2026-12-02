# Give the replacement the default mode instead of the replaced policy's.
s~if \(\!\@chmod\(\$temporary\, \$stat\[\x27mode\x27\] \& 0777\)\) \{~if (false) {~s;
