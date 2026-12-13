# References outside the tags the passes handle stay in the exported text.
s~return \[\x27text\x27 => self::fallback\(\$text, \$markers\), ~return [\x27text\x27 => \$text, ~;
