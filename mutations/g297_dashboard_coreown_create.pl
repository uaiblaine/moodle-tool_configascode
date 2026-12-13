# Missing mode no longer writes over a page that still holds core's own blocks.
s~            \$coreown => self::ACTION_CREATE,\n~~;
