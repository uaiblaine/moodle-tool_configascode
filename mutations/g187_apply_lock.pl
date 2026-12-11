# Write without the synchronisation lock.
s~\$lock \= \$this\-\>sync\:\:get_sync_lock\(self\:\:LOCK_TIMEOUT\)\;~\$lock = new class { public function release(): void {} };~s;
