# Decode a choices field of any size.
s~        if \(strlen\(\$json\) > self::MAX_CHOICES_BYTES\) \{\n            throw new moodle_exception\('export_invalidchoice', 'tool_configascode'\);\n        \}\n~~s;
