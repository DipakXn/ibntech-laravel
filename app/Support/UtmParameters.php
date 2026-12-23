<?php

namespace App\Support;

final class UtmParameters
{
    public const SESSION_KEY = 'lead_utm';

    public const MAX_LENGTH = 255;

    /**
     * @var list<string>
     */
    public const KEYS = [
        'utm_source',
        'utm_medium',
        'utm_campaign',
        'utm_term',
        'utm_content',
    ];

    /**
     * @return array{utm_source: ?string, utm_medium: ?string, utm_campaign: ?string, utm_term: ?string, utm_content: ?string}
     */
    public static function empty(): array
    {
        return [
            'utm_source' => null,
            'utm_medium' => null,
            'utm_campaign' => null,
            'utm_term' => null,
            'utm_content' => null,
        ];
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array{utm_source: ?string, utm_medium: ?string, utm_campaign: ?string, utm_term: ?string, utm_content: ?string}
     */
    public static function fromQuery(array $query): array
    {
        $parameters = self::empty();

        foreach (self::KEYS as $key) {
            $parameters[$key] = self::sanitize($query[$key] ?? null);
        }

        return $parameters;
    }

    /**
     * @return array{utm_source: ?string, utm_medium: ?string, utm_campaign: ?string, utm_term: ?string, utm_content: ?string}
     */
    public static function fromUrl(?string $url): array
    {
        if (! is_string($url) || trim($url) === '') {
            return self::empty();
        }

        $query = parse_url($url, PHP_URL_QUERY);

        if (! is_string($query) || $query === '') {
            return self::empty();
        }

        parse_str($query, $parsed);

        return self::fromQuery(is_array($parsed) ? $parsed : []);
    }

    /**
     * @return array{utm_source: ?string, utm_medium: ?string, utm_campaign: ?string, utm_term: ?string, utm_content: ?string}
     */
    public static function fromSession(): array
    {
        if (! app()->bound('session')) {
            return self::empty();
        }

        try {
            return self::normalizeBag(session(self::SESSION_KEY));
        } catch (\Throwable) {
            return self::empty();
        }
    }

    /**
     * @param  array{utm_source: ?string, utm_medium: ?string, utm_campaign: ?string, utm_term: ?string, utm_content: ?string}  $parameters
     */
    public static function remember(array $parameters): void
    {
        if (! self::hasAny($parameters) || ! app()->bound('session')) {
            return;
        }

        session([self::SESSION_KEY => $parameters]);
    }

    /**
     * @param  array<string, mixed>  $parameters
     */
    public static function hasAny(array $parameters): bool
    {
        foreach (self::KEYS as $key) {
            if (self::sanitize($parameters[$key] ?? null) !== null) {
                return true;
            }
        }

        return false;
    }

    public static function sanitize(mixed $value): ?string
    {
        if (! is_string($value) && ! is_numeric($value)) {
            return null;
        }

        $value = trim((string) $value);
        $value = preg_replace('/[\x00-\x1F\x7F]/u', '', $value) ?? '';
        $value = trim($value);

        if ($value === '') {
            return null;
        }

        return mb_substr($value, 0, self::MAX_LENGTH);
    }

    /**
     * @return array{utm_source: ?string, utm_medium: ?string, utm_campaign: ?string, utm_term: ?string, utm_content: ?string}
     */
    public static function normalizeBag(mixed $value): array
    {
        if (! is_array($value)) {
            return self::empty();
        }

        return self::fromQuery($value);
    }
}
