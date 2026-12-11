# Read an upload of any size.
s~        if \(\$file->get_filesize\(\) > export_form::MAX_BYTES\) \{\n.*?\n        \}\n~~s;
