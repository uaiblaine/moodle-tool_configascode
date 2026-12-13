# Return a found marker with the control characters its entities decode to.
s~private const CONTROL = '/\[\\p\{Cc\}\\p\{Cf\}\]\+/u';~private const CONTROL = '/(?!)/u';~;
