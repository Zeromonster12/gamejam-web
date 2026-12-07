<?php

namespace App\Support;

class Csv
{
    public static function cell(mixed $value): string
    {
        if ($value === null) {
            $s = '';
        } elseif (is_bool($value)) {
            $s = $value ? 'true' : 'false';
        } elseif (is_array($value)) {
            $s = implode(', ', $value);
        } else {
            $s = (string) $value;
        }
        $s = str_replace("\t", ' ', $s);
        if (preg_match('/^([\s"]*[=+\-@]|\r)/u', $s)) {
            $s = "'".$s;
        }
        $s = preg_replace('/([,;\r\n][\s"]*)(?=[=+\-@])/u', "$1'", $s);
        if (preg_match('/[";\r\n,]/', $s) || $s !== trim($s, " \t\n\r\0\x0B")) {
            $s = '"'.str_replace('"', '""', $s).'"';
        }

        return $s;
    }

    public static function build(array $header, array $rows): string
    {
        $lines = array_map(
            fn (array $r) => implode(';', array_map([self::class, 'cell'], $r)),
            array_merge([$header], $rows),
        );

        return "\u{FEFF}".implode("\r\n", $lines)."\r\n";
    }
}
