# Do not ask the environment again once the lock is held.
s~try \{\s*\$this\-\>require_environment\(\)\;~try {~s;
