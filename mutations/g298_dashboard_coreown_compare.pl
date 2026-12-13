# Every page counts as core's own, so missing mode writes over edited pages.
s~\$coreown = self::names\(\$live\) === self::core_blocks\(\$page\);~\$coreown = true;~;
