# getenv() is admitted with any argument, or none.
s~return \$argument === T_CONSTANT_ENCAPSED_STRING;~return true;~;
