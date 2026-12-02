# Let the environment decision ignore the bootstrap and fallback refusals (A1).
s~\$refusal \= self\:\:refusal_reason\(\)\;\n        if \(\$refusal \!\=\= null\) \{\n            return get_string\(\$refusal\, self\:\:PLUGIN\)\;~\$refusal = self::refusal_reason();\n        if (false) {\n            return get_string(\$refusal, self::PLUGIN);~s;
