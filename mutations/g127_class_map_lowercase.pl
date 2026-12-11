# Key the class map by the name as declared (R1.3).
s~\$key = strtolower\(\$plugin \. \x27/\x27 \. \$setting->name\);~\$key = \$plugin . \x27/\x27 . \$setting->name;~s;
