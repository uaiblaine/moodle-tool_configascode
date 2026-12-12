# Offer forced or left out only on plugin rows.
s~if \(\$row\[\x27type\x27\] === \x27setting\x27 && \(\$row\[\x27plugin\x27\] === \x27moodle\x27~if ((\$row[\x27type\x27] !== \x27setting\x27 || \$row[\x27plugin\x27] === \x27moodle\x27~;
