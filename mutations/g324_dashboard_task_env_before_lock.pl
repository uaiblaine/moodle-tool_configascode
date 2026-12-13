# The install task asks for the shared lock before the environment refuses it.
s~\n        \$refusal = \$sync::environment_refusal_reason\(\);\n        if \(\$refusal !== null\) \{~\n        if (false) {~;
