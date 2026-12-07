<?php

namespace App\Support;

use Closure;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class DbLock
{
    public static function transaction(string $key, Closure $callback, int $timeout = 10): mixed
    {
        $name = 'gj:'.substr(hash('sha256', $key), 0, 40);
        if ((int) DB::selectOne('select get_lock(?, ?) as l', [$name, $timeout])->l !== 1) {
            throw new RuntimeException('lock timeout');
        }

        try {
            return DB::transaction($callback);
        } finally {
            DB::select('select release_lock(?)', [$name]);
        }
    }
}
