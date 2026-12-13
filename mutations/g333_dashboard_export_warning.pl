# Warn before the export only for blocks that cannot be exported, not for a Text block in it.
s~\$haswarning = \$cannot !== \[\] \|\| \$textblocks !== \[\];~\$haswarning = \$cannot !== [];~s;
