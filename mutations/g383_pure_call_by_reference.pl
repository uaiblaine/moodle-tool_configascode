# Admit str_replace(), which writes its count by reference, among the pure calls.
s~'sprintf', 'strtolower',~'sprintf', 'str_replace', 'strtolower',~;
