# Plan on a node the synchronisation refuses.
s~return \(\$refusal \=\=\= null\) \? \$this\-\>compute\(\$mode\)~return true ? \$this->compute(\$mode)~s;
