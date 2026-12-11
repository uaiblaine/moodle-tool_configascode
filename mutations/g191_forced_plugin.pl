# See only the core settings config.php holds.
s~return is_array\(\$forced\) \&\&~return false && is_array(\$forced) &&~s;
