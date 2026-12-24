<?php

namespace App\Services;

class CpPlusCameraClassifier
{
    /** @return array{0:string,1:?string} [type, detected_by] */
    public static function type(?string $model, ?string $name = null): array
    {
        $m = strtoupper((string) $model);

        if (preg_match('/CP-(UNC|USC|UVC)-T[A-Z]\d/', $m)) return ['bullet', 'model'];
        if (preg_match('/CP-(UNC|USC|UVC)-D[A-Z]\d/', $m)) return ['dome', 'model'];

        if ($name && preg_match('/bullet/i', $name)) return ['bullet', 'name'];

        return ['unknown', null];
    }
}