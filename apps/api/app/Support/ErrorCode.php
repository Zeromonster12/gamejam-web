<?php

namespace App\Support;

use Illuminate\Database\QueryException;
use PDOException;
use Throwable;

class ErrorCode
{
    public static function of(Throwable $e): string
    {
        for ($cur = $e, $i = 0; $cur && $i < 5; $cur = $cur->getPrevious(), $i++) {
            if ($cur instanceof QueryException || $cur instanceof PDOException) {
                $state = $cur->errorInfo[0] ?? $cur->getCode();
                if (is_string($state) && $state !== '') {
                    return $state;
                }
            }
        }

        return class_basename($e);
    }

    public static function uniqueViolation(Throwable $e): ?array
    {
        for ($cur = $e, $i = 0; $cur && $i < 5; $cur = $cur->getPrevious(), $i++) {
            if (($cur instanceof QueryException || $cur instanceof PDOException) && ($cur->errorInfo[0] ?? null) === '23505') {
                $msg = (string) ($cur->errorInfo[2] ?? '');
                preg_match('/unique constraint "([^"]+)"/', $msg, $c);
                preg_match('/DETAIL:\s*(.*)$/s', $msg, $d);

                return ['constraint' => $c[1] ?? null, 'detail' => isset($d[1]) ? trim($d[1]) : null];
            }
        }

        return null;
    }
}
