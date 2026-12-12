# Bring a waiting run forward even when the lists were applied.
s~if \(self::is_done\(\)\) \{\n            return 0;~if (false) {\n            return 0;~;
