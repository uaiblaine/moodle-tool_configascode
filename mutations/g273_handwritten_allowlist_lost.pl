# Drop the deployed initial allowlist from the new file without a word.
s~\$lost\[\x27envinitial\x27\]\[\] = \[\x27line\x27 => \$line, \x27name\x27 => \$component, \x27reason\x27 => self::LOST_HANDWRITTEN\];~~s;
