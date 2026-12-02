# Disable a repository with 0, which only hides it (S6).
s~            \'repository\' \=\> \$enabled\n                \? \\core\\plugininfo\\repository\:\:REPOSITORY_ON\n                \: \\core\\plugininfo\\repository\:\:REPOSITORY_DISABLED\,~            'repository' => (int)\$enabled,~s;
