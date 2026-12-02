# Accept the default policy when ENV was not set and nothing was named (M4.1).
s~if \(\$expected \=\=\= null \&\& \!declared_policy\:\:environment_was_set\(\)\) \{~if (false) {~s;
