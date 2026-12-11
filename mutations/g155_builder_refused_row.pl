# Refuse a refused row only through its empty list of kinds.
s~            if \(\$row\[\x27refusal\x27\] \!\=\= null\) \{\n                throw new moodle_exception\(\x27export_refusedsetting\x27\, \x27tool_configascode\x27\)\;\n            \}\n~~s;
