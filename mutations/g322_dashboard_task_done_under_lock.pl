# The done flag is not read again once the lock is held.
s~        try \{\n            if \(self::is_done\(\)\) \{~        try {\n            if (false) {~;
