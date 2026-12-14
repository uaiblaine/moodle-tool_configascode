# Read a '(' as a grouping after any token but a few, as the earlier draft did.
s~return in_array\(\$id, self::GROUP_AFTER, true\);~return !in_array(\$id, [T_VARIABLE, T_CONSTANT_ENCAPSED_STRING, ')', ']', '}'], true);~;
