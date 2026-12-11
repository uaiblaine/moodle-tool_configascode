# Read what follows a return, exit, goto or alternative-syntax block as unconditional.
s~\$stopped = \$stopped \|\| self::stops_reading\(\$statement\, \$layer\);~\$stopped = false;~s;
