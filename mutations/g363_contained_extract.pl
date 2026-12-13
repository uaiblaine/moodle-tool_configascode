# Judge a line that calls a function outside the pure ones contained.
s~                \|\| \(\$text === '\(' && !self::opens_a_pure_call_or_group\(\$tokens, \$index\)\)\n~~;
