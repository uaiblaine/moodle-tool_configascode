# Offer as initial a setting whose value is not one string.
s~return self\:\:takes_text\(\$setting\) \? \[true\, \$stored\] \: \[false\, null\]\;~return [true, \$stored];~s;
