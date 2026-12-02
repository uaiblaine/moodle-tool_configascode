# Clean text that is not UTF-8 as if it were (B3.6).
s~if \(\!mb_check_encoding\(\$value\, \'UTF\-8\'\)\) \{~if (false) {~s;
