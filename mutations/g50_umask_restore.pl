# Leave the process umask changed after writing a policy.
s~\n            umask\(\$previousumask\)\;~~s;
