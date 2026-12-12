# Start a common plugin forced although the environment file sets its own list.
s~\[\$row\[\x27plugin\x27\]\]\) \&\& \!\$this->env_writes_list\(\)\) \{~[\$row[\x27plugin\x27]])) {~s;
