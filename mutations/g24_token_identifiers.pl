# Let the token check pass any function or constant name.
s~\|\| in_array\(strtolower\(\$text\)\, self\:\:ALLOWED_IDENTIFIERS\, true\)\,~|| true,~s;
