# Convert risky core settings without asking for a review (A2.1).
s~if \(preg_match\(self\:\:REVIEW_CORE_PATTERN\, \$setting\) \=\=\= 1\) \{~if (false) {~s;
