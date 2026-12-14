# Take every statement of a list as changing only that list.
s~(private static function changes_nothing\(array \$tokens\): bool \{\n)~${1}        return true;\n~;
