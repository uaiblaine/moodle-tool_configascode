# Skip the protection when the denylist disables a plugin (S7).
s~        if \(self\:\:is_protected\(\$type\, \$pluginname\)\) \{~        if (false) {~s;
