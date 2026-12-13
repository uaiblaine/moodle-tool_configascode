# Deny a filter at 0 (inherit), as any other type, instead of at TEXTFILTER_DISABLED.
s~'filter' => \(string\)TEXTFILTER_DISABLED,~'filter' => '0',~;
