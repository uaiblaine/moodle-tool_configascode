# Drop an unsupported deployed line without saying so.
s~\} else if \(\$row\[\'type\'\] \=\=\= \'setting\' \&\& \!\$row\[\'initial\'\] \&\&~} else if (false &&~s;
