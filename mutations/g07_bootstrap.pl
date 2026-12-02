# Write without the bootstrap constant (S3).
s~if \(\!static\:\:bootstrap_included\(\) \|\| \!declared_policy\:\:is_recorded\(\)\) \{~if (!declared_policy::is_recorded()) {~s;
