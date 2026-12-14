# Admit filter_var(), constant() and defined() among the pure calls.
s~'abs', 'boolval', 'explode',~'abs', 'boolval', 'constant', 'defined', 'explode', 'filter_var',~;
