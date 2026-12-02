# Accept every token not named in the match, as the denylist did.
s~default \=\> in_array\(\$id\, self\:\:ALLOWED_TOKENS\, true\)\,~default => true,~s;
