# Strip only C0 controls from comment text (B3.6).
s~\\x\{007F\}\-\\x\{009F\}\\x\{061C\}\\x\{200E\}\\x\{200F\}\'\n        \. \'\\x\{202A\}\-\\x\{202E\}\\x\{2066\}\-\\x\{2069\}\]\/u\'~\\x{007F}]/u'~s;
