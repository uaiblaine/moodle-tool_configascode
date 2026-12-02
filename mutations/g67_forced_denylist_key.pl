# Recognise a forced allowlist only, not a forced denylist (A1).
s~array_key_exists\(self\:\:ALLOWLIST_CONFIG_NAME\, \$forced\)\n            \|\| array_key_exists\(self\:\:DENYLIST_CONFIG_NAME\, \$forced\)\)~array_key_exists(self::ALLOWLIST_CONFIG_NAME, \$forced))~s;
