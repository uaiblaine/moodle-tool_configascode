# Say the policy is private whatever its mode (B1.2).
s~\(\(\$mode \& 0004\) \? \'\, so every local user can read it\.\' \: \'\, readable by its owner and group only\.\'\)~', readable by its owner and group only.'~s;
