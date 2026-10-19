<?php

declare(strict_types = 1);

namespace App\Support;

/**
 * The two security-critical primitives of the desktop authorization-code flow,
 * kept together so the authorize page and the token endpoint can never drift
 * apart on either one.
 */
class DesktopAuthorizationCode
{
    /**
     * The code itself is never used as a cache key. The cache store is shared
     * and durable, so only a digest is written — reading the store alone yields
     * nothing redeemable.
     */
    public static function cacheKey(string $code): string
    {
        return 'desktop-auth-code:' . hash('sha256', $code);
    }

    /** The S256 transformation from RFC 7636: base64url of the SHA-256 digest, unpadded. */
    public static function challengeFor(string $verifier): string
    {
        return rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
    }
}
