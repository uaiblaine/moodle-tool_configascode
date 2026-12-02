# Read an enabled but hidden repository as disabled (S6).
s~\'repository\' \=\> \$state \!\=\= \\core\\plugininfo\\repository\:\:REPOSITORY_DISABLED\,~'repository' => \$state > 0,~s;
