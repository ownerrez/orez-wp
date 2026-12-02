<?php

/**
 * The public-facing functionality of the plugin.
 *
 * @link       http://ownerrez.com
 * @since      1.0.0
 *
 * @package    OwnerRez
 * @subpackage OwnerRez/public
 */

if (!defined('ABSPATH')) {
	exit;
}

/**
 * The public-facing functionality of the plugin.
 *
 * Defines the plugin name, version, and two examples hooks for how to
 * enqueue the public-facing stylesheet and JavaScript.
 *
 * @package    OwnerRez
 * @subpackage OwnerRez/public
 * @author     Your Name <email@example.com>
 */
class OwnerRez_Public {

	/**
	 * The ID of this plugin.
	 *
	 * @since    1.0.0
	 * @access   private
	 * @var      string    $ownerrez    The ID of this plugin.
	 */
	private $ownerrez;

	/**
	 * The version of this plugin.
	 *
	 * @since    1.0.0
	 * @access   private
	 * @var      string    $version    The current version of this plugin.
	 */
	private $version;

	/**
	 * Initialize the class and set its properties.
	 *
	 * @since    1.0.0
	 * @param      string    $ownerrez       The name of the plugin.
	 * @param      string    $version    The version of this plugin.
	 */
	public function __construct( $ownerrez, $version ) {

		$this->ownerrez = $ownerrez;
		$this->version = $version;

	}

	/**
	 * Register the stylesheets for the public-facing side of the site.
	 *
	 * @since    1.0.0
	 */
	public function enqueue_styles() {

		/**
		 * This function is provided for demonstration purposes only.
		 *
		 * An instance of this class should be passed to the run() function
		 * defined in OwnerRez_Loader as all of the hooks are defined
		 * in that particular class.
		 *
		 * The OwnerRez_Loader will then create the relationship
		 * between the defined hooks and the functions defined in this
		 * class.
		 */

		wp_enqueue_style( $this->ownerrez, plugins_url('/ownerrez/public/css/ownerrez-public.css'), array(), $this->version, 'all' );
	}

	/**
	 * Register the JavaScript for the public-facing side of the site.
	 *
	 * @since    1.0.0
	 */
	public function enqueue_scripts() {

		/**
		 * This function is provided for demonstration purposes only.
		 *
		 * An instance of this class should be passed to the run() function
		 * defined in OwnerRez_Loader as all of the hooks are defined
		 * in that particular class.
		 *
		 * The OwnerRez_Loader will then create the relationship
		 * between the defined hooks and the functions defined in this
		 * class.
		 */

		wp_enqueue_script( "ownerrez-public.js", plugins_url('/ownerrez/public/js/ownerrez-public.js'), array( 'jquery' ), $this->version, false );

	}

    /**
     * Returns the webhook name after "/ownerrez/" in the request path, or null when the request is not a webhook.
     *
     * Sites registered before 1.3.1 stored wp_guess_url() . "/ownerrez", and newer ones store home_url('/ownerrez'),
     * so both the home and site URL bases match, plus the bare /ownerrez/clear-transients a root install received.
     */
    private function get_webhook_name() {
        if (!isset($_SERVER["REQUEST_URI"]) || !is_string($_SERVER["REQUEST_URI"]))
            return null;

        $path = wp_parse_url(wp_unslash($_SERVER["REQUEST_URI"]), PHP_URL_PATH);

        if (!is_string($path) || $path === '')
            return null;

        if (untrailingslashit($path) === '/ownerrez/clear-transients')
            return 'clear-transients';

        $bases = array_unique(array_filter(array(
            wp_parse_url(home_url('/ownerrez/'), PHP_URL_PATH),
            wp_parse_url(site_url('/ownerrez/'), PHP_URL_PATH),
        )));

        foreach ($bases as $base) {
            if (strpos($path, $base) === 0)
                return trim(substr($path, strlen($base)), " \t\r\n/");
        }

        return null;
    }

    public function webhook() {
        $webhook = $this->get_webhook_name();

        if ($webhook === null)
            return;

        nocache_headers();
        send_nosniff_header();

        $result = new stdClass();

        if ($webhook !== "clear-transients") {
            $result->exception = "Unknown webhook";
            wp_send_json($result, 404);
        }

        $result->authorized = false;
        $result->succeeded = false;

        $token = isset($_SERVER['PHP_AUTH_PW']) && is_string($_SERVER['PHP_AUTH_PW']) ? $_SERVER['PHP_AUTH_PW'] : '';
        $expected = get_option('ownerrez_webhookToken', '');

        // verify the token
        if (!is_string($expected) || $expected === '' || $token === '' || !hash_equals($expected, $token)) {
            header('WWW-Authenticate: Basic');
            wp_send_json($result, 401);
        }

        $result->authorized = true;

        try {
            $this->clear_transients();
            $result->succeeded = true;
        }
        catch (Throwable $ex) {
            error_log("OwnerRez: " . $ex->getMessage());
            wp_send_json($result, 500);
        }

        wp_send_json($result, 200);
    }

    function clear_transients()
    {
        if ( wp_using_ext_object_cache() ) {
            // cache is stored somewhere other than the options table... it's either flush all or loop all...
            wp_cache_flush();
        }
        else {
            foreach ($this->get_transient_keys_with_prefix("orapi.") as $key) {
                delete_transient($key);
            }
        }
    }

    /**
     * Gets all transient keys in the database with a specific prefix.
     *
     * Note that this doesn't work for sites that use a persistent object
     * cache, since in that case, transients are stored in memory.
     *
     * @param string $prefix Prefix to search for.
     * @return array Transient keys with prefix, or empty array on error.
     */
    function get_transient_keys_with_prefix( $prefix ) {
        global $wpdb;

        $prefix = $wpdb->esc_like('_transient_' . $prefix);
        $sql = "SELECT `option_name` FROM $wpdb->options WHERE `option_name` LIKE '%s'";
        $keys = $wpdb->get_results($wpdb->prepare($sql, $prefix . '%'), ARRAY_A);

        if (is_wp_error($keys)) {
            return [];
        }

        return array_map(function ($key) {
            // Remove '_transient_' from the option name.
            return substr($key['option_name'], strlen('_transient_'));
        }, $keys);
    }
}
