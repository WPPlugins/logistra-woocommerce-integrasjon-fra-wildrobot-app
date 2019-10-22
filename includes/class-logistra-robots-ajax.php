<?php

class Ajax
{

    public function __construct()
    {
        self::init();
    }

    public static function init()
    {
        add_action('init', array(__class__, 'define_ajax'), 0);
        add_action('template_redirect', array(__class__, 'do_wc_ajax'), 0);
        self::add_ajax_events();
    }

    public static function get_endpoint($request = '')
    {
        return esc_url_raw(add_query_arg('wc-ajax', $request, remove_query_arg(array('remove_item', 'add-to-cart', 'added-to-cart'))));
    }

    public static function define_ajax()
    {
        if (!empty($_GET['wc-ajax'])) {
            if (!defined('DOING_AJAX')) {
                define('DOING_AJAX', true);
            }
            if (!defined('WC_DOING_AJAX')) {
                define('WC_DOING_AJAX', true);
            }
            // Turn off display_errors during AJAX events to prevent malformed JSON
            if (!WP_DEBUG || (WP_DEBUG && !WP_DEBUG_DISPLAY)) {
                @ini_set('display_errors', 0);
            }
            $GLOBALS['wpdb']->hide_errors();
        }
    }

    private static function wc_ajax_headers()
    {
        send_origin_headers();
        @header('Content-Type: text/html; charset=' . get_option('blog_charset'));
        @header('X-Robots-Tag: noindex');
        send_nosniff_header();
        nocache_headers();
        status_header(200);
    }

    public static function do_wc_ajax()
    {
        global $wp_query;
        if (!empty($_GET['wc-ajax'])) {
            $wp_query->set('wc-ajax', sanitize_text_field($_GET['wc-ajax']));
        }
        if ($action = $wp_query->get('wc-ajax')) {
            self::wc_ajax_headers();
            do_action('wc_ajax_' . sanitize_text_field($action));
            die();
        }
    }

    public static function add_ajax_events()
    {
        // woocommerce_EVENT => nopriv
        $ajax_events = array(
            'logistra_get_service_partners' => true,
            'logistra_update_apikey' => false,
            'logistra_update_token' => false,
            'logistra_update_settings_current_tab' => false,
            'logistra_update_default_printer' => false,
            'logistra_update_printer_interval' => false,
            'logistra_update_general_settings' => false,
            'logistra_get_token' => false,
            'logistra_update_transfer_method' => false,
            'logistra_update_sender' => false,
            'logistra_get_order_to_send' => false,
            'logistra_get_shipping_methods_all' => false,
            'logistra_update_transport_agreements' => false,
            'logistra_update_shipping_method_relation' => false,
            'logistra_create_consignments_for_order' => false,
            'logistra_return_consignments_for_order' => false,
            'logistra_get_printers' => false,
        );
        foreach ($ajax_events as $ajax_event => $nopriv) {
            add_action('wp_ajax_woocommerce_' . $ajax_event, array(__class__, $ajax_event));
            if ($nopriv) {
                add_action('wp_ajax_nopriv_woocommerce_' . $ajax_event, array(__class__, $ajax_event));
                // WC AJAX can be used for frontend ajax requests
                add_action('wc_ajax_' . $ajax_event, array(__class__, $ajax_event));
            }
        }
    }

    /* PUBLIC METHODS */


    public static function logistra_get_service_partners()
    {
        self::check_security();
        $shp = sanitize_text_field($_REQUEST['shp']);
        $country = WC()->customer->get_shipping_country();
        $postcode = WC()->customer->get_shipping_postcode();

        // If cant get this dont get service partners
        if ($country === null) {
            wp_send_json_error(array(
                "message" => "Trenger å vite hvilket land pakken skal til for å hente utleveringssteder."
            ));
        }
        if ($postcode === null) {
            wp_send_json_error(array(
                "message" => "Trenger å vite hvilken postkode pakken skal til for å hente utleveringssteder."
            ));
        }


        require_once plugin_dir_path(dirname(__FILE__)) . 'includes/class-logistra-robots-helpers.php';
        $shipping = Logistra_Robots_Helpers::get_method_and_instance_from_shipping_method($shp);
        $carrier = Logistra_Robots_Helpers::get_carrier_for_shipment_method($shipping['method_id'], $shipping['instance_id']);

        require_once plugin_dir_path(dirname(__FILE__)) . 'includes/class-logistra-robots-cargonizer.php';

        $logistra_cargonizer = new Logistra_Robots_Cargonizer();

        $service_partners = $logistra_cargonizer->get_service_partners($country, $postcode, $carrier);
        $service_partners['carrier'] = $carrier;

        wp_send_json_success($service_partners);
    }

    public static function logistra_get_shipping_method()
    {
        self::check_security();
        $orderId = sanitize_text_field($_REQUEST['orderId']);

        require_once plugin_dir_path(dirname(__FILE__)) . 'includes/class-logistra-robots-order.php';

        $logistra_order = new Logistra_Robots_Order($orderId);
        $consignments = $logistra_order->order_to_consignments();

        $readyConsigments = Logistra_Robots_Backend::create_consignments($consignments);

        $logistra_order->handle_created_consignments($readyConsigments);

        wp_send_json_success(array(
            'orderId' => $orderId,
            'error' => $logistra_order->error,
            'messages' => $logistra_order->messages
        ));
    }


    /* BACKEND METHODS */

    public static function logistra_update_apikey($internal = false)
    {
        self::check_security();
        $value = sanitize_text_field($_REQUEST['value']);

        // Since we are actually updateing the API key to something else we should clear some options. 
        require_once plugin_dir_path(dirname(__FILE__)) . 'includes/class-logistra-robots-helpers.php';
        Logistra_Robots_Helpers::clear_all_options();

        if (!update_option('logistra-robots-apikey', $value, '', false)) {
            wp_send_json_success(array(
                'value' => $value,
                'message' => "API nøkkel oppdatert."
            ));
        }

        wp_send_json_success(array(
            'value' => $value,
            'message' => "API nøkkel oppdatert.",
            "reRender" => true,
        ));
    }

    public static function logistra_update_settings_current_tab($internal = false)
    {
        self::check_security();
        $value = sanitize_text_field($_REQUEST['value']);

        if (!update_option('logistra-robots-settings-current-tab', $value, '', false)) {
            wp_send_json_success(array(
                'value' => $value,
                'message' => "Nåværende fane oppdatert. Ingen endring."
            ));
        }

        wp_send_json_success(array(
            'value' => $value,
            'message' => "Nåværende fane oppdatert."
        ));
    }

    public static function logistra_update_default_printer($internal = false)
    {
        self::check_security();
        $value = sanitize_text_field($_REQUEST['value']);

        if (!update_option('logistra-robots-printer-default', $value, '', false)) {
            wp_send_json_success(array(
                'value' => $value,
                'message' => "Standard printer oppdatert, ingen endring."
            ));
        }

        wp_send_json_success(array(
            'value' => $value,
            'message' => "Standard printer oppdatert."
        ));
    }

    public static function logistra_update_printer_interval($internal = false)
    {
        self::check_security();
        $value = sanitize_text_field($_REQUEST['value']);
        $time = sanitize_text_field($_REQUEST['time']);

        if (!update_option('logistra-robots-printer-interval', $value, '', false)) {
            //
        }
        if (!update_option('logistra-robots-printer-interval-time', $time, '', false)) {
            //
        }

        wp_send_json_success(array(
            'value' => $value,
            'message' => "Printer interval oppdatert."
        ));
    }

    public static function logistra_update_transfer_method($internal = false)
    {
        self::check_security();
        $selectedTransferMethod = sanitize_text_field($_REQUEST['selectedTransferMethod']);
        $selectedTransferTime = sanitize_text_field($_REQUEST['selectedTransferTime']);

        if (!update_option('logistra-robots-selected-transfer-method', $selectedTransferMethod, '', false)) {
            //
        }
        if (!update_option('logistra-robots-selected-transfer-time', $selectedTransferTime, '', false)) {
            //
        }

        wp_send_json_success(array(
            'message' => "Instillinger for fraktinformasjon overføring oppdatert."
        ));
    }

    public static function logistra_update_general_settings($internal = false)
    {
        self::check_security();
        $completeOrder = sanitize_text_field($_REQUEST['completeOrder']);
        $pickupPointCart = sanitize_text_field($_REQUEST['pickupPointCart']);
        $pickupPointCheckout = sanitize_text_field($_REQUEST['pickupPointCheckout']);
        $addOrgNameToOrder = sanitize_text_field($_REQUEST['addOrgNameToOrder']);
        $staticWeightOnOrders = sanitize_text_field($_REQUEST['staticWeightOnOrders']);
        $staticWeightInKg = sanitize_text_field($_REQUEST['staticWeightInKg']);
        $consignmentDescriptionProductNames = sanitize_text_field($_REQUEST['consignmentDescriptionProductNames']);

        if (!update_option('logistra-robots-setting-complete-order', $completeOrder === "true" ? 'yes' : 'no', '', false)) { }
        if (!update_option('logistra-robots-pickuppoint-cart', $pickupPointCart === "true" ? 'yes' : 'no', '', false)) { }
        if (!update_option('logistra-robots-pickuppoint-checkout', $pickupPointCheckout === "true" ? 'yes' : 'no', '', false)) { }
        if (!update_option('logistra-robots-add-org-name-to-order', $addOrgNameToOrder === "true" ? 'yes' : 'no', '', false)) { }
        if (!update_option('logistra-robots-static-weight-on-orders', $staticWeightOnOrders === "true" ? 'yes' : 'no', '', false)) { }
        if (!update_option('logistra-robots-static-weight-in-kg', $staticWeightInKg, '', false)) { }
        if (!update_option('logistra-robots-consignment-description-product-names', $consignmentDescriptionProductNames === "true" ? 'yes' : 'no', '', false)) { }

        wp_send_json_success(array(
            'message' => "Generelle instillinger oppdatert."
        ));
    }

    public static function logistra_update_token($internal = false)
    {
        self::check_security();
        $value = sanitize_text_field($_REQUEST['value']);

        if (!update_option('logistra-robots-token', $value, '', false)) {
            wp_send_json_success(array(
                'value' => $value,
                'message' => "Token oppdatert. Ingen endring."
            ));
        }

        wp_send_json_success(array(
            'value' => $value,
            'message' => "Token oppdatert."
        ));
    }
    public static function logistra_get_token($internal = false)
    {
        self::check_security();

        wp_send_json_success(array(
            'token' => get_option('logistra-robots-token', null),
        ));
    }

    public static function logistra_update_sender($internal = false)
    {
        self::check_security();
        $value = sanitize_text_field($_REQUEST['value']);
        $name = sanitize_text_field($_REQUEST['name']);
        $senders = sanitize_textarea_field($_REQUEST['senders']);
        $message = "";
        // Since we are actually updateing the API key to something else we should clear some options. 
        require_once plugin_dir_path(dirname(__FILE__)) . 'includes/class-logistra-robots-helpers.php';
        Logistra_Robots_Helpers::clear_all_options();

        if (!update_option('logistra-robots-senderid', $value, '', false)) {
            $message .= "Oppdatert logistra avsender. (ingen endring)";
        } else {
            $message .= "Oppdatert logistra avsender.";
        }
        if (!update_option('logistra-robots-sender-name', $name, '', false)) {
            // $message .= "Logistra webshop sender name has same value as before. ";
        }
        if (!update_option('logistra-robots-senders', $senders, '', false)) {
            // $message .= "Logistra webshop senders name has same value as before. ";
        }
        Logistra_Robots_Helpers::clear_all_shipping_method_relations();

        wp_send_json_success(array(
            'value' => $value,
            'message' => $message
        ));
    }

    public static function logistra_update_transport_agreements($internal = false)
    {
        self::check_security();
        $ta = sanitize_textarea_field($_REQUEST['ta']);
        $hash = sanitize_text_field($_REQUEST['hash']);
        $message = "";

        if (!update_option('logistra-robots-transport-agreements', $ta, '', false)) {
            $message .= "Transport avtaler oppdatert. Ingen endring.";
        } else {
            $message .= "Transport avtaler oppdatert.";
        }
        if (!update_option('logistra-robots-transport-agreements-hash', $hash, '', false)) {
            // $message .= "Logistra transport agreements hash has same value as before. ";
        } else {
            // $message .= "Logistra transport agreements hash updated. ";
        }

        wp_send_json_success(array(
            'value' => $hash,
            'message' => $message
        ));
    }

    public static function logistra_update_transport_agreements_hash($internal = false)
    {
        self::check_security();
        $value = sanitize_text_field($_REQUEST['value']);
        $message = "";

        if (!update_option('logistra-robots-transport-agreements-hash', $value, '', false)) {
            //$message .= "Hash av transportprodukter oppdatert. Ingen endring.";
        }

        wp_send_json_success(array(
            'value' => $value,
            'message' => $message,
        ));
    }

    /* Create */
    public static function logistra_create_consignments_for_order()
    {
        self::check_security();
        $orderId = sanitize_text_field($_REQUEST['orderId']);
        $productId = sanitize_text_field($_REQUEST['productId']);
        $transportAgreementId = sanitize_text_field($_REQUEST['transportAgreementId']);

        if ($productId === "null") {
            $productId = null;
        };
        if ($transportAgreementId === "null") {
            $transportAgreementId = null;
        };

        require_once plugin_dir_path(dirname(__FILE__)) . 'includes/class-logistra-robots-helpers.php';
        $required_options_check = Logistra_Robots_Helpers::check_required_options($orderId, $productId);
        if ($required_options_check['error']) {
            wp_send_json_success(array(
                'orderId' => $orderId,
                'error' => true,
                'messages' => array($required_options_check['message'])
            ));
        }

        require_once plugin_dir_path(dirname(__FILE__)) . 'includes/class-logistra-robots-order.php';

        $logistra_order = new Logistra_Robots_Order($orderId);
        $consignments = $logistra_order->order_to_consignments($productId, $transportAgreementId);
        if (empty($consignments)) {
            wp_send_json_success(array(
                'orderId' => $orderId,
                'error' => true,
                'messages' => array("There was no shipping methods on the order.")
            ));
        }
        $createConsignmentResponse = Logistra_Robots_Backend::create_consignments($consignments);

        $logistra_order->handle_created_consignments($createConsignmentResponse);

        wp_send_json_success(array(
            'orderId' => $orderId,
            'error' => $logistra_order->error,
            'messages' => $logistra_order->messages
        ));
    }

    /* Return */
    public static function logistra_return_consignments_for_order()
    {
        self::check_security();
        $orderId = sanitize_text_field($_REQUEST['orderId']);
        $productId = sanitize_text_field($_REQUEST['productId']);
        $transportAgreementId = sanitize_text_field($_REQUEST['transportAgreementId']);

        require_once plugin_dir_path(dirname(__FILE__)) . 'includes/class-logistra-robots-order.php';

        $logistra_order = new Logistra_Robots_Order($orderId);
        $consignments = $logistra_order->order_to_consignments($productId, $transportAgreementId);

        $createConsignmentResponse = Logistra_Robots_Backend::create_consignments($consignments);

        $logistra_order->handle_created_consignments($createConsignmentResponse);

        wp_send_json_success(array(
            'orderId' => $orderId,
            'error' => $logistra_order->error,
            'messages' => $logistra_order->messages
        ));
    }

    public static function logistra_get_printers()
    {
        self::check_security();

        require_once plugin_dir_path(dirname(__FILE__)) . 'includes/class-logistra-robots-cargonizer.php';

        $logistra_cargonizer = new Logistra_Robots_Cargonizer();

        $printers = $logistra_cargonizer->get_printers();

        wp_send_json_success(array(
            'printers' => $printers
        ));
    }

    public static function logistra_get_shipping_methods_all()
    {
        self::check_security();
        $shippingMethodDTO = array();
        if (wc_shipping_enabled()) {
            // New version of woocommerce shipping methods
            $shpping_zones = new WC_Shipping_Zones;
            $zones = $shpping_zones::get_zones();
            if (!empty($zones)) {
                foreach ($zones as $zone) {
                    foreach ($zone['shipping_methods'] as $shipping_method) {
                        array_push($shippingMethodDTO, array(
                            'name' => $zone['zone_name'] . ' - ' . $shipping_method->title,
                            'id' => $shipping_method->id . ':' . $shipping_method->instance_id,
                            'rel' => get_option('logistra-robots-shipping-relation-' . $shipping_method->id . ':' . $shipping_method->instance_id, null),
                            'transportAgreementId' => get_option('logistra-robots-shipping-relation-transport-agreement-' . $shipping_method->id . ':' . $shipping_method->instance_id, null),
                            'transportServices' => get_option('logistra-robots-shipping-relation-services-' . $shipping_method->id . ':' . $shipping_method->instance_id, null),
                            'selectedPrinter' => get_option('logistra-robots-shipping-relation-selected-printer-' . $shipping_method->id . ':' . $shipping_method->instance_id, null),
                            'selectedPrintTime' => get_option('logistra-robots-shipping-relation-selected-print-time-' . $shipping_method->id . ':' . $shipping_method->instance_id, null),
                            'selectedTransferTime' => get_option('logistra-robots-shipping-relation-selected-transfer-time-' . $shipping_method->id . ':' . $shipping_method->instance_id, null),
                        ));
                    }
                }
            }
        } else {
            // Old version of shipping method
            $shipping_methods = WC()->shipping->load_shipping_methods();
            foreach ($shipping_methods as $shipping_method) {
                if (isset($shipping_method->enabled) && 'yes' === $shipping_method->enabled) {
                    array_push($shippingMethodDTO, array(
                        'name' => $shipping_method->method_title . ' - ' . $shipping_method->title,
                        'id' => $shipping_method->id,
                        'rel' => get_option('logistra-robots-shipping-relation-' . $shipping_method->id, null),
                        'transportAgreementId' => get_option('logistra-robots-shipping-relation-transport-agreement-' . $shipping_method->id, null),
                        'transportServices' => get_option('logistra-robots-shipping-relation-services-' . $shipping_method->id, null),
                        'selectedPrinter' => get_option('logistra-robots-shipping-relation-selected-printer-' . $shipping_method->id, null),
                        'selectedPrintTime' =>  get_option('logistra-robots-shipping-relation-selected-print-time-' . $shipping_method->id, null),
                        'selectedTransferTime' =>  get_option('logistra-robots-shipping-relation-selected-transfer-time-' . $shipping_method->id, null),
                    ));
                }
            }
        };

        wp_send_json_success(array(
            'message' => "Get shipping methods",
            'shippingMethods' => $shippingMethodDTO
        ));
    }

    public static function logistra_update_shipping_method_relation($internal = false)
    {
        self::check_security();
        $shippingMethod = sanitize_text_field($_REQUEST['shippingMethod']);
        $transportProduct = sanitize_text_field($_REQUEST['transportProduct']);
        $transportProductName = sanitize_text_field($_REQUEST['transportProductName']);
        $transportAgreementId = sanitize_text_field($_REQUEST['transportAgreementId']);
        $transportProductId = sanitize_text_field($_REQUEST['transportProductId']);
        $transportServicesCommaDelimted = sanitize_text_field($_REQUEST['transportServices']);
        $selectedPrinter = sanitize_text_field($_REQUEST['selectedPrinter']);
        $selectedPrintTime = sanitize_text_field($_REQUEST['selectedPrintTime']);
        $selectedTransferTime = sanitize_text_field($_REQUEST['selectedTransferTime']);

        $message = "";

        if ($transportProduct === "null") {
            $transportProduct = null;
        };
        if ($transportAgreementId === "null") {
            $transportAgreementId = null;
        };
        if ($selectedPrinter === "null") {
            $selectedPrinter = null;
        };
        if ($selectedPrintTime === "null") {
            $selectedPrintTime = null;
        };
        if ($selectedTransferTime === "null") {
            $selectedTransferTime = null;
        };



        // Update with transport product for shipping method instance
        if (!update_option('logistra-robots-shipping-relation-' .  $shippingMethod,  $transportProduct, '', false)) {
            //  $message .=  $transportProductName . " has same value as before (" .  $transportProduct . "). ";
        } else {
            //  $message .=  $transportProductName . " (" .  $shippingMethod . ") now has " .  $transportProduct . ". ";
        };

        // Update with transport product ID for shipping method instance
        if (!update_option('logistra-robots-shipping-relation-product-id-' .  $shippingMethod,  $transportProductId, '', false)) {
            //  $message .=  $transportProductName . " has same value as before (" .  $transportProductId . "). ";
        } else {
            //  $message .=  $transportProductName . " (" .  $shippingMethod . ") now has transport product id " .  $transportProductId . ". ";
        };

        // Update with transport agreement for shipping method instance
        if (!update_option('logistra-robots-shipping-relation-transport-agreement-' .  $shippingMethod,  $transportAgreementId, '', false)) {
            //  $message .=  $transportProductName . " has same transport agreement as before (" .  $transportAgreementId . "). ";
        } else {
            //  $message .=  $transportProductName . " (" .  $shippingMethod . ") now has transport agreement " .  $transportAgreementId . ". ";
        };

        // Update the shipping method relation with serviced
        if (!update_option('logistra-robots-shipping-relation-services-' .  $shippingMethod,  $transportServicesCommaDelimted, '', false)) {
            //  $message .=  $transportProductName . " has same transport agreement as before (" .  $transportAgreementId . "). ";
        } else {
            //  $message .=  $transportProductName . " (" .  $shippingMethod . ") now has shipping relation services " .  $transportAgreementId . ". ";
        };

        // Update the shipping method relation with serviced
        if (!update_option('logistra-robots-shipping-relation-selected-printer-' .  $shippingMethod,  $selectedPrinter, '', false)) {
            //  $message .=  $transportProductName . " has same transport agreement as before (" .  $transportAgreementId . "). ";
        } else {
            //  $message .=  $transportProductName . " (" .  $shippingMethod . ") now has shipping relation services " .  $transportAgreementId . ". ";
        };

        // Update the shipping method relation with serviced
        if (!update_option('logistra-robots-shipping-relation-selected-print-time-' .  $shippingMethod,  $selectedPrintTime, '', false)) {
            //  $message .=  $transportProductName . " has same transport agreement as before (" .  $transportAgreementId . "). ";
        } else {
            //  $message .=  $transportProductName . " (" .  $shippingMethod . ") now has shipping relation services " .  $transportAgreementId . ". ";
        };

        // Update the shipping method relation with serviced
        if (!update_option('logistra-robots-shipping-relation-selected-transfer-time-' .  $shippingMethod,  $selectedTransferTime, '', false)) {
            //  $message .=  $transportProductName . " has same transport agreement as before (" .  $transportAgreementId . "). ";
        } else {
            //  $message .=  $transportProductName . " (" .  $shippingMethod . ") now has shipping relation services " .  $transportAgreementId . ". ";
        };

        $message = "Oppdatert fraktmetode " .  $transportProductName;
        wp_send_json_success(array(
            'message' =>  $message,
        ));
    }

    private static  function check_security()
    {
        check_ajax_referer('randomTextForLogistraIntegration', 'security');
    }
} // End class AJAX
new Ajax();
