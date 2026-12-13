# Take the base name before decoding, so an encoded slash carries a directory into the name.
s~\$path = str_replace\('\\\\', '/', rawurldecode\(\$path\)\);~\$path = str_replace('\\\\', '/', \$path);~;
s~\$name = mb_convert_encoding\(basename\(\$path\), 'UTF-8', 'UTF-8'\);~\$name = rawurldecode(basename(\$path));~;
