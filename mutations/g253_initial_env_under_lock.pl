# Ask the environment only before the lock.
s~(\s+)\$refusal = \$sync::environment_refusal_reason\(\);(\s+if \(\$refusal !== null\) \{\s+\$this->wait\(\$refusal\);\s+return;\s+\}\s+\$this->apply)~${1}\$refusal = null;${2}~s;
