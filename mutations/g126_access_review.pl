# Convert the access settings without a review message (R1.2).
s~if \(preg_match\(self\:\:REVIEW_ACCESS_PATTERN\, \$setting\) === 1\)~if (false)~s;
