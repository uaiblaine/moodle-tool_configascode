# Keep the sync lock after the synchronisation throws.
s~(return self\:\:sync_under_lock\(\)\;\n        \} finally \{\n)            \$lock\-\>release\(\)\;~$1            \$lock = null;~s;
