<?php

declare(strict_types=1);

namespace BeycanPress\WooCommerce\FreshBooks;

use BeycanPress\FreshBooks\Connection;

class RestAPI
{
    use Helpers;

    /**
     * Transient that holds an administrator's OAuth state, followed by his user id
     *
     * @var string
     */
    private const STATE_KEY = 'wcfb_oauth_state_';

    /**
     * constructor
     */
    public function __construct()
    {
        add_action('rest_api_init', [$this, 'registerRoutes']);
    }

    /**
     * @param string $route
     * @param string $callback
     * @param callable $permission
     * @param string $method
     * @return void
     */
    private function registerRoute(string $route, string $callback, callable $permission, string $method = 'GET'): void
    {
        register_rest_route('wcfb', '/' . $route, [
            'methods' => $method,
            'callback' => [$this, $callback],
            'permission_callback' => $permission,
        ]);
    }

    /**
     * register routes
     *
     * @return void
     */
    public function registerRoutes(): void
    {
        // FreshBooks sends the administrator's browser here (a top-level redirect, so no REST nonce):
        // the logged-in cookie names him, and the one-time state stands in for the nonce
        $this->registerRoute('get-access-token', 'getAccessToken', function (): bool {
            return $this->oauthUserId() > 0;
        });

        // called by script: without a valid REST nonce WordPress treats the request as anonymous
        $this->registerRoute('refresh-authentication', 'refreshAuthentication', function (): bool {
            return current_user_can('manage_options');
        });
    }

    /**
     * A new state for the authorize URL that the user opens: random, kept for him only, usable once.
     *
     * @param int $userId
     * @return string
     */
    public static function newOAuthState(int $userId): string
    {
        $state = bin2hex(random_bytes(16));
        set_transient(self::STATE_KEY . $userId, $state, HOUR_IN_SECONDS);
        return $state;
    }

    /**
     * The administrator whose browser carries a valid logged-in cookie, or 0.
     *
     * @return int
     */
    private function oauthUserId(): int
    {
        $userId = (int) wp_validate_auth_cookie('', 'logged_in');
        return $userId > 0 && user_can($userId, 'manage_options') ? $userId : 0;
    }

    /**
     * Whether the request brings the state kept for that user. The state is discarded either way.
     *
     * @param int $userId
     * @return bool
     */
    private function takeOAuthState(int $userId): bool
    {
        $state = isset($_GET['state']) ? sanitize_text_field(wp_unslash($_GET['state'])) : '';
        $saved = get_transient(self::STATE_KEY . $userId);
        delete_transient(self::STATE_KEY . $userId);

        return is_string($saved) && '' !== $saved && hash_equals($saved, $state);
    }

    /**
     * @return \WP_Error
     */
    public function getAccessToken(): \WP_Error
    {
        if (!$this->takeOAuthState($this->oauthUserId())) {
            return new \WP_Error(
                'wcfb_invalid_state',
                esc_html__(
                    'The FreshBooks connection request is invalid or expired. Open the settings and connect again.',
                    'woocommerce-freshbooks'
                ),
                ['status' => 403]
            );
        }

        /** @var Connection */
        $conn = $this->callFunc('initFbConnection');

        try {
            $code = isset($_GET['code']) ? sanitize_text_field(wp_unslash($_GET['code'])) : null;
            if (!$code) {
                die('Code is required.');
            }
            $conn->getAccessTokenByAuthCode($code);
            $account = $conn->setAccount()->getAccount();
            $this->updateSetting('connected', true);
            $this->updateSetting('account', $account->getId());
            $this->redirect(admin_url('admin.php?page=wcfb_settings'));
        } catch (\Throwable $th) {
            $this->debug($th->getMessage(), 'CRITICAL', [
                'trace' => $th->getTrace(),
                'file' => $th->getFile(),
                'line' => $th->getLine()
            ]);
            // the details go to the log only: exception and PHP error texts can name files and internals
            return new \WP_Error(
                'wcfb_connection_failed',
                esc_html__('Connecting to FreshBooks failed. See the WooCommerce logs.', 'woocommerce-freshbooks'),
                ['status' => 500]
            );
        }
    }

    /**
     * @return \WP_REST_Response|\WP_Error
     */
    public function refreshAuthentication(): \WP_REST_Response|\WP_Error
    {
        try {
            /** @var Connection */
            $this->callFunc('initFbConnection')->refreshAuthentication();
            $this->updateSetting('connected', true);
            return new \WP_REST_Response(['success' => true]);
        } catch (\Throwable $th) {
            $this->debug($th->getMessage(), 'CRITICAL', [
                'trace' => $th->getTrace(),
                'file' => $th->getFile(),
                'line' => $th->getLine()
            ]);
            return new \WP_Error(
                'wcfb_refresh_failed',
                esc_html__('Refreshing FreshBooks failed. See the WooCommerce logs.', 'woocommerce-freshbooks'),
                ['status' => 500]
            );
        }
    }
}
