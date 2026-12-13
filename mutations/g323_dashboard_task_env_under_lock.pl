# The install task no longer asks the environment again under the lock.
s~            \$refusal = \$sync::environment_refusal_reason\(\);\n            if \(\$refusal !== null\) \{~            if (false) {~;
