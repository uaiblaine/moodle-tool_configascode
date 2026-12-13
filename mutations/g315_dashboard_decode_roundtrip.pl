# Stored settings that are not core's stdClass are read as if they were.
s~return \(serialize\(\$object\) === \$serialized\) \? \(array\)\$object : null;~return (array)\$object;~;
