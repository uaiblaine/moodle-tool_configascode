# The renderer escapes quotes but not backslashes, so a text ending in one breaks out of its string.
s~return "\x27" \. str_replace\(.*?, \$text\) \. "\x27";~return "\x27" . str_replace("\x27", "\\\\\x27", \$text) . "\x27";~;
