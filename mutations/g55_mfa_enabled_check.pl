# Protect the last factor even when multi-factor authentication is off.
s~ \|\| empty\(get_config\(\x27tool_mfa\x27\, \x27enabled\x27\)\)~~s;
