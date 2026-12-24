# Go back to the narrow secret names (R1.1).
s~_pw\$\|pwd\|secret\|token\|api_\?key\|private_\?key'\s*\.\s*'\|\(\?\:encryption\|signing\|access\|auth\|licen\[cs\]e\)_\?key\|jwt\|salt\|hmac\|\(\?\:\^\|_\)dsn\(\?\:\$\|_\)\|credential\|bearer/'~_pw\$|secret|token|apikey|salt/'~s;
