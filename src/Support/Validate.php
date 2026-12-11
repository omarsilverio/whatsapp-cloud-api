<?php

declare(strict_types=1);

namespace Whatsapp\Support;

use InvalidArgumentException;

/** Runtime invariants; validation remains active when PHP assertions are disabled. */
final class Validate
{
    /** Validate an opaque numeric Graph object identifier without integer conversion. */
    public static function id(string $value): string
    {
        if (preg_match('/^[0-9]+$/D', $value) !== 1) {
            throw new InvalidArgumentException('A Graph ID must contain decimal digits only.');
        }
        return $value;
    }

    /** Validate nonempty UTF-8 text with a character limit. */
    public static function text(string $value, string $field, int $max = 4096): string
    {
        if (!mb_check_encoding($value, 'UTF-8') || trim($value) === '' || mb_strlen($value, 'UTF-8') > $max) {
            throw new InvalidArgumentException($field . ' must be nonempty UTF-8 text within its character limit.');
        }
        return $value;
    }

    /** Validate a template name as required by Meta. */
    public static function templateName(string $name): string
    {
        if (preg_match('/^[a-z0-9_]{1,512}$/D', $name) !== 1) {
            throw new InvalidArgumentException('Invalid template name. Use lowercase letters, digits and underscores.');
        }
        return $name;
    }

    /** Validate a Meta locale code; Meta decides whether the locale is supported. */
    public static function language(string $language): string
    {
        if (preg_match('/^[a-z]{2,3}(?:_[A-Z]{2})?$/D', $language) !== 1) {
            throw new InvalidArgumentException('Invalid language code.');
        }
        return $language;
    }

    /** Validate an HTTPS link that Meta will fetch; the SDK never downloads this link. */
    public static function httpsUrl(string $url): string
    {
        $parts = parse_url($url);
        if (
            !filter_var($url, FILTER_VALIDATE_URL) || !is_array($parts)
            || ($parts['scheme'] ?? '') !== 'https' || empty($parts['host'])
            || isset($parts['user']) || isset($parts['pass']) || preg_match('/[\x00-\x20\x7f]/', $url)
        ) {
            throw new InvalidArgumentException('An HTTPS URL without credentials is required.');
        }
        return $url;
    }
}
