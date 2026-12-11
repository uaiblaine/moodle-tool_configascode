# Keep the export's rules of the first plan.
s~\$this\-\>rules \= new presetshelper\(\x27\x27\)\;~\$this->rules ??= new presetshelper(\x27\x27);~s;
