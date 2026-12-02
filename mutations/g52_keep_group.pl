# Give the replacement the process group instead of the replaced policy's.
s~if \(\!static\:\:change_group\(\$temporary\, \$stat\[\x27gid\x27\]\)\) \{~if (false) {~s;
