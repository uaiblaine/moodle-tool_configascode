# Name common plugins as removed although the environment file's own list was in effect.
s~if \(\!\$list \|\| \$this->env_writes_list\(\$file\)\) \{~if (!\$list) {~s;
