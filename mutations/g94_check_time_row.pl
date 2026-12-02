# Show the time a policy forces (B3.2).
s~return \\tool_configascode\\policy_sync\:\:get_stored_time\(\)\;~\$t = get_config('tool_configascode', 'configtime');\n        return is_numeric(\$t) && (int)\$t > 0 ? (int)\$t : null;~s;
