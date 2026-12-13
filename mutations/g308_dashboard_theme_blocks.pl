# Blocks the theme requires are read, compared and deleted as the page's own.
s~\$theme = \$withtheme \? \x27\x27 : \x27AND bi.requiredbytheme = 0\x27;~\$theme = \x27\x27;~;
