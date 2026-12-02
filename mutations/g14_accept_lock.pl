# Accept an environment while another process holds the lock.
s~        if \(\!\$lock\) \{\n            throw new \\moodle_exception\(\'syncrefused_locked\'\, self\:\:PLUGIN\)\;~        if (false) {\n            throw new \\moodle_exception('syncrefused_locked', self::PLUGIN);~s;
