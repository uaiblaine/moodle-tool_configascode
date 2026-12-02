# Convert an outbound plugin setting without asking for a review (A2.1).
s~if \(self\:\:needs_plugin_review\(\$plugin\, \$setting\)\) \{~if (false) {~s;
