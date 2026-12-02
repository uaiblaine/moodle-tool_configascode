# Record a forced plugin key that is not a plugin name (A2.4).
s~ \|\| preg_match\(self\:\:PLUGIN_KEY_PATTERN\, \(string\)\$plugin\) \!\=\= 1~~s;
