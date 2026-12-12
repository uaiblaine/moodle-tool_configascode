# Let an initial file use any variable.
s~\$id === T_VARIABLE => \$text === \x27\$defaults\x27 \|\| \$text === self::INITIAL_DENYLIST_VARIABLE,~\$id === T_VARIABLE => true,~;
