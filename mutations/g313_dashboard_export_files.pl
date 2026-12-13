# A block holding files of its own is exported without them.
s~            \$name !== \x27html\x27 && self::has_files\(\$row\[\x27id\x27\]\) => self::REASON_FILES,\n~~;
