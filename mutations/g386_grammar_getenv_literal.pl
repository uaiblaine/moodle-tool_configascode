# getenv() is admitted with any one-token argument (getenv(null) returns an array).
s~return \$argument === T_CONSTANT_ENCAPSED_STRING && ~return true && ~;
