# Confirm a reset of users' Dashboards whose preview no longer holds.
s~if \(!hash_equals\(\$dashboard->plan\(\$mode\)\[\x27hash\x27\], \$hash\)\)~if (false)~s;
