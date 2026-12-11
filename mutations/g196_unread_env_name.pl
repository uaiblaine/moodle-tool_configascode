# Take the common value of a setting the environment file sets unreadably.
s~return array_diff_key\(\$declared\, array_flip\(array_filter\(array_column\(\$env\[\'unread\'\]\, \'name\'\)\)\)\)\;~return \$declared;~s;
