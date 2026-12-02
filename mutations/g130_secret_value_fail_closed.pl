# Count a matching error as no secret (R2).
s~preg_match\(self\:\:SECRET_VALUE_PATTERN\, \$value\) !== 0~preg_match(self::SECRET_VALUE_PATTERN, \$value) === 1~s;
