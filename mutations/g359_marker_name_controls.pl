# Strip only C0 controls from a marker's name, keeping C1 controls and text direction marks.
s~\$name = preg_replace\('/\[\\p\{Cc\}\\p\{Cf\}\\\[\\\]\]\+/u', '', \$name\) \?\? '';~\$name = preg_replace('/[\\x00-\\x1f\\x7f\\[\\]]+/u', '', \$name) ?? '';~;
