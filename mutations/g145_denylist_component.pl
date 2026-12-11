# Render any string as a denylist entry.
s~if \(\!is_string\(\$component\) \|\| preg_match\(self\:\:COMPONENT_PATTERN\, \$component\) \!\=\= 1\) \{~if (false) {~s;
