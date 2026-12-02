# Read a filter that is off but available as disabled (S6).
s~\'filter\' \=\> \$state \!\=\= TEXTFILTER_DISABLED\,~'filter' => \$state > 0,~s;
