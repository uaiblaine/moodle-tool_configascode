# Treat no core name as one config.php owns.
s~return in_array\(strtolower\(\$name\)\, self\:\:BOOTSTRAP_KEYS\, true\);~return false;~s;
