<?php

namespace App\Services;

final class DocumentHash
{
    public static function make(array $document): string
    {
        return hash('sha256', json_encode(self::canonical($document), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    }

    private static function canonical(array $value): array
    {
        // MySQL normalizes object-key order in JSON columns. Array order remains meaningful.
        if (!array_is_list($value)) ksort($value, SORT_STRING);
        foreach ($value as $key => $child) {
            if (is_array($child)) $value[$key] = self::canonical($child);
        }
        return $value;
    }
}
