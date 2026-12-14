# Read a setting that is not UTF-8 as a value of the grammar.
s~\n            is_string\(\$value\) && !mb_check_encoding\(\$value, 'UTF-8'\) => self::UNREAD_CONFIG,~~;
