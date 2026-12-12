# Apply without the lock.
s~\$lock = \$sync::get_sync_lock\(self::LOCK_TIMEOUT\);~\$lock = \$sync::get_sync_lock(self::LOCK_TIMEOUT) ?: new class { public function release(): void {} };~;
