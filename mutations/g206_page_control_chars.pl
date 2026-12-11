# Print control characters to the terminal.
s~preg_replace\(\'\/\[\\p\{Cc\}\\p\{Cf\}\]\+\/u\'\, \' \'\, \$text\)~\$text~s;
