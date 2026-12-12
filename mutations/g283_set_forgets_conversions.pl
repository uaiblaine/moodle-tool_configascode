# Setting a plugin's defaults keeps the conversion of the old ones.
s~(            \$this->defaults\[\$offset\] = \$value;\n        \}\n)        \$this->converted = \[\];\n~$1~s;
