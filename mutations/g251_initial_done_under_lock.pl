# Skip the done flag under the lock.
s~(try \{\s+)if \(self::is_done\(\)\) \{~${1}if (false) {~s;
