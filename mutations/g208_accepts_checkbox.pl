# Let a checkbox read an unknown value as no.
s~return \$stored \=\=\= \(string\)\$setting\-\>yes \|\| \$stored \=\=\= \(string\)\$setting\-\>no\;~return true;~s;
