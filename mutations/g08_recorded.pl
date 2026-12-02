# Write when this process applied no policy (S3).
s~if \(\!static\:\:bootstrap_included\(\) \|\| \!declared_policy\:\:is_recorded\(\)\) \{~if (!static::bootstrap_included()) {~s;
