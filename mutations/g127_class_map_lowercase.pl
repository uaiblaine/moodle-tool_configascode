# Key the class map by the name as declared (R1.3).
s~\[strtolower\(\$plugin \. '/' \. \$setting->name\)\]~[\$plugin . '/' . \$setting->name]~s;
