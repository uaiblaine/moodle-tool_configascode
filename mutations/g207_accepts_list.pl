# Store part of a multiple choice.
s~return \$items \=\=\= \[\] \|\| array_diff_key\(array_flip\(\$items\)\, self\:\:choices\(\$setting\)\) \=\=\= \[\]\;~return true;~s;
