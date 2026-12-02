# Keep 'common' as an environment of its own (M4.2).
s~if \(\$env \=\=\= \'common\'\) \{\n            return \'default\'\;~if (false) {\n            return 'default';~s;
