# Let a line above the require stand where the common file's value cannot be read.
s~\(\!isset\(\$declared\[\$key\]\) \&\& \!isset\(\$unreadcommon\[\$key\]\)\)~!isset(\$declared[\$key])~s;
