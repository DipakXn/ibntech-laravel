<?php

namespace App\Support\Seo;

class JsonLdScriptEncoder
{
    private const MAX_DEPTH = 512;

    private const ENCODE_FLAGS = JSON_HEX_TAG
        | JSON_HEX_AMP
        | JSON_HEX_APOS
        | JSON_HEX_QUOT
        | JSON_UNESCAPED_SLASHES
        | JSON_UNESCAPED_UNICODE
        | JSON_PRETTY_PRINT;

    /**
     * Parse and re-encode JSON-LD for safe use inside an HTML script element.
     */
    public static function encodeForScript(?string $json): ?string
    {
        $json = trim((string) $json);

        if ($json === '') {
            return null;
        }

        $decoded = self::decode($json);

        if ($decoded === null) {
            return null;
        }

        $encoded = json_encode($decoded, self::ENCODE_FLAGS);

        return $encoded === false ? null : $encoded;
    }

    /**
     * @return array<int|string, mixed>|object|null
     */
    public static function decode(string $json): array|object|null
    {
        try {
            $decoded = json_decode($json, false, self::MAX_DEPTH, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return null;
        }

        if (! is_array($decoded) && ! is_object($decoded)) {
            return null;
        }

        return $decoded;
    }

    public static function isValidJsonLd(?string $json): bool
    {
        $json = trim((string) $json);

        if ($json === '') {
            return true;
        }

        return self::decode($json) !== null;
    }
}