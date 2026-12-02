<?php

if (!defined('ABSPATH')) {
    exit;
}

class OwnerRez_ApiWrapper
{
    private $client;

    function get_client()
    {
        if ($this->client == null)
        {
            $apiRoot = get_option('ownerrez_apiRoot', null);
            $username = get_option('ownerrez_username', null);
            $token = get_option('ownerrez_token', null);

            if ($apiRoot == null || $username == null || $token == null)
            {
                return 'Configuration incomplete. Go to Settings > OwnerRez to complete plugin setup.';
            }

            $this->client = new \OwnerRez\Api\Client($username, $token, $apiRoot);
        }

        return $this->client;
    }

    function get_resource($resourceName)
    {
        $c = $this->get_client();

        if (!is_string($c))
            return $this->get_client()->$resourceName();
        else
            throw new Exception($c);
    }

    function send_request($resourceName, $verb, $action, $id, $query, $body)
    {
        $r = $this->get_resource($resourceName);

        if (!is_string($r)) {

            if (strtolower($verb) == "get") {
                $cacheKey = $this->get_cachekey($resourceName, $verb, $action, $id, $query);

                $response = get_transient($cacheKey);

                if ($response === false) {
                    $response = $r->request($verb, $action, (int)$id, $query, $body);

                    set_transient($cacheKey, $response, 3600 * 1);
                }
            }
            else {
                $response = $r->request($verb, $action, (int)$id, $query, $body);
            }

            return $response;
        }
        else {
            throw new Exception($r);
        }
    }

    function get_cachekey($resourceName, $verb, $action, $id, $query)
    {
        // Keep the "orapi." prefix: OwnerRez_Public::clear_transients deletes by it.
        $parts = array(
            strtolower((string)$resourceName),
            strtolower((string)$verb),
            strtolower((string)$action),
            (string)$id,
            is_array($query) ? http_build_query($query) : (string)$query,
            (string)get_option('ownerrez_apiRoot', ''),
            strtolower((string)get_option('ownerrez_username', '')),
        );

        return "orapi.v2." . md5(implode("|", $parts));
    }

}