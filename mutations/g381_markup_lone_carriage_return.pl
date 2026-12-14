# Read reference definitions only after a line feed, not after a lone carriage return.
s~\$lines = str_replace\(\["\\r\\n", "\\r"\], "\\n", \$text\);~\$lines = \$text;~;
