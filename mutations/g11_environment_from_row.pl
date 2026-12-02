# Read the stored environment through get_config(), which a policy can force.
s~\$value \= self\:\:read_own_setting\(self\:\:CONFIG_ENV\)\;~\$value = get_config(self::PLUGIN, self::CONFIG_ENV);~s;
