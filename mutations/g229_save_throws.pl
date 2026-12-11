# End the run at the first save that throws.
s~return \$this->failure_text\(\$setting, \$stored, \$e->getMessage\(\)\);~throw \$e;~s;
