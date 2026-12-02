# Run applypolicy.php on a direct request (M1).
s~if \(\!isset\(\$CFG\) \|\| \!is_object\(\$CFG\)\) \{\n    http_response_code\(403\)\;\n    exit\;\n\}\n~~s;
