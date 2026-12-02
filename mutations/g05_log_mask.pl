# Log sensitive values in clear text in config_log.
s~return \(\$sensitive \&\& \$value \!\=\= \'\'\) \? self\:\:LOG_MASK \: \$value\;~return \$value;~s;
