# A block that is not installed is added.
s~if \(!array_key_exists\(\$name, \$this->installed\) \|\| !block_load_class\(\$name\)\) \{~if (false) {~;
