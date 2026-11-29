<?php

declare(strict_types=1);

namespace BeycanPress\WooCommerce\FreshBooks;

use BeycanPress\FreshBooks\TokenStore;

/**
 * The FreshBooks OAuth tokens live in a WordPress option that is not autoloaded: never in a
 * file the web server serves, and read only when the FreshBooks connection is used.
 */
class OptionTokenStore implements TokenStore
{
    /**
     * @var string
     */
    public const OPTION = 'wcfb_tokens';

    /**
     * @return object|null
     */
    public function get(): ?object
    {
        $tokens = get_option(self::OPTION);
        return is_array($tokens) ? (object) $tokens : null;
    }

    /**
     * @param object $tokens
     * @return void
     */
    public function set(object $tokens): void
    {
        update_option(self::OPTION, (array) $tokens, false);
    }

    /**
     * @return void
     */
    public function delete(): void
    {
        delete_option(self::OPTION);
    }
}
