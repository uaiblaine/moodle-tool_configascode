# Record no fallback when the policy file is missing (S3).
s~        \$resolvedpath \= __DIR__ \. \'\/policy\/default\.php\'\;\n        \$fellback \= true\;\n~        \$resolvedpath = __DIR__ . '/policy/default.php';\n~s;
