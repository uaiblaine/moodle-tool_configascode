# Show the hash a policy forces (B3.2).
s~return \\tool_configascode\\policy_sync\:\:get_stored_hash\(\)\;~\$h = get_config('tool_configascode', 'confighash');\n        return is_string(\$h) ? \$h : null;~s;
