# Read an absent or empty sensiblesettings list as empty (A2.3).
s~\(\$configured \=\=\= \x27\x27\) \? self\:\:SENSIBLE_SETTINGS_DEFAULT \: \$configured~\$configured~s;
