# Judge an array by its name alone.
s~\$judged \= is_array\(\$php\) \? implode\(\'\,\'\, array_merge\(array_keys\(\$php\)\, array_values\(\$php\)\)\)~\$judged = is_array(\$php) ? ''~s;
