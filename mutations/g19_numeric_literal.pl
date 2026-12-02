# Write numeric strings bare: '010' becomes octal 8 and '08' a parse error (S5).
s~        if \(preg_match\(\'\/\^\(0\|\-\?\[1\-9\]\[0\-9\]\{0\,17\}\)\$\/\'\, \$value\) \=\=\= 1\) \{\n            return var_export\(\(int\)\$value\, true\)\;~        if (is_numeric(\$value)) {\n            return \$value;~s;
