# Deny a repository at 0 (enabled but hidden) instead of at REPOSITORY_DISABLED.
s~'repository' => \(string\)\\core\\plugininfo\\repository::REPOSITORY_DISABLED,~'repository' => '0',~;
