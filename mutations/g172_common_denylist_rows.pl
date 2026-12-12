# List no row for a plugin only the common file disables.
s~ \+ \$files\[\x27common\x27\]\[\x27denylist\x27\] \+ \$files\[\x27envinitial\x27\]~ + \$files[\x27envinitial\x27]~s;
