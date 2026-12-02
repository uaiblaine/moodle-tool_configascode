# Never recognise a Behat request before lib/setup.php (B3.3).
s~if \(self\:\:is_requested_url\(\$url\, \$server\)\) \{~if (false) {~s;
