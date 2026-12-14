# Look for markers in a text that is not UTF-8 as it is.
s~\n        \$text = mb_convert_encoding\(\$text, 'UTF-8', 'UTF-8'\);~~;
