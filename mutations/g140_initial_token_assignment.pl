# Let an initial file assign to anything, the whole of \$defaults included.
s~\x27\=\x27 \=\> \$previous \=\=\= \x27\]\x27 \|\| \$previous \=\=\= self::INITIAL_DENYLIST_VARIABLE\,~\x27=\x27 => true,~s;
