# Stop reporting denied names that are not installed in a handled type (B3.4).
s~\$summary \= self\:\:record_unknown_denylist_plugins\(\$type\, \$deniedplugins\, \$plugintypes\, \$pluginmanager\, \$summary\)\;\n~~s;
