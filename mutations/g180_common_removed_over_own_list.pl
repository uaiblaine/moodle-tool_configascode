# Name common plugins as removed although the environment file's own list was in effect.
s~if \(\$denylist \&\& !\$this\-\>env_writes_list\(\)\) \{~if (\$denylist) {~s;
