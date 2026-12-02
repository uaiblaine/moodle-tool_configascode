# Lower an error to a warning when the sync task is off (B3.1).
s~\!in_array\(\$resultstatus\, \[result\:\:CRITICAL\, result\:\:ERROR\]\, true\)~\$resultstatus !== result::CRITICAL~s;
