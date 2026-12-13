# A text naming an uploaded file is refused only by the entry check, at the statement's line.
s~if \(is_string\(\$literal\[0\]\) && str_contains\(\$literal\[0\], self::PLUGINFILE\)\) \{~if (false) {~;
