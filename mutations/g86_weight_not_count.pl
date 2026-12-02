# Keep only the last factor, whatever the weight left (M2.3).
s~return \$remaining \< self\:\:MFA_PASS_WEIGHT\;~return \$remaining < 1;~s;
