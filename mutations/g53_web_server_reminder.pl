# Say nothing about the web server user being able to read the policy.
s~\n        \$warnings\[\] = "Check that the web server user[^\n]*~~s;
