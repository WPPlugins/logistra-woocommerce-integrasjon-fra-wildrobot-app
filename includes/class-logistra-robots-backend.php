<?php

/**
 * Fired during plugin activation
 *
 * @link       https://wildrobot.app/logistra
 * @since      1.0.0
 *
 * @package    Logistra_Robots
 * @subpackage Logistra_Robots/includes
 */

/**
 * Fired during plugin activation.
 *
 * This class defines all code necessary to run during the plugin's activation.
 *
 * @since      1.0.0
 * @package    Logistra_Robots
 * @subpackage Logistra_Robots/includes
 * @author     Robertosnap <robertosnap+spam@pm.me>
 */
class Logistra_Robots_Backend
{
    private static $logistra_backend_url_prod = "https://wildrobot-shipment-production.herokuapp.com/v1";
    private static $logistra_backend_url_test = "https://wildrobot-shipment-stage.herokuapp.com/v1"; // Use ngrok if you are running the server on localhost
    // private static $logistra_backend_url_test = "https://wildrobot-shipment.loca.lt/v1"; // practically never used
    private static $endpoint_service_partner = '/cargonizer/service-partners';
    private static $endpoint_consignments = '/cargonizer/shipment/create';
    private static $endpoint_picklist = '/cargonizer/picklist';
    private static $endpoint_picklist_generate = '/cargonizer/picklist-generate';

    public static function get_service_partners($country, $postcode, $carrier)
    {
        $token = get_option('logistra-robots-token-v1', null);
        if ($token === null) {
            throw new Exception("Ingen akksess token for Wildrobot server. Vennligst oppdater api nøkler for Cargonizer i innstillinger - Woocommerce - Logistra - API Nøkler.");
        }
        $response = wp_remote_post(self::logistra_backend_url() . self::$endpoint_service_partner, array(
            'headers'     => array(
                'Authorization' => "bearer " . $token,
            ),
            'bodu' => array(
                'country'  => esc_html($country),
                'postcode' => esc_html($postcode),
                'carrier' => esc_html($carrier),
            )
        ));
        $repsponseBody = wp_remote_retrieve_body($response);
        $responeObject = json_decode($repsponseBody);
        if (empty($responeObject->servicePartners)) {
            $responeObject->servicePartners[0] = self::get_fallback_service_partner();
        }
        return $responeObject;
    }

    public static function create_consignments($consignments)
    {
        $token = get_option('logistra-robots-token-v1', null);
        if ($token === null) {
            throw new Exception("Ingen akksess token for Wildrobot server. Vennligst oppdater api nøkler for Cargonizer i innstillinger - Woocommerce - Logistra - API Nøkler.");
        }
        $body = json_encode($consignments);
        $logger = new WC_Logger();
        $context = array('source' => 'logistra-robots-consignment');
        $logger->info("=== request === ", $context);
        $logger->info($body, $context);

        $response = wp_remote_post(self::logistra_backend_url() . self::$endpoint_consignments, array(
            'headers' => array(
                'Authorization' => "bearer " . $token,
                "Content-type"        => "application/json",
            ),
            'body'    => $body,
            // 'timeout' => 20000 // Should not be needed.
        ));

        $repsponseBody = wp_remote_retrieve_body($response);
        $responeObject = json_decode($repsponseBody);
        $logger->info("=== response === ", $context);
        $logger->info($repsponseBody, $context);
        if ($responeObject->statusCode === 500) {
            throw new Exception($responeObject->message);
        }
        return $responeObject;
    }

    public static function create_picklist($pdf, $printer_id)
    {
        $token = get_option('logistra-robots-token-v1', null);
        if ($token === null) {
            throw new Exception("Ingen akksess token for Wildrobot server. Vennligst oppdater api nøkler for Cargonizer i innstillinger - Woocommerce - Logistra - API Nøkler.");
        }
        $body = json_encode(array(
            "pdf" => base64_encode($pdf),
            "printer" => $printer_id
        ));
        $logger = new WC_Logger();
        $context = array('source' => 'logistra-robots-picklist');
        $logger->info("=== request === ", $context);
        $logger->info("Picklist to printer " . $printer_id, $context);

        $response = wp_remote_post(self::logistra_backend_url() . self::$endpoint_picklist, array(
            'headers' => array(
                'Authorization' => "bearer " . $token,
                "Content-type"        => "application/json",
            ),
            'body'    => $body,
            // 'timeout' => 20000 // Should not be needed.
        ));

        $repsponseBody = wp_remote_retrieve_body($response);
        $responeObject = json_decode($repsponseBody);
        $logger->info("=== response === ", $context);
        $logger->info($repsponseBody, $context);

        return $responeObject;
    }

    // NOT CURRENTLY SUPPORTED
    public static function generate_picklist($picklist_data)
    {
        $token = get_option('logistra-robots-token-v1', null);
        if ($token === null) {
            throw new Exception("Ingen akksess token for Wildrobot server. Vennligst oppdater api nøkler for Cargonizer i innstillinger - Woocommerce - Logistra - API Nøkler.");
        }
        $body = json_encode(array(
            "picklist" => $picklist_data
        ));
        $logger = new WC_Logger();
        $context = array('source' => 'logistra-robots-picklist');
        $logger->info("=== request === ", $context);
        $logger->info($body, $context);

        $response = wp_remote_post(self::logistra_backend_url() . self::$endpoint_picklist_generate, array(
            'headers' => array(
                'Authorization' => "bearer " . $token,
                "Content-type"        => "application/json",
            ),
            'body'    => $body,
            // 'timeout' => 20000 // Should not be needed.
        ));

        $repsponseBody = wp_remote_retrieve_body($response);
        $responeObject = json_decode($repsponseBody);
        $logger->info("=== response === ", $context);
        $logger->info($repsponseBody, $context);

        return $responeObject;
    }

    private static function get_fallback_service_partner()
    {
        return (object) [
            "customer-number" => \esc_html('00098287279'),
            'number'          => \esc_html('0413898'),
            'name'            => \esc_html('Postens Godssenter'),
            'country'         => \esc_html('NO'),
            'postcode'        => \esc_html('0068'),
            'city'            => \esc_html('Oslo'),
        ];
    }

    public static function logistra_backend_url()
    {
        if (self::use_test_backend()) {
            return self::$logistra_backend_url_test;
        }
        return self::$logistra_backend_url_prod;
    }

    public static function use_test_backend()
    {
        $test_sites = apply_filters("logistra-robots-test-sites", array("192.168.99.100", "localhost:8000"));
        $current_site = get_permalink(wc_get_page_id('shop'));
        $is_test = false;
        foreach ($test_sites as $site) {
            if (is_numeric(strpos($current_site, $site))) {
                $is_test = true;
                break;
            }
        }
        return  $is_test;
    }
}
