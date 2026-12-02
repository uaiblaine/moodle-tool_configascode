# Handle a denied plugin again in a type the allowlist handled (B3.4).
s~if \(in_array\(\$type\, \$handledtypes\, true\)\) \{~if (false) {~s;
