# Never recognise a Behat request before lib/setup.php (B3.3).
s~return isset\(\$server\[\'REMOTE_ADDR\'\]\) \&\& self\:\:is_requested_url\(\(string\)\$cfg\-\>behat_wwwroot\, \$server\)\;~return false;~s;
