# Render or download the Dashboard file from a post without the session key.
s~            require_sesskey\(\);\n(\s+)\$request = self::from_post\(\);~            \$request = self::from_post();~s;
