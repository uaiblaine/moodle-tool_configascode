# Call a reordered multiple choice changed.
s~\!initial_value\:\:same\(\$this\-\>setting\(\$row\[\'plugin\'\]\, \$row\[\'name\'\]\)\, \(string\)\$row\[\'value\'\]\, \(string\)\$filevalue\)~(string)\$row['value'] !== (string)\$filevalue~s;
