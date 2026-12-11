# Let a line above the require win over the common file.
s~if \(!in_array\(\$key, \$env\[\x27beforecommon\x27\], true\) \|\| \(!isset\(\$declared\[\$key\]\) && !isset\(\$unreadcommon\[\$key\]\)\)\) \{~if (true) {~s;
