# Put back the nested class pattern, which a long refused text backtracks past the limit.
s~public const HTML_CLASSES = '[^']*';~public const HTML_CLASSES = '/^ *(?:-?[A-Za-z_][A-Za-z0-9_-]* *)*\$/D';~;
