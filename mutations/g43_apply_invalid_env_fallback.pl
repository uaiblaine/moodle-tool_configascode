# Record no fallback for an invalid ENV value (S3, S9).
s~\$fellback \= \\tool_configascode\\helper\:\:is_fallback_environment\(\$rawenv\)\;~\$fellback = false;~s;
