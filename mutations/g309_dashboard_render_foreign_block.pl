# A chosen block id that is not an exportable block of the two pages is ignored instead of refused.
s~ \|\| array_diff_key\(\$blockchoices, \$exportable\) !== \[\]~~;
