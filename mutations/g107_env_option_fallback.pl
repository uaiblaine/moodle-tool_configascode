# Let --env name a fallback that writes default.php (B1.1).
s~if \(helper\:\:is_fallback_environment\(\$env\)\) \{~if (false) {~s;
