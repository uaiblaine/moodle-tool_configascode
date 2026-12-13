# The Dashboard export (and the render of its choices) no longer needs moodle/site:config.
s~(public function export\(string \$environment\): array \{\n)        require_capability\(\x27moodle/site:config\x27, \\context_system::instance\(\)\);\n~$1~;
