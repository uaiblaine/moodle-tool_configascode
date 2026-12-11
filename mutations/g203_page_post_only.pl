# Apply from a link.
s~\$posted \= data_submitted\(\)\;~\$posted = (object)(\$_POST + \$_GET);~s;
