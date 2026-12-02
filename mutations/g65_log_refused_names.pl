# Say nothing when a declared core name is refused.
s~if \(helper\:\:is_bootstrap_name\(\(string\)\$name\)\) \{\n                self\:\:log~if (false) {\n                self::log~s;
