# Reset every user's Dashboard on the first post, with no confirmation step.
s~if \(\$resetusers && !optional_param\('confirm', 0, PARAM_BOOL\)\)~if (false)~s;
