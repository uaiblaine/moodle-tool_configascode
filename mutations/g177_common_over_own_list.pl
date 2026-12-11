# Start a common plugin forced although the environment file sets its own list.
s~\$row\[\'incommon\'\] \&\& !\$this\-\>env_writes_list\(\)~\$row['incommon']~s;
