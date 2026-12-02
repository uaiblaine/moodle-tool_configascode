# Treat a name after the object operator like any other name, so a property can be called.
s~\n                    \$previous === T_OBJECT_OPERATOR \=\> \x27property\x27\,~~s;
