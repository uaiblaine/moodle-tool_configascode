# Accept a plugin key with a trailing newline (A2.4).
s~\(\\/\[a-z\]\[a-z0-9_\]\*\)\?\$/D\x27~(\\/[a-z][a-z0-9_]*)?\$/\x27~s;
