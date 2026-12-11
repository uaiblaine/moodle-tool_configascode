# Ignore Keep this: always write the source's value.
s~\$usefile \= \$marked\[\$key\]\[\x27keep\x27\] \|\| \!\$row\[\x27insource\x27\]\;~\$usefile = !\$row[\x27insource\x27];~s;
