# Collapse a review excerpt's spaces before it is made UTF-8.
s~\(string\)preg_replace\('/\\s\+/u', ' ', self::clean\(\$text\)\);~self::clean((string)preg_replace('/\\s+/u', ' ', \$text));~;
