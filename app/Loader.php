<?php

declare(strict_types=1);

// phpcs:disable WordPress.Security.NonceVerification.Recommended

namespace BeycanPress\WooCommerce\FreshBooks;

use BeycanPress\FreshBooks\Connection;

class Loader
{
    use Helpers;

    /**
     * @var object
     */
    public static object $properties;

    /**
     * @var array<mixed>|null
     */
    public static ?array $settings = null;

    /**
     * @var Connection|null
     */
    private ?Connection $conn = null;

    /**
     * constructor
     *
     * @param string $pluginFile
     */
    public function __construct(string $pluginFile)
    {
        self::$properties = (object) array_merge([
            'textDomain' => 'woocommerce-freshbooks',
            'pluginKey' => 'wcfb',
            'settingKey' => 'wcfb_settings',
            'pluginVersion' => '1.1.4',
            'debugging' => true,
        ], [
            'phVersion' => '0.2.2',
            'phDir'     => trailingslashit(__DIR__),
            'pluginUrl' => plugin_dir_url($pluginFile),
            'pluginDir' => plugin_dir_path($pluginFile),
        ], (array) $this->getPluginData($pluginFile));

        if (file_exists($this->pluginDir . 'vendor/beycanpress/csf/csf.php')) {
            require_once $this->pluginDir . 'vendor/beycanpress/csf/csf.php';
        }

        new RestAPI();

        $this->addFunc('initFbConnection', function (bool $authenticate = false) {
            if (!$this->conn) {
                try {
                    // An older copy of the SDK (the theme's or another plugin's vendor can win the
                    // autoload) writes the tokens to a file in the web root: never use it.
                    if (!method_exists(Connection::class, 'hasTokens')) {
                        $this->debug('The loaded FreshBooks SDK has no token store; update it.', 'CRITICAL');
                        return null;
                    }

                    if ($this->setting('clientId') && $this->setting('clientSecret')) {
                        $this->conn = new Connection(
                            $this->setting('clientId'),
                            $this->setting('clientSecret'),
                            home_url('/wp-json/wcfb/get-access-token'),
                            new OptionTokenStore()
                        );

                        if ($authenticate && $this->conn->hasTokens()) {
                            $this->conn->refreshAuthentication();
                            $this->updateSetting('connected', true);
                            $this->conn->setAccount($this->setting('account'));
                        }

                        return $this->conn;
                    } else {
                        $this->debug('Client ID and Client Secret are required.', 'CRITICAL');
                        return null;
                    }
                } catch (\Throwable $th) {
                    $this->debug($th->getMessage(), 'CRITICAL', [
                        'trace' => $th->getTrace(),
                        'file' => $th->getFile(),
                        'line' => $th->getLine()
                    ]);
                    $this->updateSetting('connected', false);
                    return null;
                }
            } else {
                return $this->conn;
            }
        });

        if ($this->setting('createInvoice')) {
            new WooCommerce();
        }

        new OtherPlugins($pluginFile);

        if (is_admin()) {
            $this->adminProcess();
        }
    }

    /**
     * @return void
     */
    public function adminProcess(): void
    {
        add_action('admin_enqueue_scripts', function (): void {
            $this->addStyle('main.css');
        });

        if (
            !$this->setting('connected') &&
            isset($_GET['page']) &&
            'wcfb_settings' == $_GET['page']
        ) {
            add_action('admin_enqueue_scripts', function (): void {
                if (!current_user_can('manage_options')) {
                    return;
                }
                if ($conn = $this->callFunc('initFbConnection')) {
                    $key = $this->addScript('admin.js', ['jquery']);
                    wp_localize_script($key, 'WCFB', [
                        'ajaxUrl' => admin_url('admin-ajax.php'),
                        'nonce' => $this->createNewNonce(),
                        // the OAuth callback acts only for this administrator with this state
                        'fbUrl' => $conn->getAuthRequestUrl([], RestAPI::newOAuthState(get_current_user_id()))
                    ]);
                }
            });
        }

        add_action('init', function (): void {
            new Settings();
        }, 9);
    }

    /**
     * @param string $file
     * @return object
     */
    public function getPluginData(string $file): object
    {
        $pluginData = (object) get_file_data($file, [
            'Name' => 'Plugin Name',
            'PluginURI' => 'Plugin URI',
            'Version' => 'Version',
            'Description' => 'Description',
            'Author' => 'Author',
            'AuthorURI' => 'Author URI',
            'TextDomain' => 'Text Domain',
            'DomainPath' => 'Domain Path',
            'License' => 'License',
            'LicenseURI' => 'License URI',
            'Network' => 'Network',
            'RequiresWP' => 'Requires at least',
            'RequiresPHP' => 'Requires PHP',
            'UpdateURI' => 'Update URI',
            'RequiresPlugins' => 'Requires Plugins',
            'Title' => 'Plugin Name',
            'AuthorName' => 'Author'
        ]);

        if (!isset($pluginData->Slug)) { // phpcs:ignore
            $pluginData->Slug = self::getPluginSlug($file); // phpcs:ignore
        }

        return $pluginData;
    }

    /**
     * @param string $file
     * @return string
     */
    public static function getPluginSlug(string $file): string
    {
        return plugin_basename($file);
    }
}
