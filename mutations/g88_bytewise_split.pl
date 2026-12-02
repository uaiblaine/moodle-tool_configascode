# Split the lists as UTF-8 and drop them on an invalid byte (M3).
s~\$lines \= preg_split\(\'\/\\r\\n\|\\r\|\\n\/\'\, \$value\)\;~\$lines = preg_split('/\\R/u', \$value) ?: [];~s;
