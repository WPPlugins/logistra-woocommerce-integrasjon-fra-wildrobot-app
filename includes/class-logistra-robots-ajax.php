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
            'logistra_update_modules' => false,
            'logistra_create_customer_return_order' => true,
            'logistra_update_customer_return_options' => false,
            'logistra_update_apikey' => false,
            'logistra_update_token' => false,
            'logistra_update_settings_current_tab' => false,
            'logistra_update_general_settings' => false,
            'logistra_get_token' => false,
            'logistra_update_sender' => false,
            'logistra_get_shipping_methods_all' => false,
            'logistra_update_transport_products' => false,
            'logistra_update_shipping_method_relation' => false,
            'logistra_create_consignments_for_order' => false,
            'logistra_return_consignments_for_order' => false,
            'logistra_get_printers' => false,
            'logistra_update_wildrobot_username' => false,
            'logistra_update_print_settings' => false,
            'logistra_get_transport_products' => false,
            'logistra_update_return_address' => false,
            'logistra_check_order_for_return' => true,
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

    /* BACKEND METHODS */

    // Settings
    public static function logistra_update_wildrobot_username()
    {
        self::check_security();
        $value = sanitize_text_field($_REQUEST['value']);
        if ($value === "null") {
            $value = null;
        };

        update_option('logistra-robots-wildrobot-username', $value, '', null);

        wp_send_json_success(array(
            'value' => $value,
            'message' => __('Instilling oppdatert.', 'logistra-robots')
        ));
    }

    public static function logistra_update_apikey()
    {
        self::check_security();
        $value = sanitize_text_field($_REQUEST['value']);

        // Since we are actually updateing the API key to something else we should clear some options. 
        // require_once plugin_dir_path(dirname(__FILE__)) . 'includes/class-logistra-robots-helpers.php';
        // Logistra_Robots_Helpers::clear_all_options();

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

    public static function logistra_update_settings_current_tab()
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

    public static function logistra_update_print_settings()
    {
        self::check_security();
        $printerDefault = self::check_field('printerDefault');
        $printerInterval = self::check_field('printerInterval');
        $printerIntervalTime = self::check_field('printerIntervalTime');
        $transferMethod = self::check_field('transferMethod');
        $transferTime = self::check_field('transferTime');



        update_option('logistra-robots-printer-default', $printerDefault, '', false);
        update_option('logistra-robots-printer-interval', $printerInterval, '', false);
        update_option('logistra-robots-printer-interval-time', $printerIntervalTime, '', false);
        update_option('logistra-robots-selected-transfer-method', $transferMethod, '', false);
        update_option('logistra-robots-selected-transfer-time', $transferTime, '', false);


        wp_send_json_success(array(
            'message' => "Fraktinstillinger oppdatert."
        ));
    }

    public static function logistra_update_return_address()
    {
        self::check_security();
        $address1 = self::check_field('address1');
        $address2 = self::check_field('address2');
        $city = self::check_field('city');
        $country = self::check_field('country');
        $postcode = self::check_field('postcode');

        update_option('logistra-robots-return-address-address1', $address1, '', false);
        update_option('logistra-robots-return-address-address2', $address2, '', false);
        update_option('logistra-robots-return-address-city', $city, '', false);
        update_option('logistra-robots-return-address-country', $country, '', false);
        update_option('logistra-robots-return-address-postcode', $postcode, '', false);


        wp_send_json_success(array(
            'message' => "Return addresse oppdatert."
        ));
    }

    public static function logistra_update_general_settings()
    {
        self::check_security();
        $completeOrder = sanitize_text_field($_REQUEST['completeOrder']);
        $sendConsignmentOnCompleteOrder = sanitize_text_field($_REQUEST['sendConsignmentOnCompleteOrder']);
        $pickupPointCart = sanitize_text_field($_REQUEST['pickupPointCart']);
        $pickupPointCheckout = sanitize_text_field($_REQUEST['pickupPointCheckout']);
        $addOrgNameToOrder = sanitize_text_field($_REQUEST['addOrgNameToOrder']);
        $staticWeightOnOrders = sanitize_text_field($_REQUEST['staticWeightOnOrders']);
        $staticWeightInKg = sanitize_text_field($_REQUEST['staticWeightInKg']);
        $consignmentDescriptionProductNames = sanitize_text_field($_REQUEST['consignmentDescriptionProductNames']);
        $useTableRateIntegration = sanitize_text_field($_REQUEST['useTableRateIntegration']);
        $activatedManualPickup = sanitize_text_field($_REQUEST['activatedManualPickup']);
        $freightTrackUrlEmail = sanitize_text_field($_REQUEST['freightTrackUrlEmail']);
        $freeFreightNotice = sanitize_text_field($_REQUEST['freeFreightNotice']);
        $freeFreightAlmostValue = sanitize_text_field($_REQUEST['freeFreightAlmostValue']);

        if (!update_option('logistra-robots-setting-complete-order', $completeOrder === "true" ? 'yes' : 'no', '', false)) {
        }
        if (!update_option('logistra-robots-setting-send-consignment-on-complete-order', $sendConsignmentOnCompleteOrder === "true" ? 'yes' : 'no', '', false)) {
        }
        if (!update_option('logistra-robots-pickuppoint-cart', $pickupPointCart === "true" ? 'yes' : 'no', '', false)) {
        }
        if (!update_option('logistra-robots-pickuppoint-checkout', $pickupPointCheckout === "true" ? 'yes' : 'no', '', false)) {
        }
        if (!update_option('logistra-robots-add-org-name-to-order', $addOrgNameToOrder === "true" ? 'yes' : 'no', '', false)) {
        }
        if (!update_option('logistra-robots-static-weight-on-orders', $staticWeightOnOrders === "true" ? 'yes' : 'no', '', false)) {
        }
        if (!update_option('logistra-robots-static-weight-in-kg', $staticWeightInKg, '', false)) {
        }
        if (!update_option('logistra-robots-consignment-description-product-names', $consignmentDescriptionProductNames === "true" ? 'yes' : 'no', '', false)) {
        }
        if (!update_option('logistra-robots-use-table-rate-integration', $useTableRateIntegration === "true" ? 'yes' : 'no', '', false)) {
        }
        if (!update_option('logistra-robots-activated-manual-pickup', $activatedManualPickup === "true" ? 'yes' : 'no', '', false)) {
        }
        if (!update_option('logistra-robots-freight-track-url-email', $freightTrackUrlEmail === "true" ? 'yes' : 'no', '', false)) {
        }
        if (!update_option('logistra-robots-free-freight-notice', $freeFreightNotice === "true" ? 'yes' : 'no', '', false)) {
        }
        if (!update_option('logistra-robots-free-freight-almost-value', $freeFreightAlmostValue, '', false)) {
        }

        wp_send_json_success(array(
            'message' => "Generelle instillinger oppdatert."
        ));
    }

    public static function logistra_update_token()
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

    public static function logistra_get_token()
    {
        self::check_security();

        wp_send_json_success(array(
            'token' => get_option('logistra-robots-token', null),
        ));
    }

    public static function logistra_update_sender()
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

    public static function logistra_get_transport_products()
    {
        self::check_security();
        $tp = get_option('logistra-robots-transport-agreements', wp_json_encode(new stdClass()));

        wp_send_json_success(array(
            'transportProducts' => $tp,
        ));
    }

    public static function logistra_update_transport_products()
    {
        self::check_security();
        $transportProducts = sanitize_textarea_field($_REQUEST['transportProducts']);

        !update_option('logistra-robots-transport-agreements', $transportProducts, '', false);

        wp_send_json_success(array(
            'value' => "Updated transportProducts",
        ));
    }

    public static function logistra_update_transport_agreements_hash()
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

    public static function logistra_create_consignments_for_order()
    {
        self::check_security();
        $orderId = sanitize_text_field($_REQUEST['orderId']);
        $productId = sanitize_text_field($_REQUEST['productId']);
        $transportAgreementId = sanitize_text_field($_REQUEST['transportAgreementId']);
        $packages = sanitize_text_field($_REQUEST['packages']);
        $overrideWeight = sanitize_text_field($_REQUEST['overrideWeight']);
        $weight = sanitize_text_field($_REQUEST['weight']);
        $length = sanitize_text_field($_REQUEST['length']);
        $width = sanitize_text_field($_REQUEST['width']);
        $height = sanitize_text_field($_REQUEST['height']);

        $productId = $productId === "null" ? null : $productId;
        $transportAgreementId = $transportAgreementId === "null" ? null : $transportAgreementId;
        $packages = $packages === "null" ? null : intval($packages);
        $overrideWeight = $overrideWeight === "null" ? null : $overrideWeight;
        $weight = $weight === "null" ? null : intval($weight);
        $length = $length === "null" ? null : intval($length);
        $width = $width === "null" ? null : intval($width);
        $height = $height === "null" ? null : intval($height);

        $logger = new WC_Logger();
        $context = array('source' => 'logistra-robots');
        $logger->info("Try sending order: " . $orderId . " productId: " . $productId . " transportAgreementId " . $transportAgreementId, $context);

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
        $skip_services = $productId == null ? null : true;
        $consignmentsArray = $logistra_order->order_to_consignments(array(
            "productId" => $productId,
            "transportAgreementId" => $transportAgreementId,
            "packages" => $packages,
            "skipServices" => $skip_services,
            "weight" => $weight,
            "length" => $length,
            "width" => $width,
            "height" => $height,
        ));
        if (empty($consignmentsArray)) {
            wp_send_json_success(array(
                'orderId' => $orderId,
                'error' => true,
                'messages' => array_merge(array("Ingen fraktmetode på ordre eller feil ved forsendelse overstyring."), $logistra_order->messages)
            ));
        }

        foreach ($consignmentsArray as $consignments) {
            $consignment = Logistra_Robots_Backend::create_consignments($consignments);
            $logistra_order->handle_created_consignments($consignment);
        }


        $logger->info("send order error " . wc_print_r($logistra_order->error, true), $context);
        $logger->info("send order message : " . wc_print_r($logistra_order->messages, true), $context);

        wp_send_json_success(array(
            'error' => $logistra_order->error,
            'messages' => $logistra_order->messages
        ));
    }

    public static function logistra_return_consignments_for_order()
    {
        self::check_security();
        $orderId = sanitize_text_field($_REQUEST['orderId']);
        $productId = sanitize_text_field($_REQUEST['productId']);
        $transportAgreementId = sanitize_text_field($_REQUEST['transportAgreementId']);

        require_once plugin_dir_path(dirname(__FILE__)) . 'includes/class-logistra-robots-order.php';

        $logistra_order = new Logistra_Robots_Order($orderId);
        $consignmentsArray = $logistra_order->order_to_consignments(array(
            "productId" => $productId,
            "transportAgreementId" => $transportAgreementId,
            "skipServices" => true,
        ));

        if (empty($consignmentsArray)) {
            wp_send_json_success(array(
                'orderId' => $orderId,
                'error' => true,
                'messages' => array_merge(array("Noe feil med parametre for opprettelse av retur forsendelse."), $logistra_order->messages)
            ));
        }

        foreach ($consignmentsArray as $consignments) {
            $consignment = Logistra_Robots_Backend::create_consignments($consignments);
            $logistra_order->handle_created_consignments($consignment);
        }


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
            $shipping_methodping_zones = new WC_Shipping_Zones;
            $zones = $shipping_methodping_zones::get_zones();
            if (!empty($zones)) {
                foreach ($zones as $zone) {
                    foreach ($zone['shipping_methods'] as $shipping_method) {
                        // Only table-rate
                        if (get_option('logistra-robots-use-table-rate-integration') == "yes" && $shipping_method->id === "table_rate") {
                            $rates = $shipping_method->get_shipping_rates();
                            foreach ($rates as $rate) {
                                if ($rate->rate_label == "") {
                                    break;
                                }
                                $instance_id = $shipping_method->instance_id . '#' . $rate->rate_label;
                                array_push($shippingMethodDTO, array(
                                    'name' => $zone['zone_name'] . ' - ' . $shipping_method->title . ' # ' . $rate->rate_label,
                                    'id' => $shipping_method->id . ':' . $instance_id,
                                    'rel' => get_option('logistra-robots-shipping-relation-identifier' . $shipping_method->id . ':' . $instance_id, null),
                                    'transportAgreementId' => get_option('logistra-robots-shipping-relation-transport-agreement-' . $shipping_method->id . ':' . $instance_id, null),
                                    'transportServices' => get_option('logistra-robots-shipping-relation-services-' . $shipping_method->id . ':' . $instance_id, null),
                                    'selectedPrinter' => get_option('logistra-robots-shipping-relation-selected-printer-' . $shipping_method->id . ':' . $instance_id, null),
                                    'selectedPrintTime' => get_option('logistra-robots-shipping-relation-selected-print-time-' . $shipping_method->id . ':' . $instance_id, null),
                                    'selectedTransferTime' => get_option('logistra-robots-shipping-relation-selected-transfer-time-' . $shipping_method->id . ':' . $instance_id, null),
                                ));
                            }
                            continue;
                        } else {
                            array_push($shippingMethodDTO, array(
                                'name' => $zone['zone_name'] . ' - ' . $shipping_method->title,
                                'id' => $shipping_method->id . ':' . $shipping_method->instance_id,
                                'rel' => get_option('logistra-robots-shipping-relation-identifier' . $shipping_method->id . ':' . $shipping_method->instance_id, null),
                                'transportAgreementId' => get_option('logistra-robots-shipping-relation-transport-agreement-' . $shipping_method->id . ':' . $shipping_method->instance_id, null),
                                'transportServices' => get_option('logistra-robots-shipping-relation-services-' . $shipping_method->id . ':' . $shipping_method->instance_id, null),
                                'selectedPrinter' => get_option('logistra-robots-shipping-relation-selected-printer-' . $shipping_method->id . ':' . $shipping_method->instance_id, null),
                                'selectedPrintTime' => get_option('logistra-robots-shipping-relation-selected-print-time-' . $shipping_method->id . ':' . $shipping_method->instance_id, null),
                                'selectedTransferTime' => get_option('logistra-robots-shipping-relation-selected-transfer-time-' . $shipping_method->id . ':' . $shipping_method->instance_id, null),
                            ));
                        }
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
                        'rel' => get_option('logistra-robots-shipping-relation-identifier' . $shipping_method->id, null),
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

    public static function logistra_update_shipping_method_relation()
    {
        self::check_security();
        $shippingMethod = sanitize_text_field($_REQUEST['shippingMethod']);
        $transportProductIdentifier = sanitize_text_field($_REQUEST['transportProductIdentifier']);
        $transportProductCarrier = sanitize_text_field($_REQUEST['transportProductCarrier']);
        $transportAgreementId = sanitize_text_field($_REQUEST['transportAgreementId']);
        // $transportProductId = sanitize_text_field($_REQUEST['transportProductId']);
        $transportServicesCommaDelimted = sanitize_text_field($_REQUEST['transportServices']);
        $selectedPrinter = sanitize_text_field($_REQUEST['selectedPrinter']);
        $selectedPrintTime = sanitize_text_field($_REQUEST['selectedPrintTime']);
        $selectedTransferTime = sanitize_text_field($_REQUEST['selectedTransferTime']);

        $message = "";

        if ($transportProductIdentifier === "null") {
            $transportProductIdentifier = null;
        };
        if ($transportProductCarrier === "null") {
            $transportProductCarrier = null;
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

        !update_option('logistra-robots-shipping-relation-identifier' .  $shippingMethod,  $transportProductIdentifier, '', false);
        !update_option('logistra-robots-shipping-relation-carrier' .  $shippingMethod,  $transportProductCarrier, '', false);
        // !update_option('logistra-robots-shipping-relation-product-id-' .  $shippingMethod,  $transportProductId, '', false);
        !update_option('logistra-robots-shipping-relation-transport-agreement-' .  $shippingMethod,  $transportAgreementId, '', false);
        !update_option('logistra-robots-shipping-relation-services-' .  $shippingMethod,  $transportServicesCommaDelimted, '', false);
        !update_option('logistra-robots-shipping-relation-selected-printer-' .  $shippingMethod,  $selectedPrinter, '', false);
        !update_option('logistra-robots-shipping-relation-selected-print-time-' .  $shippingMethod,  $selectedPrintTime, '', false);
        !update_option('logistra-robots-shipping-relation-selected-transfer-time-' .  $shippingMethod,  $selectedTransferTime, '', false);


        return self::logistra_get_shipping_methods_all();
    }

    public static function logistra_update_customer_return_options()
    {
        self::check_security();
        $customerReturnMethodsEncoded = sanitize_textarea_field($_REQUEST['customerReturnMethods']);
        $customerReturnMethodsEncode2 = stripcslashes($customerReturnMethodsEncoded);
        $customerReturnMethods = json_decode($customerReturnMethodsEncode2);

        foreach ($customerReturnMethods as $key => $customerReturnMethod) {
            if (property_exists($customerReturnMethod, 'productId')) {
                $customerReturnMethods[$key]->productId = intval($customerReturnMethod->productId);
            }
            if (!property_exists($customerReturnMethod, 'productId') || intval($customerReturnMethod->productId) <= 0) {
                $query = new WC_Product_Query();
                $query->set('name', "Retur produkt - " . $customerReturnMethod->identifier);
                $products = $query->get_products();
                if (empty($products)) {
                    $args = array(
                        'post_author' => get_current_user(),
                        'post_content' => 'Retur produkt for ' . $customerReturnMethod->identifier,
                        'post_status' => "Publish", // (Draft | Pending | Publish)
                        'post_title' => "Retur produkt - " . $customerReturnMethod->identifier,
                        'post_parent' => '',
                        'post_type' => "product"
                    );

                    // Create a simple WooCommerce product
                    $post_id = wp_insert_post(apply_filters('logistra-robots-create-return-product', $args));

                    // Setting the product type
                    wp_set_object_terms($post_id, 'simple', 'product_type');

                    // Setting the product price
                    update_post_meta($post_id, '_price', -80);
                    update_post_meta($post_id, '_regular_price', -80);
                    update_post_meta($post_id, '_tax_status', "taxable");
                    // update_post_meta($post_id, '_visibility', '_visibility_hidden');
                    //Set product hidden: 
                    $terms = array('exclude-from-catalog', 'exclude-from-search');
                    wp_set_object_terms($post_id, $terms, 'product_visibility');
                    $customerReturnMethods[$key]->productId = $post_id;
                } else if (count($products) == 1) {
                    $customerReturnMethods[$key]->productId = $products[0]->id;
                } else {
                    wp_send_json_success(array(
                        "error" => true,
                        'messages' => array("Feil ved å finne retur produkt for transportprodukt."),
                    ));
                }
            }
        }


        update_option('logistra-robots-customer-return-methods', $customerReturnMethods);

        wp_send_json_success(array(
            'messages' => array("Oppdatert kunde retur instillinger"),
        ));
    }

    public static function logistra_update_modules()
    {
        self::check_security();
        $modulesEncoded = sanitize_textarea_field($_REQUEST['modules']);
        $modulesEncoded2 = stripcslashes($modulesEncoded);
        $modules = json_decode($modulesEncoded2);

        update_option('logistra-robots-modules', json_encode($modules));

        wp_send_json_success(array(
            'value' => "Oppdatert moduler",
            'modules' => $modules
        ));
    }

    /* PUBLIC METHODS */

    public static function logistra_get_service_partners()
    {
        self::check_security();
        $shipping_method = sanitize_text_field($_REQUEST['shippingMethod']);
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

        $transient_name = 'logistra-robots-service-partner-response-' . $country . '-' . $postcode . '-' . $shipping_method;
        $transient = get_transient($transient_name);
        if (false === $transient || "" === $transient) {
            require_once plugin_dir_path(dirname(__FILE__)) . 'includes/class-logistra-robots-helpers.php';
            $shipping = Logistra_Robots_Helpers::get_method_and_instance_from_shipping_method($shipping_method);
            $carrier = Logistra_Robots_Helpers::get_carrier_for_shipment_method($shipping['method_id'], $shipping['instance_id']);
            $transport_product_indetifier = Logistra_Robots_Helpers::get_transport_product_indetifier_for_shipping_method($shipping['method_id'], $shipping['instance_id']);
            $transport_product_agreement = Logistra_Robots_Helpers::get_transport_agreement_for_shipping_method($transport_product_indetifier);
            if ($transport_product_agreement["service_partner_possible"]) {
                require_once plugin_dir_path(dirname(__FILE__)) . 'includes/class-logistra-robots-cargonizer.php';

                $logistra_cargonizer = new Logistra_Robots_Cargonizer();

                $service_partners = $logistra_cargonizer->get_service_partners($country, $postcode, $carrier);
                $service_partners['carrier'] = $carrier;

                $response = array_merge($service_partners, array(
                    "status" => 1,
                    "message" => "Hentet utleveringsteder."
                ));
            } else {
                $response = array(
                    "status" => 2,
                    "message" => "Fraktmetode og transport trenger ikke utleveringsted."
                );
            }
            set_transient($transient_name, $response, 7 * DAY_IN_SECONDS);
        } else {
            $response = $transient;
        }
        wp_send_json_success($response);
    }

    public static function logistra_check_order_for_return()
    {
        self::check_security();
        $orderId = sanitize_text_field($_REQUEST['orderId']);
        $email = sanitize_text_field($_REQUEST['email']);

        require_once plugin_dir_path(dirname(__FILE__)) . 'includes/class-logistra-robots-utils-public.php';
        $response = Logistra_Robots_Utils_Public::customer_can_create_return($orderId, $email);
        if ($response["error"]) {
            return wp_send_json_success($response);
        }

        $order = wc_get_order($orderId);
        $products = $order->get_items();
        $productsDataToReturn = array();
        foreach ($products as $product) {
            array_push(
                $productsDataToReturn,
                $product->get_data()
            );
        }

        wp_send_json_success(array_merge($response, array('products' => $productsDataToReturn)));
    }

    public static function logistra_create_customer_return_order()
    {
        self::check_security();
        $email = sanitize_textarea_field($_REQUEST['email']);
        $orderId = sanitize_textarea_field($_REQUEST['orderId']);
        $returnProductsEncoded = sanitize_textarea_field($_REQUEST['returnProducts']);
        $returnProductsStripped = stripcslashes($returnProductsEncoded);
        $returnProducts = json_decode($returnProductsStripped);
        $returnMethodId = sanitize_textarea_field($_REQUEST['returnMethodId']);

        require_once plugin_dir_path(dirname(__FILE__)) . 'includes/class-logistra-robots-utils-public.php';
        $response = Logistra_Robots_Utils_Public::customer_can_create_return($orderId, $email);
        if ($response["error"]) {
            return wp_send_json_success($response);
        }

        // Check for valid return method
        $returnMethods = get_option('logistra-robots-customer-return-methods', array());
        $returnMethod = false;
        foreach ($returnMethods as $_returnMethod) {
            if ($_returnMethod->id == $returnMethodId) {
                $returnMethod = $_returnMethod;
            }
        }
        if (!$returnMethod) {
            wp_send_json_success(array_merge($response, array(
                'error' => true,
                'messages' => array_merge($response['messages'], array("Fant ikke retur frakt metoden på serveren."))
            )));
        }
        $customerReturnCount = intval(get_post_meta($orderId, 'logistra-robots-customer-return-count', true));
        $customerReturnCountLimit = 100;
        if ($customerReturnCount > $customerReturnCountLimit) {
            wp_send_json_success(array_merge($response, array(
                'error' => true,
                'messages' => array_merge($response['messages'], array("Det er allerede opprettet flere enn " . $customerReturnCountLimit . " på denne ordren."))
            )));
        }


        // Update order with info
        $order = wc_get_order($orderId);
        $orderNoteText = "### Kunde retur bestilt ###";
        $orderNoteText .= '</br></br>';
        $orderNoteText .= 'Frakt: <b>' . $returnMethod->text . "</b>";
        $orderNoteText .= '</br></br>';
        foreach ($returnProducts as $product) {
            if ($product->return) {
                $orderNoteText .=  "<b>" . sanitize_textarea_field($product->name) . "</b>"  . '</br>';
                $orderNoteText .=  "&nbsp; Antall: " . sanitize_textarea_field($product->quantity) . " / " . sanitize_textarea_field($product->quantityOrdered)  . '</br>';
                $orderNoteText .=  "&nbsp; Årsak:  " . sanitize_textarea_field($product->reason) . '</br>';
                if ($product->message != "") {
                    $orderNoteText .=  "&nbsp; Melding: " . sanitize_textarea_field($product->message) . '</br>';
                }
                $orderNoteText .= '</br></br>';
            }
        }
        $orderNoteText .= "";


        // Calcualte weight
        $weight    = 0;
        foreach ($order->get_items() as $item) {
            if ($item['product_id'] > 0) {
                $toBeReturned = false;
                foreach ($returnProducts as $_returnProduct) {
                    if ($_returnProduct->id === $item->get_id() && $_returnProduct->return) {
                        $toBeReturned = $_returnProduct;
                    }
                }
                if ($toBeReturned) {
                    $_product = $order->get_product_from_item($item);
                    if (!is_object($_product)) continue; // skip virtual products
                    if (!$_product->is_virtual()) {
                        $product_weight = $_product->get_weight();
                        if ($product_weight) {
                            $weight += $product_weight * $toBeReturned->quantity;
                        }
                    }
                }
            }
        }
        if ($weight > 0) $weight = $weight;
        $weight = apply_filters('logistra_robots_set_order_weight', round($weight, 3, PHP_ROUND_HALF_DOWN), $order->get_id());
        $orderNoteText .= 'Vekt: <b>' . $weight . "</b>" . "</br>";

        $services = "";
        if ($_returnMethod->identifier === "dhl_domestic_express") {
            $services = array("dhl_express_return");
        }

        // Make call to Cargonizer
        require_once plugin_dir_path(dirname(__FILE__)) . 'includes/class-logistra-robots-helpers.php';
        $transportAgreement = Logistra_Robots_Helpers::get_transport_agreement_for_shipping_method($returnMethod->identifier);
        $transportAgreementId = $transportAgreement["ta_id"];
        require_once plugin_dir_path(dirname(__FILE__)) . 'includes/class-logistra-robots-order.php';
        $logistra_order = new Logistra_Robots_Order($orderId);
        $consignmentsArray = $logistra_order->order_to_consignments(array(
            "productId" => $returnMethod->identifier,
            "transportAgreementId" => $transportAgreementId,
            "skipServices" => true,
            "transportDescription" => "Retur på kundeordre:" . $orderId,
            "manual" => true,
            "weight" => $weight,
            "consigneeMessage" => "Retur bestilt av kunde.",
            "emailreturnLabel" => true,
            "return" => true,
            "autoTransfer" => Logistra_Robots_Utils_Public::is_test() ? false : true,
            "services" => $services,
            "printer" => "9999998"
        ));
        if (empty($consignmentsArray)) {
            wp_send_json_success(array_merge($response, array(
                'error' => true,
                'messages' => array_merge($response['messages'], array("Kunne ikke opprette retur etikette."))
            )));
        }

        $consignmentResults = array();
        $trackingLinks = array();
        $labelLinks = array();
        foreach ($consignmentsArray as $consignments) {
            $consignment = Logistra_Robots_Backend::create_consignments($consignments);
            // fail

            if (!$consignment) {
                wp_send_json_success(array_merge($response, array(
                    'error' => true,
                    'messages' => array_merge($response['messages'], array("Ingen respons ved opprettelse av etikett."))
                )));
            }

            if (property_exists($consignment, 'error')) {
                $messages = array();
                if (is_string($consignment->error)) {
                    array_push($messages, $consignment->error);
                } else if (is_array($consignment->error)) {
                    foreach ($consignment->error as $error) {
                        array_push($messages, $error);
                    }
                }
                wp_send_json_success(array_merge($response, array(
                    'error' => true,
                    'messages' => array_merge($response['messages'], $messages)
                )));
            }

            // success
            $consignmentId = property_exists($consignment, 'number') ? $consignment->{'number'} : "NO NUMBER FOUND";
            $consignmentResults[$consignmentId] = array(
                "label" => "",
                "tracking" => "",
                "net" => "",
                "gross" => "",
            );
            $consignmentResults[$consignmentId]['label'] = property_exists($consignment, 'consignment-pdf') ? $consignment->{'consignment-pdf'} : "Not found";
            $consignmentResults[$consignmentId]['tracking'] = property_exists($consignment, 'tracking-url') ? $consignment->{'tracking-url'} : "Not found";
            $consignmentResults[$consignmentId]['net'] = property_exists($consignment, 'net') ? $consignment->{'net'} : "Not found";
            $consignmentResults[$consignmentId]['gross'] = property_exists($consignment, 'gross') ? $consignment->{'gross'} : "Not found";

            update_post_meta($orderId, 'logistra-robots-customer-return-label-' . $consignmentId, $consignmentResults[$consignmentId]['label']);
            update_post_meta($orderId, 'logistra-robots-customer-return-tracking-' . $consignmentId, $consignmentResults[$consignmentId]['tracking']);
            update_post_meta($orderId, 'logistra-robots-customer-return-net-' . $consignmentId, $consignmentResults[$consignmentId]['net']);
            update_post_meta($orderId, 'logistra-robots-customer-return-gross-' . $consignmentId, $consignmentResults[$consignmentId]['gross']);
            $orderNoteText .= 'Label: <a href=' . $consignmentResults[$consignmentId]['label'] . ' target="_blank">Klikk her</a>' . "</br>";;
            $orderNoteText .= 'Sporing: <a href=' . $consignmentResults[$consignmentId]['tracking'] . ' target="_blank">Klikk her</a>' . "</br>";;
            $orderNoteText .= 'Net: <span>' . $consignmentResults[$consignmentId]['net']  . "</span>" . "</br>";;
            $orderNoteText .= 'Gross: <span>' . $consignmentResults[$consignmentId]['gross'] . "</span>" . "</br>";;
            array_push($trackingLinks, $consignmentResults[$consignmentId]['tracking']);
            array_push($labelLinks, $consignmentResults[$consignmentId]['label']);
        }

        // Update data and que emails
        update_post_meta($orderId, 'logistra-robots-customer-return-status', "created");
        update_post_meta($orderId, 'logistra-robots-customer-return-count', $customerReturnCount + 1);






        // $shop_base_tax_rate = WC_Tax::get_shop_base_rate();
        // $tax_classes = WC_Tax::get_tax_classes();
        $return_product_args = array(
            "quantity" => 1,
            // "total" => 150,
        );
        if ($consignmentResults[$consignmentId]['net'] > 0) {
            array_merge($return_product_args, array(
                "subtotal" => -1 * abs($consignmentResults[$consignmentId]['net']),
            ));
        }
        if ($consignmentResults[$consignmentId]['gross'] > 0) {
            array_merge($return_product_args, array(
                "total" => -1 *  abs($consignmentResults[$consignmentId]['gross']),
            ));
        }
        $product = new WC_Product($returnMethod->productId);
        try {
            $item_id = $order->add_product($product, 1, $return_product_args);

            // if ($item_id) {
            //     wc_add_order_item_meta($item_id, '_line_total', -150);
            //     wc_add_order_item_meta($item_id, '_line_subtotal', -150);
            //     wc_add_order_item_meta($item_id, '_line_tax', -10);
            //     wc_add_order_item_meta($item_id, '_line_subtotal_tax', -10);
            // }
            // wc_add_order_item_meta($order_item_id, '_tax_class', $shop_base_tax_rate[1]["label"]);
            $order->calculate_taxes();
        } catch (Exception $e) {
            $orderNoteText .= '</br></br> Error when adding return product:' . $e->getMessage() . "</br></br>";;
        }





        $email_args = array(
            "orderId" => $orderId,
            "return_method" => $returnMethod->text,
            "return_products" => $returnProducts,
            "trackingLinks" => $trackingLinks,
        );

        // If one need to debug this action,scedule it 10 min ahead in time. Go into Woocommerce - Status - Scheduled actions and run it from there.
        // WC()->queue()->schedule_single(strtotime("+10 min"), 'trigger_customer_return_woocommerce_email', array($orderId, $email_args), $group = '');
        WC()->queue()->add('trigger_customer_return_woocommerce_email', array($email_args),  $group = 'logistra-robots-customer-return');


        $order->add_order_note($orderNoteText, 0, true);

        wp_send_json_success(array(
            'error' => false,
            'messages' => array(__('Retur opprettet, sjekk din epost.', 'logistra-robots')),
        ));
    }

    // I dont think this is used
    public static function logistra_get_shipping_method()
    {
        self::check_security();
        $orderId = sanitize_text_field($_REQUEST['orderId']);

        require_once plugin_dir_path(dirname(__FILE__)) . 'includes/class-logistra-robots-order.php';

        $logistra_order = new Logistra_Robots_Order($orderId);
        $consignmentsArray = $logistra_order->order_to_consignments(array());

        if (empty($consignmentsArray)) {
            wp_send_json_success(array(
                'orderId' => $orderId,
                'error' => true,
                'messages' => array_merge(array("Noe feil med parametre for opprettelse av forsendelse."), $logistra_order->messages)
            ));
        }

        foreach ($consignmentsArray as $consignments) {
            $consignment = Logistra_Robots_Backend::create_consignments($consignments);
            $logistra_order->handle_created_consignments($consignment);
        }

        wp_send_json_success(array(
            'orderId' => $orderId,
            'error' => $logistra_order->error,
            'messages' => $logistra_order->messages
        ));
    }

    /* PRIVATE METHODS */

    private static function check_security()
    {
        check_ajax_referer('randomTextForLogistraIntegration', 'security');
    }

    private static function check_field($requestVariableName)
    {
        $variable = sanitize_text_field($_REQUEST[$requestVariableName]);
        if ($variable === "null" || $variable === "undefined" || $variable === "") {
            $variable = null;
        };
        if ($variable === "true") {
            $variable = 'yes';
        };
        if ($variable === "false") {
            $variable = 'no';
        };
        return $variable;
    }
} // End class AJAX
new Ajax();
