# Accept Initial on a disabled-plugin row.
s~return \[self\:\:KIND_FORCED\, self\:\:KIND_LEAVE_OUT\]\;~return [self::KIND_INITIAL, self::KIND_FORCED, self::KIND_LEAVE_OUT];~s;
