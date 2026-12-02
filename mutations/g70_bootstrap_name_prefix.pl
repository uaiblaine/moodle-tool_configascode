# Judge a core name by the key list alone, not the prefixes (A2.4).
s~return self\:\:is_bootstrap_key\(\$name\) \|\| self\:\:has_bootstrap_prefix\(\$name\)\;~return self::is_bootstrap_key(\$name);~s;
