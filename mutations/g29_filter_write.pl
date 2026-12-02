# Disable a filter with 0, which filter_set_global_state() refuses (S6).
s~\'filter\' \=\> \$enabled \? TEXTFILTER_ON \: TEXTFILTER_DISABLED\,~'filter' => (int)\$enabled,~s;
