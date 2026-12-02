# Require a path segment boundary, stricter than core (N1, declined).
s~str_starts_with\(\(string\)\(\$server\['SCRIPT_NAME'\] \?\? ''\)\, \$path\)~str_starts_with((string)(\$server['SCRIPT_NAME'] ?? ''), \$path . '/')~s;
