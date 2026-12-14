# Read on after a throw at the top of a file, as if core's include went on.
s~\[T_RETURN, T_GOTO, T_THROW\]~[T_RETURN, T_GOTO]~;
