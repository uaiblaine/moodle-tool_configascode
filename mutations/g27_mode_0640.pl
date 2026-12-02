# Write the temporary policy with the process umask instead of 0137 (S10).
s~\$previousumask = umask\(0137\);~\$previousumask = umask();~s;
