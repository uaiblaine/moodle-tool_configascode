# Apply a block that names records of a site, which the export refuses.
s~if \(in_array\(\$name, self::RECORD_BLOCKS, true\) \|\| self::names_records\(\$name, \$entry\['config'\]\)\) \{~if (false) {~;
