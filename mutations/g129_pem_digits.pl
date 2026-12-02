# Recognise only letters in a private key's label (R2).
s~BEGIN \[A-Z0-9 \]\*PRIVATE~BEGIN [A-Z ]*PRIVATE~s;
