<?php

declare(strict_types=1);

namespace BeycanPress\FreshBooks;

/**
 * Keeps the OAuth tokens. The SDK never writes them to a file of its own: the caller
 * decides where they live, out of anything a web server serves (for example a
 * database row).
 */
interface TokenStore
{
    /**
     * @return object|null The token response that set() was given, or null when there is none.
     */
    public function get(): ?object;

    /**
     * @param object $tokens The token response (access_token, refresh_token, expires_in, saved_at).
     * @return void
     */
    public function set(object $tokens): void;

    /**
     * @return void
     */
    public function delete(): void;
}
