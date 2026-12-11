# Read arrays in a forced policy.
s~\(\$layer \=\=\= self\:\:LAYER_INITIAL\) \? self\:\:array_literal\(\$expression\) \: null~self::array_literal(\$expression)~s;
