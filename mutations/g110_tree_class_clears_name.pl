# Let the admin tree's non-file class clear a path-like name (A2.1).
s~if \(isset\(\$classes\[\$key\]\) \&\& is_a\(\$classes\[\$key\]\, \\admin_setting_configfile\:\:class\, true\)\) \{\n            return true;~if (isset(\$classes[\$key])) {\n            return is_a(\$classes[\$key], \\admin_setting_configfile::class, true);~s;
