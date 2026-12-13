# Apply the Dashboard section's post without the session key.
s~require_sesskey\(\);\n(\s+)\$postedmode = ~\$postedmode = ~s;
