# The shared settings rule no longer refuses a text naming an uploaded file.
s~is_string\(\$value\) => str_contains\(\$value, self::PLUGINFILE\) \? self::UNREAD_PLUGINFILE : null,~is_string(\$value) => null,~;
