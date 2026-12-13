# Note no Text block's markup for review.
s~'markup' => \$entry\['block'\] === 'html' && is_string\(\$text\) && self::holds_markup\(\$text, \$entry\['config'\]\),~'markup' => false,~;
