# Skip the protection when the allowlist disables a plugin (S7).
s~if \(\!\$desiredstate \&\& self\:\:is_protected\(\$type\, \$pluginname\)\) \{~if (false) {~s;
