# Send a refused row's value to the browser.
s~\x27value\x27 \=\> \(\$refused \|\| \$row\[\x27value\x27\] \=\=\= null\) \? null \: ~\x27value\x27 => (\$row[\x27value\x27] === null) ? null : ~s;
