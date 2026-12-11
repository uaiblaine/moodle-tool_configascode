# Follow a policy that is a link out of the policy directory.
s~ \|\| dirname\(\$real\) \!\=\= \$directory~~s;
