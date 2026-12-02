# Require a user name and no slash in a URL password (B2).
s~://\[\^/\:\\\\s\@\]\*\+\:\[\^\@\\\\s\]\+\+\@~://[^/:\\\\s@]++:[^@\\\\s/]++@~s;
