# Let a select ignore a value that is no choice.
s~return array_key_exists\(\$stored\, self\:\:choices\(\$setting\)\)\;~return true;~s;
