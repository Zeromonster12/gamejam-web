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
            if (($cur instanceof QueryException || $cur instanceof PDOException) && (int) ($cur->errorInfo[1] ?? 0) === 1062) {
                preg_match("/for key '(?:[^'.]+\.)?([^']+)'/", (string) ($cur->errorInfo[2] ?? ''), $c);

                return ['constraint' => $c[1] ?? null];
            }
        }

        return null;
    }
}
