# Compare an array default with nothing.
s~return is_array\(\$default\) \? initial_value\:\:to_stored\(\$setting\, \$default\) \: null\;~return null;~s;
