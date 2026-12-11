# Write the stored string where core reads an array.
s~\$initial\[\$key\] \= is_array\(\$form\) \? \[\'value\' \=\> \$form\] \+ \$setting \: \$setting\;~\$initial[\$key] = \$setting;~s;
