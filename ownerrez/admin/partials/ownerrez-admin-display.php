<?php

/**
 * Provide a admin area view for the plugin
 *
 * This file is used to markup the admin-facing aspects of the plugin.
 *
 * @link       http://ownerrez.com
 * @since      1.0.0
 *
 * @package    OwnerRez
 * @subpackage OwnerRez/admin/partials
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Notice text for each status code the settings page redirects with. Any other code shows no notice.
 */
function orez_admin_status_notices()
{
    return array(
        "success" => array("success", __("Settings saved.", "ownerrez")),
        "cache-cleared" => array("success", __("Cache Cleared.", "ownerrez")),
        "connection-failure" => array("error", __("We were unable to establish a connection with the username and access token provided. Please ensure the values you entered are correct, and that the WordPress premium feature has been enabled on your account.", "ownerrez")),
        "connection-blocked" => array("error", __("We were unable to establish a connection. Your WordPress host server IP address is blocked. Please add your host server IP address to the allow list under Developer / API settings.", "ownerrez")),
        "feature-disabled" => array("error", __("We were unable to establish a connection. WordPress plugin feature has not been enabled.", "ownerrez")),
        "token-not-linked" => array("error", __("We were unable to establish a connection. Token is not linked to an external website. Make sure to use the token linked in the WordPress Plugin area.", "ownerrez")),
        "url-not-public" => array("error", __("We were unable to establish a connection. URL must point to a public address.", "ownerrez")),
        "invalid-api-root" => array("error", __("The API Root Url must be a full https address with no query string, such as https://api.ownerrez.com/.", "ownerrez")),
        "token-required" => array("error", __("Enter your Personal Access Token. It is needed when the username or API Root Url changes.", "ownerrez")),
        "error" => array("error", __("We were unable to establish a connection.", "ownerrez")),
    );
}

function orez_render_admin($username, $hasToken, $status, $statusDetail, $apiRoot, $externalSiteName)
{
    $notices = orez_admin_status_notices();
    $notice = ($status !== null && isset($notices[$status])) ? $notices[$status] : null;
    ?>

    <div class="wrap">

        <h1><?php esc_html_e("OwnerRez Settings", "ownerrez"); ?></h1>

        <?php if ($notice !== null) { ?>

            <div class="notice notice-<?php echo esc_attr($notice[0]); ?> is-dismissible">
                <p><strong><?php echo esc_html($notice[1]); ?></strong><?php if ($status === "error" && is_string($statusDetail) && $statusDetail !== '') { echo ' ' . esc_html($statusDetail); } ?></p>
            </div>

        <?php } ?>

        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
            <input type="hidden" name="action" value="save_ownerrez_settings" />
            <?php wp_nonce_field( 'save_ownerrez_settings' ); ?>

            <table class="form-table" role="presentation">
                <tr>
                    <th scope="row">
                        <label for="ownerrez_username"><?php esc_html_e("OwnerRez Username (email):", "ownerrez"); ?></label>
                    </th>
                    <td>
                        <input id="ownerrez_username" class="regular-text" type="text" name="ownerrez_username" value="<?php echo esc_attr($username); ?>" />
                        <p class="description"><?php esc_html_e("This is the email address of the primary account holder.", "ownerrez"); ?></p>
                    </td>
                </tr>
                <tr>
                    <th scope="row">
                        <label for="ownerrez_token"><?php esc_html_e("Personal Access Token:", "ownerrez"); ?></label>
                    </th>
                    <td>
                        <input id="ownerrez_token" class="regular-text" type="password" name="ownerrez_token" value="" autocomplete="new-password" />
                        <?php if ($hasToken) { ?>
                            <p class="description"><?php esc_html_e("A token is saved. Leave this blank to keep it.", "ownerrez"); ?></p>
                        <?php } ?>
                        <p class="description"><?php esc_html_e("You can generate an access token in OwnerRez under Settings -> WordPress Plugin.", "ownerrez"); ?></p>
                    </td>
                </tr>
                <?php if ($externalSiteName) { ?>
                    <tr>
                        <th scope="row">
                            <label for="ownerrez_externalSiteName"><?php esc_html_e("Registered as External Site:", "ownerrez"); ?></label>
                        </th>
                        <td>
                            <input id="ownerrez_externalSiteName" readonly class="regular-text" type="text" name="ownerrez_externalSiteName" value="<?php echo esc_attr($externalSiteName); ?>" />
                        </td>
                    </tr>
                <?php } ?>
                <tr>
                    <th colspan="2">
                        <a href="#" data-toggle="display" data-target=".advanced-settings"><?php esc_html_e("Advanced", "ownerrez"); ?> <i class="fa fa-chevron-down"></i></a>
                    </th>
                </tr>
                <tbody class="advanced-settings" style="display:none;">
                    <tr>
                        <th scope="row">
                            <label for="ownerrez_apiRoot"><?php esc_html_e("API Root Url:", "ownerrez"); ?></label>
                        </th>
                        <td>
                            <input id="ownerrez_apiRoot" class="regular-text" type="text" name="ownerrez_apiRoot" value="<?php echo esc_attr($apiRoot); ?>" />
                            <p class="description"><?php esc_html_e("This is for advanced usage. You should not need to change this option.", "ownerrez"); ?></p>

                        </td>
                    </tr>
                    <tr>
                        <th scope="row">

                        </th>
                        <td>
                            <button class="button button-primary" type="submit" form="clear_ownerrez_transients"><?php esc_html_e("Clear Cache", "ownerrez"); ?></button>
                        </td>
                    </tr>
                </tbody>
            </table>

            <p class="submit">
                <button class="button button-primary" type="submit"><?php esc_html_e("Save & Register", "ownerrez"); ?></button>
                <!-- <button class="button button-default" type="button" id="ownerrez-testconnection"><?php esc_html_e("Test Connection", "ownerrez"); ?></button> -->
            </p>
        </form>

        <form id="clear_ownerrez_transients" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
            <input type="hidden" name="action" value="clear_ownerrez_transients" />
            <?php wp_nonce_field( 'clear_ownerrez_transients' ); ?>
        </form>
    </div>

<?php } ?>
