# A block that cannot be on the Dashboard is added to it.
s~if \(!blocks_name_allowed_in_format\(\$name, self::PAGETYPE\)\) \{~if (false) {~;
