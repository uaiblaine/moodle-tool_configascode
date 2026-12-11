# Read Moodle's own guard in an initial file as a statement.
s~if \(\$joined \=\=\= self\:\:GUARD \|\| \(\$layer \=\=\= self\:\:LAYER_INITIAL \&\& in_array\(\$joined\, self\:\:MOODLE_GUARDS\, true\)\)\) \{(\s*)return\;~if (\$joined === self::GUARD) {$1return;~s;
