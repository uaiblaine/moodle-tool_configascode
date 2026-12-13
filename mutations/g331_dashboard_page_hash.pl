# Apply whatever the plan is now instead of the one confirmed.
s~->apply\(\$postedmode, \$resetusers, \$hash\)~->apply(\$postedmode, \$resetusers, \$dashboard->plan(\$postedmode, \$resetusers)[\x27hash\x27])~s;
