# Let a Text block's classes hold anything but CSS class names.
s~return strlen\(\$classes\) > 255 \|\| preg_match\(self::HTML_CLASSES, \$classes\) !== 1;~return strlen(\$classes) > 255;~;
