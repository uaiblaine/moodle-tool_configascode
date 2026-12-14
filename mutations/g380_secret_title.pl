# Name a block that holds a secret by its own title.
s~\(\$config === null \|\| self::holds_secret\(\$config\)\)~(\$config === null)~;
