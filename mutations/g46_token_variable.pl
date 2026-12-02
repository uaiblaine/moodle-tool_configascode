# Accept any variable in a generated policy.
s~\$id === T_VARIABLE => in_array\(\$text\, self\:\:ALLOWED_VARIABLES\, true\)\,~\$id === T_VARIABLE => true,~s;
