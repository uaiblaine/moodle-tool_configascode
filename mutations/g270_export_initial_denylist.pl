# Write an initial plugin row to the forced denylist.
s~\$initialdenylist\[\$key\] = \$row\[\x27plugin\x27\];~\$denylist[\$key] = \$row[\x27plugin\x27];~;
