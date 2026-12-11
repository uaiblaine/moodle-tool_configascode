# Render an array without judging what it holds.
s~is_array\(\$value\) \=\> implode\(\'\,\'\, array_merge\(array_keys\(\$value\)\, array_values\(\$value\)\)\)\,~is_array(\$value) => '',~s;
