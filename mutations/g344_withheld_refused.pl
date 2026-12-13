# Forget which values the site's export withheld, so an emptied secret converts as an empty setting.
s~return isset\(\$this->withheld\[\$plugin \. '/' \. \$setting\]\)~return false~;
