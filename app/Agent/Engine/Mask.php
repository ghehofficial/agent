<?php

namespace App\Agent\Engine;

// Hides keys and tokens before anything is logged or shown
final class Mask
{
    public static function secrets(string $text): string
    {
        return (string) preg_replace([
            '/sk-ant-[A-Za-z0-9_\-]{8,}/',
            '/\bEAA[A-Za-z0-9]{20,}/',
            '/\bshpat_[A-Za-z0-9]{10,}/',
            '/\bpit-[A-Za-z0-9\-]{10,}/',
            '/(Bearer\s+)[A-Za-z0-9._\-]{12,}/i',
            '/-----BEGIN [A-Z ]*PRIVATE KEY-----[\s\S]*?-----END [A-Z ]*PRIVATE KEY-----/',
        ], ['sk-ant-••••', 'EAA••••', 'shpat_••••', 'pit-••••', '$1••••', '[private key hidden]'], $text);
    }

    public static function tail(?string $value): ?string
    {
        return $value ? '••••'.substr($value, -4) : null;
    }
}
