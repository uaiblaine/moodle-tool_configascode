# Say nothing about a denied type that cannot be disabled (B3.4).
s~\n            self\:\:log\(\"Skipping denied plugins of type \'\{\$type\}\' because it does not support disabling\.\"\)\;\n            \$summary\[\'skippedtypes\'\]\+\+\;~~s;
