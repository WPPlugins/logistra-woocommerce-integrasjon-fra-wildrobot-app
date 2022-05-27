<?php

class Logistra_Robots_Cargonizer
{
    private static $logistra_cargonizer_url_prod = "https://cargonizer.no"; // todo: Fix for prod
    private static $logistra_cargonizer_url_docker = "https://sandbox.cargonizer.no"; // Use ngrok if you are running the server on localhost
    private static $logistra_cargonizer_url_test = "https://sandbox.cargonizer.no";
    private static $endpoint_service_partner = '/service_partners.xml';
    private static $endpoint_consignments = '/consignments.xml';
    private static $endpoint_consignment_cost = '/consignment_costs.xml';
    private static $endpoint_printers = '/printers.xml';
    // helthjem_standard is just here for testing
    private static $helthjem_products = array("helthjem_ekspress_standard_mypack", "helthjem_hentepakke", "helthjem_standard_mypack", "helthjem_mypack", "helthjem_hentepakke_return");

    public function __construct()
    {
        add_filter('http_request_args', array($this, 'curl_timeout'), 99, 1);
    }
    public function curl_timeout($r)
    {
        $r['timeout'] = 5;
        return $r;
    }

    public static function estimate_consignment($consignment_xml)
    {
        $hash = md5(wp_json_encode($consignment_xml));
        $transient = get_transient("logistra-robots-freightcost-estimate-" . $hash);
        if (!empty($transient)) {
            return $transient;
        }
        $api_key = get_option('logistra-robots-apikey', null);
        $sender_id = get_option('logistra-robots-senderid', null);
        $response = wp_remote_post(self::logistra_cargonizer_url() . self::$endpoint_consignment_cost, array(
            'headers'     => array(
                'X-Cargonizer-Key' => $api_key,
                'X-Cargonizer-Sender' => $sender_id,
            ),
            'body' => $consignment_xml
        ));
        $responseBody = wp_remote_retrieve_body($response);
        $xml = simplexml_load_string($responseBody);
        $json = json_encode($xml);
        $data = json_decode($json, TRUE);
        set_transient("logistra-robots-freightcost-estimate-" . $hash, $data, 7 * DAY_IN_SECONDS);
        return $data;
    }

    public static function get_service_partners($country, $postcode, $carrier, $product)
    {
        $transient_name = $country . '-' . $postcode . '-' . $carrier . '-logistra-robots';
        // TODO REMOVE THIS
        // delete_transient($transient_name);
        $transient = get_transient($transient_name);
        if (false === $transient || (array_key_exists('servicePartners', $transient) && $transient["servicePartners"] === null)) {
            $logger = new WC_Logger();
            $context = ['source' => 'logistra-robots-service-partners'];
            $api_key = get_option('logistra-robots-apikey', null);
            $sender_id = get_option('logistra-robots-senderid', null);

            $params = array(
                'country'  => esc_html($country),
                'postcode' => esc_html($postcode),
                'carrier' => esc_html($carrier),
            );
            // Handle helthjem spesific
            if (in_array($product, self::$helthjem_products)) {

                $helthjem_customer_consignee_number = get_option('logistra-robots-helthjem-customer-consignee-number', null);
                if ($helthjem_customer_consignee_number === null) {
                    $options = new Logistra_Robots_Options();
                    $transport_agreement = $options::get_transport_agreement_for_shipping_method($product);
                    $helthjem_customer_consignee_number =   $transport_agreement->ta_number;
                    update_option('logistra-robots-helthjem-customer-consignee-number', $helthjem_customer_consignee_number);
                }

                if ($helthjem_customer_consignee_number === null) {
                    throw new Exception("Fra 1 September krever Helthjem kunde nummer ved utlveringssted forespørsel. Klarte ikke å finne ditt HeltHjem kundenummer.");
                }
                $params = array_merge($params, array(
                    'product' => esc_html($product),
                    'shop_id' => esc_html($helthjem_customer_consignee_number)
                ));
            }
            $logger->info("URL => " . add_query_arg($params, self::logistra_cargonizer_url() . self::$endpoint_service_partner), $context);
            $response = wp_remote_get(add_query_arg($params, self::logistra_cargonizer_url() . self::$endpoint_service_partner), array(
                'headers'     => array(
                    'X-Cargonizer-Key' => $api_key,
                    'X-Cargonizer-Sender' => $sender_id,
                ),
            ));

            $repsponseBody = wp_remote_retrieve_body($response);
            $xml = simplexml_load_string($repsponseBody);
            $json = json_encode($xml);
            $data = json_decode($json, TRUE);

            if (is_array($data) && array_key_exists('service-partners', $data) && array_key_exists('service-partner', $data['service-partners'])) {
                if (array_key_exists('number', $data["service-partners"]["service-partner"])) {
                    $data["servicePartners"] = array(0 => $data["service-partners"]["service-partner"]);
                } else {
                    $data["servicePartners"] = $data["service-partners"]["service-partner"];
                }
            }

            if (array_key_exists("errors", $data)) {
                $logger->info(print_r($data["errors"], true), $context);
            }
            unset($data["service-partners"]);

            if (!empty($data["servicePartners"])) {
                $logger->info("Number of service partners: " . count($data["servicePartners"]), $context);
                set_transient($transient_name, $data, 7 * DAY_IN_SECONDS);
            } else {
                $data["servicePartners"] = self::get_fallback_service_partner();
            }
        } else {
            $data = $transient;
        }
        return $data;
    }

    public static function get_printers()
    {
        $sendersCommaDelimted = get_option('logistra-robots-senders', null);
        $senders = explode(',', $sendersCommaDelimted);
        $printers = array();
        foreach ($senders as $senderId) {
            $response = wp_remote_get(self::logistra_cargonizer_url() . self::$endpoint_printers, array(
                'headers'     => array(
                    'X-Cargonizer-Key' => get_option('logistra-robots-apikey', null),
                    'X-Cargonizer-Sender' => $senderId,
                ),
            ));
            $repsponseBody = wp_remote_retrieve_body($response);

            $xml = simplexml_load_string($repsponseBody);
            $json = json_encode($xml);
            $array = json_decode($json, TRUE);
            // If we get an empty array we must handle this like this
            if (!array_key_exists("printer", $array)) {
                continue;
            }
            if (array_key_exists('id', $array["printer"])) {
                $printers = array_merge($printers, array(0 => $array["printer"]));
            } else {
                $printers = array_merge($printers, $array["printer"]);
            }
        }
        foreach ($printers as $key => $printer) {
            if (is_array($printer["id"])) {
                $printers[$key]['id'] = $printer["id"][0];
            }
        }
        $unique_printers = self::better_array_unique($printers);
        update_option('logistra-robots-printers',  wp_json_encode($unique_printers));
        return $unique_printers;
    }

    private static function get_fallback_service_partner()
    {
        return array(0 => [
            "customer-number" => esc_html('00098287279'),
            'number'          => esc_html('0413898'),
            'name'            => esc_html('Postens Godssenter'),
            'country'         => esc_html('NO'),
            'postcode'        => esc_html('0068'),
            'city'            => esc_html('Oslo'),
        ]);
    }

    private static function is_test()
    {
        if (strpos(get_permalink(wc_get_page_id('shop')), "fgagad") !== false) {
            return true;
        };
        return false;
    }

    private static function is_docker()
    {
        if (strpos(get_permalink(wc_get_page_id('shop')), "192.168.99.100") !== false || strpos(get_permalink(wc_get_page_id('shop')), "localhost") !== false) {
            return true;
        };
        return false;
    }

    public static function logistra_cargonizer_url()
    {
        if (self::is_test()) {
            return self::$logistra_cargonizer_url_test;
        }
        if (self::is_docker()) {
            return self::$logistra_cargonizer_url_docker;
        }
        return self::$logistra_cargonizer_url_prod;
    }

    private static function better_array_unique($array, $keep_key_assoc = false)
    {
        $duplicate_keys = array();
        $tmp = array();

        foreach ($array as $key => $val) {
            // convert objects to arrays, in_array() does not support objects
            if (is_object($val))
                $val = (array) $val;

            if (!in_array($val, $tmp))
                $tmp[] = $val;
            else
                $duplicate_keys[] = $key;
        }

        foreach ($duplicate_keys as $key)
            unset($array[$key]);

        return $keep_key_assoc ? $array : array_values($array);
    }
}
