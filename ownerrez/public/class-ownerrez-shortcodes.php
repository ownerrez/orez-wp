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
class OwnerRez_ShortCodes {

    /**
     * Fields that should not be auto-formatted to title case
     *
     * @since    1.2.4
     * @access   private
     * @var      array    $excludedFields    The fields that should not be auto-formatted to title case.
     */
    const excludedFields = [
        // Generic / reused fields
        'name', 'text', 'caption', 'title', 'icon', 'key',
        // Listing fields
        'headline', 'description', 'shortDescription', 'ownerListingStory', 'whyPurchased', 'uniqueBenefits', 'accommodationsSummary', 'accommodationsDetail',
        'guestAccess', 'gettingThere', 'gettingAround', 'locationDescription', 'locationOtherActivities', 'featuresDescription', 'rateNotes',
        'directions', 'checkInInstructions', 'internetInfo', 'houseManual',
        // Property fields
        'calendarColor', 'street1', 'street2', 'city', 'province',
        // Field Code
        'value',
    ];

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

    private $api;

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
        $this->api = new OwnerRez_ApiWrapper();
    }

    /**
     * Register the shortcodes for the public-facing side of the site.
     *
     * @since    1.0.0
     */
    public function register_shortcodes()
    {
        add_shortcode('ownerrez', array($this, 'shortcode'));
    }

    /**
     * Guest-only values OwnerRez sends for check-in; never published through a shortcode.
     */
    const guestOnlyFields = [
        'wifiPassword', 'wifiNetwork', 'checkInInstructions', 'houseManual', 'internetInfo', 'directions', 'backupEntryInstructions',
    ];

    const shortcodeTypes = [
        'property', 'listing', 'widget_amenities_list', 'widget_amenities_table', 'widget_amenities_category', 'widget_listing_details', 'widget_photo_carousel',
    ];

    /**
     * Markup the API puts in amenity text (line breaks and emphasis).
     */
    const amenityTextTags = [
        'br' => [], 'b' => [], 'strong' => [], 'em' => [], 'i' => [], 'p' => [],
    ];

    public function shortcode($attrs, $content = "")
    {
        $allAttrs = is_array($attrs) ? $attrs : array();
        $attrs = shortcode_atts( array(
            'type' => null,
            'id' => null,
            'field' => null,
            'json' => false,
            'raw' => false,
        ), $attrs, 'ownerrez' );

        if ($attrs["type"] != null)
        {
            try {
                $type = strtolower(trim((string)$attrs["type"]));

                if (in_array($type, self::shortcodeTypes, true)) {
                    $f = 'type_' . $type;
                    return $this->$f($attrs, $content, $allAttrs);
                }

                return '[The "type" attribute did not match any known shortcode type. Found: ' . esc_html($attrs["type"]) . ']';
            }
            catch (Throwable $ex) {
                error_log("OwnerRez shortcode: " . $ex->getMessage());

                if (current_user_can('manage_options')) {
                    $detail = $ex->getMessage();
                    $apiMessage = $ex instanceof \OwnerRez\Api\Exception ? OwnerRez_Admin::api_message($ex) : null;

                    if ($apiMessage !== null && $apiMessage !== $detail)
                        $detail .= ': ' . $apiMessage;

                    return '[OwnerRez: ' . esc_html($detail) . ']';
                }

                return '[' . esc_html__('This content is unavailable right now.', 'ownerrez') . ']';
            }
        }

        return 'OwnerRez Plugin version ' . esc_html($this->version);
    }

    function amenity_text($text)
    {
        return wp_kses((string)$text, self::amenityTextTags);
    }

    function attr_text($text)
    {
        return esc_attr(trim(wp_strip_all_tags(preg_replace('/<br\s*\/?>/i', ' ', (string)$text))));
    }

    function remove_guest_only_fields($resource)
    {
        if (is_object($resource)) {
            $resource = clone $resource;

            foreach (self::guestOnlyFields as $field)
                unset($resource->$field);
        }

        return $resource;
    }

    /**
     * Applies a sprintf format with exactly one conversion and literal text around it, e.g. "%d", "$%01.0f" or "%.2f nights".
     * The result is escaped, so HTML in the format prints as text.
     */
    function apply_format($format, $value)
    {
        $format = (string)$format;

        // one conversion: optional 1$, up to three flags (incl. 'x padding), width up to 3 digits, precision up to 53
        if (!preg_match('/^(?:[^%]|%%)*%(?:1\$)?(?:[-+ 0]|\'.){0,3}\d{0,3}(?:\.(\d{1,2}))?[bcdeEfFgGosuxX](?:[^%]|%%)*$/', $format, $m)
            || (isset($m[1]) && $m[1] !== '' && (int)$m[1] > 53))
            return '[' . esc_html__('Invalid format', 'ownerrez') . ']';

        try {
            return esc_html(sprintf($format, $value));
        }
        catch (Throwable $ex) {
            return '[' . esc_html__('Invalid format', 'ownerrez') . ']';
        }
    }

    function camelToTitle($camelStr)
    {
        $intermediate = preg_replace('/(?!^)([[:upper:]][[:lower:]]+)/', ' $0', $camelStr);
        $titleStr = preg_replace('/(?!^)([[:lower:]])([[:upper:]])/', '$1 $2', $intermediate);

        return $titleStr;
    }

    function only_strings($result, $additionalArgs)
    {
        if (is_string($result))
            return $result;
        elseif (is_array($result))
            return wp_kses_post(join(", ", array_filter($result, 'is_scalar')));
        elseif (array_key_exists("format", $additionalArgs))
            return $this->apply_format($additionalArgs["format"], $result);
        elseif (is_numeric($result))
            return $result;
        else
            return "[Unknown]";
    }

    function filter_array ($array, $callback, $args){
        if(is_array($array) && count($array)>0)
        {
            foreach(array_keys($array) as $key){
                $temp[$key] = $array[$key];

                if ($callback($temp[$key], $args)){
                    $newarray[count($newarray ?? [])] = $array[$key];
                }
            }
        }
        return $newarray ?? null;
    }

    function get_resource($attrs, $resourceName, $id = null, $action = null, $query = null, $verb = null, $body = null)
    {
        if (!is_int($id))
            return is_string($id) ? $id : '';

        if ($verb == null)
            $verb = "get";

        $resource = $this->api->send_request($resourceName, $verb, $action, $id, $query, $body);

        if ($resource === null) {
            return "[No record found in " . esc_html($resourceName) . " with the id '" . esc_html($attrs["id"]) . "']";
        }

        $resource = $this->remove_guest_only_fields($resource);

        if ($attrs["json"]) {
            return wp_json_encode($resource, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
        }
        elseif ($attrs["field"] != null) {
            $fieldParts = explode(',', $attrs["field"]);
            $raw = (bool)$attrs["raw"];

            $output = $resource;

            foreach ($fieldParts as $field)
            {
                $field = lcfirst(trim($field));

                if (is_object($output) && property_exists($output, $field))
                {
                    $output = $output->$field;

                    if ($raw)
                        continue;

                    if (is_array($output))
                    {
                        foreach($output as &$val)
                            if (is_string($val))
                                $val = $this->camelToTitle($val);
                        unset($val);

                        $output = join(", ", array_filter($output, 'is_scalar'));
                    }
                    else if (is_string($output)
                        && !in_array($field, self::excludedFields)
                        && stripos($field, 'url') === false // === so 0 doesn't match
                    )
                    {
                        $output = $this->camelToTitle($output);
                    }
                }
                else
                    return "[Unknown field: " . esc_html($field) . ". No such field found for type: " . esc_html($attrs["type"]) . "]";
            }

            if (is_string($output))
                return wp_kses_post($output);

            return $output;
        }

        return $resource;
    }

    /**
     * Widgets render the whole record, so the field and json attributes don't apply to them.
     */
    function get_widget_resource($attrs, $resourceName, $id, $action = null, $query = null)
    {
        $attrs["field"] = null;
        $attrs["json"] = false;

        return $this->get_resource($attrs, $resourceName, $id, $action, $query);
    }

    function get_id($attrs, $trimLetters = "or")
    {
        $trimChars = " \t\n\r\0\x0B";
        if ($trimLetters != null)
            $trimChars .= strtoupper($trimLetters).strtolower($trimLetters);

        $id = intval(trim((string)$attrs["id"], $trimChars));

        if ($id == null)
            return '[The "id" attribute is required for this shortcode. Expected: e.g. ' . esc_html($trimLetters) . '123456 or 123456. Found: ' . esc_html($attrs["id"]) . ']';

        return $id;
    }

    /* ShortCode type functions below */

    function type_property($attrs, $content, $additionalArgs)
    {
        return $this->only_strings($this->get_resource($attrs, "properties", $this->get_id($attrs, "orp")), $additionalArgs);
    }

    function type_listing($attrs, $content, $additionalArgs)
    {
        return $this->only_strings($this->get_resource($attrs, "listings", $this->get_id($attrs, "orp"), "summary", ["includeDescriptions"=>"true", "includeAmenities"=>"true"]), $additionalArgs);
    }

    function type_widget_amenities_list($attrs, $content, $additionalArgs)
    {
        $listing = $this->get_widget_resource($attrs, "listings", $this->get_id($attrs, "orp"), "summary");

        if (!is_object($listing))
            return $listing;

        if (property_exists($listing, "callOutAmenities")) {
            $list = "<ul class='ownerrez-callout-amenities-list'>";

            foreach ($listing->callOutAmenities as &$amenity) {
                $title = "";
                if (property_exists($amenity, "title") && $amenity->title != $amenity->text)
                    $title = $amenity->title;

                $icon = property_exists($amenity, "icon") ? $amenity->icon : "";
                $text = property_exists($amenity, "text") ? $amenity->text : "";

                $list .= "<li title='" . $this->attr_text($title) . "'><i class='" . esc_attr($icon) . "'></i>" . $this->amenity_text($text) . "</li>";
            }

            $list .= "</ul>";

            return $list;
        }

        return "[The current ownerrez api does not support type: widget_amenities_list]";
    }

    function type_widget_amenities_table($attrs, $content, $additionalArgs)
    {
        $listing = $this->get_widget_resource($attrs, "listings", $this->get_id($attrs, "orp"), "summary", ["includeDescriptions"=>"true", "includeAmenities"=>"true"]);

        if (!is_object($listing))
            return $listing;

        if (property_exists($listing, "amenities") && is_object($listing->amenities)) {
            $table = "<table class='ownerrez-amenities-table'><tbody>";

            foreach ($listing->amenities as $category => $amenities) {
                $tr = "<tr><th class='ownerrez-amenities-table-category-name'>" . esc_html($this->camelToTitle(ucfirst($category))) . "</th><td class='ownerrez-amenities-table-category-items'>";
                $tr .= $this->get_amenities_list($amenities);
                $tr .= "</td></tr>";
                $table .= $tr;
            }

            $table .= "</tbody></table>";

            return $table;
        }

        return "[The current ownerrez api does not support type: widget_amenities_table]";
    }

    function type_widget_amenities_category($attrs, $content, $additionalArgs)
    {
        $category = null;
        if (array_key_exists("category", $additionalArgs) && is_string($additionalArgs["category"]))
            $category = strtolower($additionalArgs["category"]);
        else
            return '[The "category" attribute is required for this shortcode.]';

        $listing = $this->get_widget_resource($attrs, "listings", $this->get_id($attrs, "orp"), "summary", ["includeDescriptions"=>"true", "includeAmenities"=>"true"]);

        if (!is_object($listing))
            return $listing;

        if (property_exists($listing, "amenityCategories") && is_array($listing->amenityCategories))
        {
            $match = $this->filter_array($listing->amenityCategories, function ($x, $args) {
                return !strcasecmp($args, $x->type);
            }, $category);

            if (!empty($match)) {
                return $this->get_amenities_list($match[0]->amenities);
            }
            else {
                return "";
            }
        }

        return "[The current ownerrez api does not support type: widget_amenities_category]";
    }

    function type_widget_listing_details($attrs, $content, $additionalArgs)
    {
        $listing = $this->get_widget_resource($attrs, "listings", $this->get_id($attrs, "orp"), "summary", ["includeDescriptions"=>"true", "includeAmenities"=>"true"]);

        if (!is_object($listing))
            return $listing;

        if (property_exists($listing, "amenityCategories") && is_array($listing->amenityCategories))
        {
            $output = "<div class='ownerrez-listing-details'>";

            if (property_exists($listing, "amenitiesAdditionalInfo"))
                $output .= "<div class='ownerrez-listing-details-additional-info'>" . wp_kses_post((string)$listing->amenitiesAdditionalInfo) . "</div>";

            $output .= "<table class='ownerrez-amenities-table'>";

            foreach ($listing->amenityCategories as $category)
            {
                $output .= "<tr><th class='ownerrez-amenities-table-category-name'>" . esc_html(property_exists($category, "caption") ? $category->caption : "") . "</th><td class='ownerrez-amenities-table-category-items'>";
                $output .= $this->get_amenities_list($category->amenities);
                $output .= "</td>";
            }

            return $output . "</table></div>";
        }

        return "[The current ownerrez api does not support type: widget_listing_details]";
    }

    /**
     * @param $amenities
     * @return string
     */
    public function get_amenities_list($amenities): string
    {
        $ul = "<ul class='ownerrez-amenities-list'>";

        foreach ($amenities as $amenity) {
            $text = is_object($amenity) && property_exists($amenity, "text") ? (string)$amenity->text : "";
            $ul .= "<li class='ownerrez-amenities-list-item'>" . $this->amenity_text($this->camelToTitle(ucfirst($text)));
            if (is_object($amenity) && !empty($amenity->title)) {
                $ul .= '<i class="fas fa-info-circle" title="' . $this->attr_text($amenity->title) . '"></i>';
            }
            $ul .= "</li>";
        }

        $ul .= "</ul>";

        return $ul;
    }

    private $photoCarouselEnqueued = false;

    function type_widget_photo_carousel($attrs, $content, $additionalArgs)
    {
        if (!$this->photoCarouselEnqueued) {
            wp_enqueue_style("ownerrez-lgstyle", "https://cdn.orez.io/hc/content/lgbundle.min.css", null, $this->version);
            wp_enqueue_script("ownerrez-lgscript", "https://cdn.orez.io/hc/scripts/lgbundle.min.js", array( 'jquery' ), $this->version);
//            wp_enqueue_style("ownerrez-lgstyle", "https://hosteddev.ownerrez.com/content/lgbundle.min.css", null, $this->version);
//            wp_enqueue_script("ownerrez-lgscript", "https://hosteddev.ownerrez.com/scripts/lgbundle.min.js", array( 'jquery' ), $this->version);

            $this->photoCarouselEnqueued = true;
        }

        $id = $this->get_id($attrs, "orp");
        $images = $this->get_widget_resource($attrs, "properties", $id, "images");

        if (!is_array($images))
            return is_string($images) ? $images : "";

        $sliderUl = "<ul class='ownerrez-photo-carousel loading-slider' data-id='" . esc_attr($id) . "'>";

        foreach ($images as &$image) {
            if (!is_object($image))
                continue;

            $caption = "";
            if (property_exists($image, "caption") && !is_null($image->caption))
                $caption = (string)$image->caption;

            $originalUrl = property_exists($image, "originalUrl") ? esc_url($image->originalUrl, ["http", "https"]) : "";
            $srcUrl = $originalUrl;
            $posterAttr = "";

            // Only http(s) video links play; anything else falls back to the still photo.
            $videoUrl = property_exists($image, "videoUrl") && is_string($image->videoUrl) ? esc_url_raw(trim($image->videoUrl), ["http", "https"]) : "";
            $hasVideo = $videoUrl !== "";

            if ($hasVideo) {
                $srcUrl = esc_url($videoUrl . (strpos($videoUrl, "?") ? "&" : "?") . 'mute=0&muted=false', ["http", "https"]);
                $posterAttr = " data-poster='" . $originalUrl . "'";
            }

            $thumbUrl = property_exists($image, "croppedUrl") ? esc_url($image->croppedUrl, ["http", "https"]) : "";
            $largeUrl = property_exists($image, "largeUrl") ? esc_url($image->largeUrl, ["http", "https"]) : "";

            $sliderUl .= "<li data-thumb='" . $thumbUrl . "' data-src='" . $srcUrl . "'" . $posterAttr . "><img src='" . $largeUrl . "' alt='" . esc_attr($caption) . "' data-sub-html='.caption' style='width:100%;height:100%;object-fit:cover;' />";

            if ($hasVideo) {
                $sliderUl .= '<svg viewBox="0 0 100 100" preserveAspectRatio="xMidYMid" focusable="false" aria-labelledby="Play video" role="img" class="lg-video-play-icon">
                        <title>Play video</title>
                        <circle cx="50%" cy="50%" r="48"></circle>
                        <polygon points="35,30 35,70 70,50"></polygon>
                    </svg>';
            }

            if (strlen($caption) > 0)
                $sliderUl .= "<div class='caption'>" . esc_html($caption) . "</div>";

            $sliderUl .= "</li>";
        }

        $sliderUl .= '</ul>
		<ul class="loading-pager"><li>Loading...</li></ul>';

        return $sliderUl;
    }
}
