# Keep the execute and world-write bits of the replaced policy (B1.2).
s~\$stat\[\'mode\'\] \& 0664~\$stat['mode'] & 0777~s;
