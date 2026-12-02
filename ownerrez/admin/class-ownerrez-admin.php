<?php

/**
 * The admin-specific functionality of the plugin.
 *
 * @link       http://ownerrez.com
 * @since      1.0.0
 *
 * @package    OwnerRez
 * @subpackage OwnerRez/admin
 */

if (!defined('ABSPATH')) {
	exit;
}

/**
 * The admin-specific functionality of the plugin.
 *
 * Defines the plugin name, version, and two examples hooks for how to
 * enqueue the admin-specific stylesheet and JavaScript.
 *
 * @package    OwnerRez
 * @subpackage OwnerRez/admin
 * @author     OwnerRez Inc <dev@ownerrez.com>
 */
class OwnerRez_Admin
{
    const DEFAULT_API_ROOT = 'https://api.ownerrez.com/';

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
	 * @param      string    $ownerrez       The name of this plugin.
	 * @param      string    $version    The version of this plugin.
	 */
	public function __construct($ownerrez, $version)
	{
		$this->ownerrez = $ownerrez;
		$this->version = $version;
	}

	/**
	 * Register the stylesheets for the admin area.
	 *
	 * @since    1.0.0
	 */
	public function enqueue_styles()
	{
		wp_enqueue_style($this->ownerrez, plugins_url('/ownerrez/admin/css/ownerrez-admin.css'), array(), $this->version, 'all');
	}

	/**
	 * Register the JavaScript for the admin area.
	 *
	 * @since    1.0.0
	 */
	public function enqueue_scripts()
	{
		wp_enqueue_script($this->ownerrez, plugins_url('/ownerrez/admin/js/ownerrez-admin.js'), array('jquery'), $this->version, false);
	}

	public function menu_settings()
	{
		add_submenu_page(
			"options-general.php",  // Which menu parent
			"OwnerRez",            // Page title
			"OwnerRez",            // Menu title
			"manage_options",       // Minimum capability (manage_options is an easy way to target administrators)
			"ownerrez",            // Menu slug
			function () {
				include plugin_dir_path(dirname(__FILE__)) . "admin/partials/ownerrez-admin-display.php";

				// The form posts to admin-post.php (menu_settings_save); this page only shows saved settings.
				$status = isset($_GET["status"]) ? sanitize_key(wp_unslash($_GET["status"])) : null;
				$statusDetail = null;

				if ($status === self::STATUS_ERROR) {
					$key = self::status_detail_key();
					$statusDetail = get_transient($key);
					delete_transient($key);
				}

				orez_render_admin(
					get_option('ownerrez_username'),
					!empty(get_option('ownerrez_token')),
					$status,
					$statusDetail,
					get_option('ownerrez_apiRoot', self::DEFAULT_API_ROOT),
					get_option('ownerrez_externalSiteName')
				);
			}
		);
	}

	const STATUS_ERROR = 'error';

	/**
	 * Registration failures the API reports by message, mapped to the status codes the settings page knows.
	 */
	const API_MESSAGE_STATUSES = [
		'WordPress plugin feature has not been enabled' => 'feature-disabled',
		'Token is not linked to an external website' => 'token-not-linked',
		'URL must point to a public address' => 'url-not-public',
	];

	private static function status_detail_key()
	{
		return 'ownerrez_status_detail_' . get_current_user_id();
	}

	private static function settings_url($status)
	{
		return add_query_arg('status', $status, admin_url('options-general.php?page=ownerrez'));
	}

	private function redirect_status($status, $detail = null)
	{
		if ($status === self::STATUS_ERROR && $detail !== null) {
			$detail = (string)$detail;
			$detail = function_exists('mb_substr') ? mb_substr($detail, 0, 500, 'UTF-8') : substr($detail, 0, 500);
			set_transient(self::status_detail_key(), $detail, 5 * MINUTE_IN_SECONDS);
		}

		wp_safe_redirect(self::settings_url($status));
		exit;
	}

	/**
	 * Accepts an absolute https root with no query or fragment; http too on a site whose environment type isn't "production".
	 */
	private static function sanitize_api_root($value)
	{
		$value = trim((string)$value);

		if ($value === '')
			return self::DEFAULT_API_ROOT;

		$allowHttp = function_exists('wp_get_environment_type') && wp_get_environment_type() !== 'production';
		$schemes = $allowHttp ? ["http", "https"] : ["https"];

		$parts = wp_parse_url($value);

		if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])
			|| !in_array(strtolower($parts['scheme']), $schemes, true)
			|| isset($parts['query']) || isset($parts['fragment']) || isset($parts['user']) || isset($parts['pass']))
			return null;

		$root = esc_url_raw($value, $schemes);

		if ($root === '')
			return null;

		return trailingslashit($root);
	}

	public function menu_settings_save()
	{
		if (!current_user_can('manage_options')) {
			wp_die(__('You do not have sufficient permissions to access this page.'));
		}

		if (!check_admin_referer('save_ownerrez_settings')) {
			wp_die(__('You do not have sufficient permissions to access this page.'));
		}

		$postedRoot = isset($_POST["ownerrez_apiRoot"]) && is_string($_POST["ownerrez_apiRoot"]) ? wp_unslash($_POST["ownerrez_apiRoot"]) : '';
		$postedUser = isset($_POST["ownerrez_username"]) && is_string($_POST["ownerrez_username"]) ? wp_unslash($_POST["ownerrez_username"]) : '';
		$postedToken = isset($_POST["ownerrez_token"]) && is_string($_POST["ownerrez_token"]) ? trim(wp_unslash($_POST["ownerrez_token"])) : '';

		$apiRoot = self::sanitize_api_root($postedRoot);
		if ($apiRoot === null)
			$this->redirect_status("invalid-api-root");

		$username = sanitize_email(trim($postedUser));
		if ($username === '' || !is_email($username))
			$this->redirect_status("connection-failure");

		$savedUsername = (string)get_option("ownerrez_username", '');
		$savedToken = (string)get_option("ownerrez_token", '');
		$savedRoot = (string)get_option("ownerrez_apiRoot", '');

		// A blank token field keeps the saved token for the same account and API root only, so it is never sent to a new host.
		$token = $postedToken;
		if ($token === '') {
			if ($savedToken === '' || strcasecmp($savedUsername, $username) !== 0 || untrailingslashit($apiRoot) !== untrailingslashit($savedRoot))
				$this->redirect_status("token-required");

			$token = $savedToken;
		}

		$webhookUrl = untrailingslashit(home_url('/ownerrez'));
		$webhookToken = get_option("ownerrez_webhookToken");

		if (!is_string($webhookToken) || $webhookToken === '')
			$webhookToken = wp_generate_password(20, false);

		try {
			// test creds
			$client = new OwnerRez\Api\Client($username, $token, $apiRoot);
			$result = $client->externalSites()->register($webhookUrl, $webhookToken);
		}
		catch (\OwnerRez\Api\Exception $ex)
		{
			$this->handleException($ex);
		}
		catch (Throwable $ex)
		{
			error_log("OwnerRez: " . $ex->getMessage());
			$this->redirect_status("connection-failure");
		}

		if (!isset($result->id))
			$this->redirect_status("connection-failure");

		$changed = $apiRoot !== $savedRoot || strcasecmp($username, $savedUsername) !== 0 || $token !== $savedToken;

		update_option("ownerrez_apiRoot", $apiRoot, true);
		update_option("ownerrez_username", $username, true);
		update_option("ownerrez_token", $token, true);
		update_option("ownerrez_externalSiteId", $result->id, true);
		update_option("ownerrez_externalSiteName", isset($result->name) ? (string)$result->name : '', true);
		update_option("ownerrez_webhookToken", $webhookToken, false);

		if ($changed) {
			$plugin_public = new OwnerRez_Public($this->ownerrez, $this->version);
			$plugin_public->clear_transients();
		}

		$this->redirect_status("success");
	}

	/**
	 * The first message in an OwnerRez API error response, or null.
	 */
	public static function api_message($ex)
	{
		try {
			$error = isset($ex->response) && is_object($ex->response) ? $ex->response->getJson() : null;
		}
		catch (Throwable $e) {
			return null;
		}

		if (isset($error->messages) && is_array($error->messages) && isset($error->messages[0]) && is_string($error->messages[0]) && $error->messages[0] !== '')
			return $error->messages[0];

		return null;
	}

	private function handleException($ex)
	{
		error_log("OwnerRez: " . $ex->getMessage());

		if ($ex->getCode() == 403)
			$this->redirect_status("connection-blocked");

		$message = self::api_message($ex);

		if ($message !== null) {
			foreach (self::API_MESSAGE_STATUSES as $prefix => $status) {
				if (stripos($message, $prefix) === 0)
					$this->redirect_status($status);
			}

			$this->redirect_status(self::STATUS_ERROR, $message);
		}

		$this->redirect_status("connection-failure");
	}

	public function plugin_links($links)
	{
			$url = esc_url( add_query_arg('page', 'ownerrez', get_admin_url() . 'admin.php') );

			// Create the link.
			$settings_link = "<a href='$url'>" . __( 'Settings' ) . "</a>";

			// Adds the link to the end of the array.
			array_push(
					$links,
					$settings_link
			);

			return $links;
	}

	public function clear_transients()
	{
		if (!current_user_can('manage_options')) {
			wp_die(__('You do not have sufficient permissions to access this page.'));
		}

		if (!check_admin_referer('clear_ownerrez_transients')) {
			wp_die(__('You do not have sufficient permissions to access this page.'));
		}

		$plugin_public = new OwnerRez_Public($this->ownerrez, $this->version);
		$plugin_public->clear_transients();

		$this->redirect_status("cache-cleared");
	}
}
