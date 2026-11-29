<?php

declare(strict_types=1);

namespace BeycanPress\WooCommerce\FreshBooks;

// @phpcs:disable PSR1.Files.SideEffects

if (!function_exists('WP_Filesystem')) {
    require_once(ABSPATH . 'wp-admin/includes/file.php');
}

WP_Filesystem();

/**
 * Contains the commonly used ones for this plugin
 */
trait Helpers
{
    /**
     * @param string $name
     * @param \Closure $closure
     * @return void
     */
    public function addFunc(string $name, \Closure $closure): void
    {
        if (!isset(Loader::$properties->funcs)) {
            Loader::$properties->funcs = (object) [];
        }

        if (!isset(Loader::$properties->funcs->$name)) {
            Loader::$properties->funcs->$name = $closure;
        }
    }

    /**
     * @param string $name
     * @param mixed ...$args
     * @return mixed
     */
    public function callFunc(string $name, mixed ...$args): mixed
    {
        if (isset(Loader::$properties->funcs->$name)) {
            $closure = Loader::$properties->funcs->$name;
            return $closure(...$args);
        } else {
            throw new \Exception('Function not found');
        }
    }

    /**
     * @param string $property
     * @return mixed
     */
    public function __get(string $property): mixed
    {
        if (is_null(Loader::$properties)) {
            return null;
        }
        return isset(Loader::$properties->$property) ? Loader::$properties->$property : null;
    }

    /**
     * Easy use for get_option
     * @param string $setting
     * @param mixed $default
     * @return mixed
     */
    public function setting(string $setting = null, mixed $default = null): mixed
    {
        if (is_null(Loader::$settings)) {
            // false on a fresh install: Loader::$settings is ?array, so that was a TypeError on every request
            $settings = get_option($this->settingKey);
            Loader::$settings = is_array($settings) ? $settings : [];
        }

        if (is_null($setting)) {
            return Loader::$settings;
        }

        return isset(Loader::$settings[$setting]) ? Loader::$settings[$setting] : $default;
    }

    /**
     * @param string $key
     * @param mixed $value
     * @return void
     */
    public function updateSetting(string $key, mixed $value): void
    {
        if (is_null(Loader::$settings)) {
            $settings = get_option($this->settingKey);
            Loader::$settings = is_array($settings) ? $settings : [];
        }

        Loader::$settings[$key] = $value;

        update_option($this->settingKey, Loader::$settings);
    }

    /**
     * Logs through the WooCommerce logger (source woocommerce-freshbooks: uploads/wc-logs, which
     * has a deny rule, or the database), never to a file in the plugin folder, which is served.
     *
     * @param string $message
     * @param string $level
     * @param array<mixed> $context
     * @return void
     */
    public function debug(string $message, string $level = 'INFO', array $context = []): void
    {
        if (!$this->debugging || !function_exists('wc_get_logger')) {
            return;
        }

        // no stack trace: its call arguments can hold the auth code, the tokens or the client secret
        unset($context['trace']);

        wc_get_logger()->log(strtolower($level), $message, ['source' => 'woocommerce-freshbooks'] + $context);
    }

    /**
     * @param string $path
     * @param array<string> $deps
     * @return string
     */
    public function addScript(string $path, array $deps = []): string
    {
        $f = substr($path, 0, 1);
        $key = explode('/', $path);
        $key = $this->pluginKey . '-' . preg_replace('/\..*$/', '', end($key));
        $middlePath = '/' === $f ? 'assets' : 'assets/js/';
        $url = $this->pluginUrl . $middlePath . $path;
        wp_enqueue_script(
            $key,
            $url,
            $deps,
            $this->pluginVersion,
            true
        );

        return $key;
    }

    /**
     * @param string $path
     * @param array<string> $deps
     * @return string
     */
    public function addStyle(string $path, array $deps = []): string
    {
        $f = substr($path, 0, 1);
        $key = explode('/', $path);
        $key = $this->pluginKey . '-' . preg_replace('/\..*$/', '', end($key));
        $middlePath = '/' === $f ? 'assets' : 'assets/css/';
        $url = $this->pluginUrl . $middlePath . $path;
        wp_enqueue_style(
            $key,
            $url,
            $deps,
            $this->pluginVersion
        );

        return $key;
    }

    /**
     * New nonce create method
     * @param string|null $externalKey
     * @return string
     */
    public function createNewNonce(?string $externalKey = null): string
    {
        $key = $this->pluginKey . '_nonce' . $externalKey;
        return wp_create_nonce($key);
    }

    /**
     * @param string $url
     * @return void
     */
    public function redirect(string $url): void
    {
        wp_redirect($url);
        exit();
    }
}
