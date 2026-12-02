# Protect a suspended administrator's authentication plugin (M2.4).
s~if \(\!empty\(\$admin\-\>suspended\)\) \{\n                continue\;~if (false) {\n                continue;~s;
