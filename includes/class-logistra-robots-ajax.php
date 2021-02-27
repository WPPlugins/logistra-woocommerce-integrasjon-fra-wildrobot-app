<?php

class Ajax
{
    public function __construct()
    {
        self::init();
    }

    public static function init()
    {
        add_action('init', [__CLASS__, 'define_ajax'], 0);
        add_action('template_redirect', [__CLASS__, 'do_wc_ajax'], 0);
        self::add_ajax_events();
    }

    public static function get_endpoint($request = '')
    {
        return esc_url_raw(
            add_query_arg(
                'wc-ajax',
                $request,
                remove_query_arg([
                    'remove_item',
                    'add-to-cart',
                    'added-to-cart',
                ])
            )
        );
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
        @header(
            'Content-Type: text/html; charset=' . get_option('blog_charset')
        );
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
        $ajax_events = [
            'logistra_update_customer_return_settings' => false,
            'logistra_update_modules' => false,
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
            'logistra_get_printers' => false,
            'logistra_update_wildrobot_username' => false,
            'logistra_update_print_settings' => false,
            'logistra_get_transport_products' => false,
            'logistra_update_return_address' => false,
            'logistra_create_consignment' => false,
            'logistra_get_consignment_defaults' => false,
            'logistra_check_order_for_return' => true,
            'logistra_get_service_partners' => true,
            'logistra_create_customer_return_order' => true,
            'logistra_print_picklist' => false,
            'logistra_complete_picked_order' => true,
            'logistra_update_picklist_settings' => false,
            'logistra_get_pages' => false,
            'logistra_update_shipping_method_relation_return_label' => false,
            'logistra_get_return_label_settings' => false,
            'logistra_get_user_printer' => false,
            'logistra_set_user_printer' => false,
            'logistra_get_shipping_method_relation_export_settings' => false,
            'logistra_update_shipping_method_relation_export_settings' => false,
            'logistra_get_shipping_method_relation_priority_settings' => false,
            'logistra_update_shipping_method_relation_priority_settings' => false,
        ];
        foreach ($ajax_events as $ajax_event => $nopriv) {
            add_action('wp_ajax_woocommerce_' . $ajax_event, [
                __CLASS__,
                $ajax_event,
            ]);
            if ($nopriv) {
                add_action('wp_ajax_nopriv_woocommerce_' . $ajax_event, [
                    __CLASS__,
                    $ajax_event,
                ]);
                // WC AJAX can be used for frontend ajax requests
                add_action('wc_ajax_' . $ajax_event, [__CLASS__, $ajax_event]);
            }
        }
    }

    /* BACKEND METHODS */

    public static function logistra_get_pages()
    {
        self::check_security();

        $pages = get_pages();
        wp_send_json_success([
            'error' => false,
            'messages' => [__('Fant data.', 'logistra-robots')],
            'pages' => $pages
        ]);
    }

    public static function logistra_print_picklist()
    {
        self::check_security();
        try {
            $orderId = self::check_field('orderId');

            require_once plugin_dir_path(dirname(__FILE__)) .
                'includes/class-logistra-robots-utils.php';
            require_once plugin_dir_path(dirname(__FILE__)) .
                'includes/class-logistra-robots-backend.php';
            // require_once plugin_dir_path(dirname(__FILE__)) .
            //     'includes/class-logistra-robots-consignment.php';
            if (empty($orderId)) {
                throw new Exception(__('Må ha ordre id for å generere plukkliste.', 'logistra-robots'));
            }
            // $default_consignment_args = $args = [
            //     "orderId" => $orderId,
            //     "verification" => "no",
            // ];
            // Send data about picklist and let server generate
            // $output = Logistra_Robots_Consignment::create_consignment_with_shipping_method($default_consignment_args);
            // $consignment_data = Logistra_Robots_Consignment::create_json_consignment($output);
            // $picklist_data = Logistra_Robots_Utils::create_picklist_json($orderId, $consignment_data);
            // $picklist_res = Logistra_Robots_Backend::generate_picklist($picklist_data);

            // change layout and style on packing-slip so it fits printer.
            add_filter('wpo_wcpdf_paper_format', [Logistra_Robots_Admin::class, 'wcpdf_custom_mm_page_size'], 10, 2);
            add_action('wpo_wcpdf_custom_styles', [Logistra_Robots_Admin::class, 'wpo_wcpdf_custom_styles'], 10, 2);
            // Create and send a ready PDF picklist for print
            $pdf = Logistra_Robots_Utils::create_picklist_pdf($orderId);
            $picklist_res = Logistra_Robots_Backend::create_picklist($pdf, get_option("logistra-robots-picklist-printer"));


            wp_send_json_success([
                'error' => false,
                'messages' => [__('Oppdatert.', 'logistra-robots')],
                'picklist_data' => $picklist_data,
                'picklist_res' => $picklist_res
            ]);
        } catch (\Throwable $error) {
            wp_send_json_success([
                'error' => true,
                'messages' => [$error->getMessage()],
            ]);
        }
    }
    public static function logistra_update_picklist_settings()
    {
        self::check_security();
        $picklistActive = self::check_field('picklistActive');
        $picklistPrinter = self::check_field('picklistPrinter');
        $picklistShowDescription = self::check_field('picklistShowDescription');
        $picklistPage = self::check_field('picklistPage');

        update_option('logistra-robots-picklist-active', $picklistActive);
        update_option('logistra-robots-picklist-printer', $picklistPrinter);
        update_option('logistra-robots-picklist-show-description', $picklistShowDescription);
        update_option('logistra-robots-picklist-page', $picklistPage);

        wp_send_json_success([
            'error' => false,
            'messages' => [__('Oppdatert.', 'logistra-robots')],
        ]);
    }
    public static function logistra_update_wildrobot_username()
    {
        self::check_security();
        $value = self::check_field('value');

        update_option('logistra-robots-wildrobot-username', $value, '', null);

        wp_send_json_success([
            'error' => false,
            'messages' => [__('Oppdatert.', 'logistra-robots')],
        ]);
    }

    public static function logistra_update_apikey()
    {
        self::check_security();
        $value = self::check_field('value');

        update_option('logistra-robots-apikey', $value, '', false);

        wp_send_json_success([
            'error' => false,
            'messages' => [__('Oppdatert.', 'logistra-robots')],
        ]);
    }

    public static function logistra_update_settings_current_tab()
    {
        self::check_security();
        $value = self::check_field('value');

        update_option(
            'logistra-robots-settings-current-tab',
            $value
        );

        wp_send_json_success([
            'error' => false,
            'messages' => 'Nåværende fane oppdatert.',
        ]);
    }

    public static function logistra_update_print_settings()
    {
        self::check_security();
        $printerDefault = self::check_field('printerDefault');
        $printerInterval = self::check_field('printerInterval');
        $printerIntervalTime = self::check_field('printerIntervalTime');
        $transferMethod = self::check_field('transferMethod');
        $transferTime = self::check_field('transferTime');

        update_option(
            'logistra-robots-printer-default',
            $printerDefault
        );
        update_option(
            'logistra-robots-printer-interval',
            $printerInterval
        );
        update_option(
            'logistra-robots-printer-interval-time',
            $printerIntervalTime
        );
        update_option(
            'logistra-robots-selected-transfer-method',
            $transferMethod
        );
        update_option(
            'logistra-robots-selected-transfer-time',
            $transferTime
        );

        wp_send_json_success([
            'error' => false,
            'messages' => 'Fraktinnstillinger oppdatert.',
        ]);
    }

    public static function logistra_update_return_address()
    {
        self::check_security();
        $address1 = self::check_field('address1');
        $address2 = self::check_field('address2');
        $city = self::check_field('city');
        $country = self::check_field('country');
        $postcode = self::check_field('postcode');

        // TODO : Possible to delete return address settings
        // delete_option('logistra-robots-return-address-address1');
        // delete_option('logistra-robots-return-address-address2');
        // delete_option('logistra-robots-return-address-city');
        // delete_option('logistra-robots-return-address-country');
        // delete_option('logistra-robots-return-address-postcode');

        update_option(
            'logistra-robots-return-address-address1',
            $address1,
            '',
            false
        );
        update_option(
            'logistra-robots-return-address-address2',
            $address2,
            '',
            false
        );
        update_option('logistra-robots-return-address-city', $city, '', false);
        update_option(
            'logistra-robots-return-address-country',
            $country,
            '',
            false
        );
        update_option(
            'logistra-robots-return-address-postcode',
            $postcode,
            '',
            false
        );

        wp_send_json_success([
            'error' => false,
            'messages' => [__('Oppdatert.', 'logistra-robots')],
        ]);
    }

    public static function logistra_update_general_settings()
    {
        self::check_security();
        $completeOrder = self::check_field('completeOrder');
        $completeOrderToStatus = self::check_field('completeOrderToStatus');
        $sendConsignmentOnCompleteOrder = self::check_field(
            'sendConsignmentOnCompleteOrder'
        );
        $pickupPointCart = self::check_field('pickupPointCart');
        $pickupPointCheckout = self::check_field('pickupPointCheckout');
        $addOrgNameToOrder = self::check_field('addOrgNameToOrder');
        $staticWeightOnOrders = self::check_field('staticWeightOnOrders');
        $staticWeightInKg = self::check_field('staticWeightInKg');
        $consignmentDescriptionProductNames = self::check_field(
            'consignmentDescriptionProductNames'
        );
        $useTableRateIntegration = self::check_field('useTableRateIntegration');
        $activatedManualPickup = self::check_field('activatedManualPickup');
        $freightTrackUrlEmail = self::check_field('freightTrackUrlEmail');
        $freeFreightAlmostValue = self::check_field('freeFreightAlmostValue');
        $freeFreightNotice = self::check_field('freeFreightNotice');
        $fallbackFreightProduct = self::check_field('fallbackFreightProduct');
        $calculateVolume = self::check_field('calculateVolume');

        update_option('logistra-robots-setting-complete-order', $completeOrder);
        update_option('logistra-robots-setting-complete-order-to-status', $completeOrderToStatus);
        update_option(
            'logistra-robots-setting-send-consignment-on-complete-order',
            $sendConsignmentOnCompleteOrder
        );
        update_option('logistra-robots-pickuppoint-cart', $pickupPointCart);
        update_option(
            'logistra-robots-pickuppoint-checkout',
            $pickupPointCheckout
        );
        update_option(
            'logistra-robots-add-org-name-to-order',
            $addOrgNameToOrder
        );
        update_option(
            'logistra-robots-static-weight-on-orders',
            $staticWeightOnOrders
        );
        update_option('logistra-robots-static-weight-in-kg', $staticWeightInKg);
        update_option(
            'logistra-robots-consignment-description-product-names',
            $consignmentDescriptionProductNames
        );
        update_option(
            'logistra-robots-use-table-rate-integration',
            $useTableRateIntegration
        );
        update_option(
            'logistra-robots-activated-manual-pickup',
            $activatedManualPickup
        );
        update_option(
            'logistra-robots-freight-track-url-email',
            $freightTrackUrlEmail
        );
        update_option(
            'logistra-robots-free-freight-notice',
            $freeFreightNotice
        );
        update_option(
            'logistra-robots-free-freight-almost-value',
            $freeFreightAlmostValue
        );
        update_option(
            'logistra-robots-fallback-freight-product',
            $fallbackFreightProduct
        );
        update_option(
            'logistra-robots-calculate-volume',
            $calculateVolume
        );

        wp_send_json_success([
            'error' => false,
            'messages' => [__('Oppdatert.', 'logistra-robots')],
        ]);
    }
    public static function logistra_update_customer_return_settings()
    {
        self::check_security();
        $returnDaysDeadline = self::check_field('returnDaysDeadline');

        update_option('logistra-robots-setting-customer-return-days-deadline', $returnDaysDeadline);

        wp_send_json_success([
            'error' => false,
            'messages' => [__('Oppdatert.', 'logistra-robots')],
        ]);
    }

    public static function logistra_update_token()
    {
        self::check_security();
        $value = self::check_field('value');

        update_option('logistra-robots-token', $value, '', false);

        wp_send_json_success([
            'error' => false,
            'messages' => [__('Oppdatert.', 'logistra-robots')],
        ]);
    }

    public static function logistra_get_token()
    {
        self::check_security();

        wp_send_json_success([
            'error' => false,
            'messages' => [__('Hentet token.', 'logistra-robots')],
            'token' => get_option('logistra-robots-token', null),
        ]);
    }

    public static function logistra_update_sender()
    {
        self::check_security();
        self::check_security();
        $value = self::check_field('value');
        $name = self::check_field('name');
        $senders = self::check_textarea('senders');

        // Since we are actually updateing the API key to something else we should clear some options.
        require_once plugin_dir_path(dirname(__FILE__)) .
            'includes/class-logistra-robots-options.php';
        Logistra_Robots_Options::clear_options_all();
        update_option('logistra-robots-senderid', $value);
        update_option('logistra-robots-sender-name', $name);
        update_option('logistra-robots-senders', $senders);

        wp_send_json_success([
            'error' => false,
            'messages' => [__('Oppdatert.', 'logistra-robots')],
        ]);
    }

    public static function logistra_get_transport_products()
    {
        self::check_security();
        $transient = get_transient('logistra-robots-transport-agreements');
        if ($transient) {
            $tp = $transient;
        } else {
            $tp = get_option(
                'logistra-robots-transport-agreements',
                wp_json_encode(new stdClass())
            );
            set_transient('logistra-robots-transport-agreements', $tp, 30 * DAY_IN_SECONDS);
        }

        wp_send_json_success([
            'error' => false,
            'messages' => [__('Hentet transport produkter.', 'logistra-robots')],
            'transportProducts' => $tp,
        ]);
    }

    public static function logistra_update_transport_products()
    {
        self::check_security();
        $freightProducts = self::check_textarea('freightProducts');

        update_option('logistra-robots-transport-agreements', $freightProducts);
        set_transient('logistra-robots-transport-agreements', $freightProducts, 30 * DAY_IN_SECONDS);

        wp_send_json_success([
            'error' => false,
            'messages' => [__('Oppdatert.', 'logistra-robots')],
        ]);
    }

    public static function logistra_create_consignment()
    {
        self::check_security();
        $useShippingMethod = self::check_field('useShippingMethod');
        $orderId = self::check_field('orderId');
        $transportAgreementId = self::check_field('transportAgreementId');
        $transportProductIdentifier = self::check_field('transportProductIdentifier');
        $packages = self::check_field('packages');
        $weight = self::check_field('weight');
        $transferNow = self::check_field('transferNow');
        $transportDescription = self::check_field('transportDescription');
        $consigneeMessage = self::check_field('consigneeMessage');
        $carrierMessage = self::check_field('carrierMessage');
        $length = self::check_field('length');
        $width = self::check_field('width');
        $height = self::check_field('height');
        $returnAddress = self::check_array('returnAddress');
        $printerDefault = self::check_field('printerDefault');
        $printerInterval = self::check_field('printerInterval');
        $printTime = self::check_field('printTime');
        $transferInterval = self::check_field('transferInterval');
        $transferTime = self::check_field('transferTime');
        $services = self::check_array('services');
        $carrier = self::check_field('carrier');
        $pickuppoint = self::check_array('pickuppoint');
        $country = self::check_field('country');
        $postcode = self::check_field('postcode');
        $emailLabel = self::check_field('emailLabel');
        $bookingRequest = self::check_field('bookingRequest');
        $consignee = self::check_array('consignee');

        $args = array(
            "orderId" => $orderId,
            "transportAgreementId" => $transportAgreementId,
            "transportProductIdentifier" => $transportProductIdentifier,
            "packages" => $packages,
            "weight" => $weight,
            "transferNow" => $transferNow,
            'transportDescription' => $transportDescription,
            "consigneeMessage" => $consigneeMessage,
            "carrierMessage" => $carrierMessage,
            "length" => $length,
            "width" => $width,
            "height" => $height,
            "returnAddress" => $returnAddress,
            "printerDefault" => $printerDefault,
            "printerInterval" => $printerInterval,
            "printTime" => $printTime,
            "transferInterval" => $transferInterval,
            "transferTime" => $transferTime,
            "services" => $services,
            "carrier" => $carrier,
            "pickuppoint" => $pickuppoint,
            "country" => $country,
            "postcode" => $postcode,
            "emailLabel" => $emailLabel,
            "bookingRequest" => $bookingRequest,
            "consignee" => $consignee,
        );

        require_once plugin_dir_path(dirname(__FILE__)) .
            'includes/class-logistra-robots-consignment.php';
        require_once plugin_dir_path(dirname(__FILE__)) .
            'includes/class-logistra-robots-backend.php';

        try {
            if ($useShippingMethod === "yes" && $orderId !== null) {
                $output = Logistra_Robots_Consignment::create_consignment_with_shipping_method($args);
                $consignment = Logistra_Robots_Consignment::create_json_consignment($output);
            } else {
                $output = Logistra_Robots_Consignment::create_consignment($args);
                $consignment = Logistra_Robots_Consignment::create_json_consignment($output);
            }

            // If return label, create it.
            if (array_key_exists('returnLabel', $output)) {
                $output['returnLabel']['weight'] = intval($output['returnLabel']['weight']) > 0 ? $output['returnLabel']['weight'] : $output['weight'];
                $output['returnLabel']['printerDefault'] = empty($output['returnLabel']['printerDefault']) ? $output['printerDefault'] : $output['returnLabel']['printerDefault'];
                if (empty($output['returnLabel']['transportProductIdentifier'])) {
                    throw new Exception("Automatisk retur etikett satt på fraktmetoden. Men fant ikke transportprodukt.");
                }
                if (empty($output['returnLabel']['transportAgreementId'])) {
                    throw new Exception("Automatisk retur etikett satt på fraktmetoden. Men fant ikke transport avtale.");
                }
                if (empty($output['returnAddress'])) {
                    throw new Exception("Du må oppdatere retur addresse under Woocommerce - Innstillinger -> Logistra - API NØKKEL OG AVSENDER");
                }
                $return_output = wp_parse_args($output['returnLabel'], $output);
                $return_consignment = Logistra_Robots_Consignment::create_json_consignment($return_output);
                $return_consignment_response = Logistra_Robots_Backend::create_consignments($return_consignment);
                $return_handle_consignment = Logistra_Robots_Consignment::handle_consignment_respons($return_consignment_response, [
                    'orderId' => $orderId,
                    "logSentBefore" => false,
                    "completeOrder" => false,
                    "title" => "Automatisk retur etikett"
                ]);
            }

            $consignmentResponse = Logistra_Robots_Backend::create_consignments($consignment);
            $handledConsignment = Logistra_Robots_Consignment::handle_consignment_respons($consignmentResponse, [
                'orderId' => $orderId,
            ]);
        } catch (\Throwable $error) {
            wp_send_json_success([
                'error' => true,
                'messages' => [$error->getMessage()],
            ]);
        }
        wp_send_json_success([
            'error' => false,
            'messages' => [$handledConsignment],
        ]);
    }

    public static function logistra_get_consignment_defaults()
    {
        self::check_security();
        $useShippingMethod = self::check_field('useShippingMethod');
        $orderId = self::check_field('orderId');
        $transportAgreementId = self::check_field('transportAgreementId');
        $transportProductIdentifier = self::check_field('transportProductIdentifier');
        $packages = self::check_field('packages');
        $weight = self::check_field('weight');
        $transferNow = self::check_field('transferNow');
        $transportDescription = self::check_field('transportDescription');
        $consigneeMessage = self::check_field('consigneeMessage');
        $carrierMessage = self::check_field('carrierMessage');
        $length = self::check_field('length');
        $width = self::check_field('width');
        $height = self::check_field('height');
        $returnAddress = self::check_array('returnAddress');
        $printerDefault = self::check_field('printerDefault');
        $printerInterval = self::check_field('printerInterval');
        $printTime = self::check_field('printTime');
        $transferInterval = self::check_field('transferInterval');
        $transferTime = self::check_field('transferTime');
        $services = self::check_array('services');
        $carrier = self::check_field('carrier');
        $pickuppoint = self::check_array('pickuppoint');
        $country = self::check_field('country');
        $postcode = self::check_field('postcode');
        $emailLabel = self::check_field('emailLabel');
        $bookingRequest = self::check_field('bookingRequest');
        $consignee = self::check_array('consignee');

        $args = array(
            "orderId" => $orderId,
            "transportAgreementId" => $transportAgreementId,
            "transportProductIdentifier" => $transportProductIdentifier,
            "packages" => $packages,
            "weight" => $weight,
            "transferNow" => $transferNow,
            'transportDescription' => $transportDescription,
            "consigneeMessage" => $consigneeMessage,
            "carrierMessage" => $carrierMessage,
            "length" => $length,
            "width" => $width,
            "height" => $height,
            "returnAddress" => $returnAddress,
            "printerDefault" => $printerDefault,
            "printerInterval" => $printerInterval,
            "printTime" => $printTime,
            "transferInterval" => $transferInterval,
            "transferTime" => $transferTime,
            "services" => $services,
            "carrier" => $carrier,
            "pickuppoint" => $pickuppoint,
            "country" => $country,
            "postcode" => $postcode,
            "emailLabel" => $emailLabel,
            "bookingRequest" => $bookingRequest,
            "consignee" => $consignee,
            "verification" => "no",
        );

        require_once plugin_dir_path(dirname(__FILE__)) .
            'includes/class-logistra-robots-consignment.php';
        try {
            if ($useShippingMethod === "yes" && $orderId !== null) {
                $output = Logistra_Robots_Consignment::create_consignment_with_shipping_method($args);
                $consignment = Logistra_Robots_Consignment::create_json_consignment($output);
            } else {
                $output = Logistra_Robots_Consignment::create_consignment($args);
                $consignment = Logistra_Robots_Consignment::create_json_consignment($output);
            }
        } catch (\Throwable $error) {
            wp_send_json_success([
                'error' => true,
                'messages' => [$error->getMessage()],
            ]);
        }
        wp_send_json_success([
            'error' => false,
            'messages' => ["Hentet standard verdier."],
            "consignment" => $consignment,
        ]);
    }

    public static function logistra_get_printers()
    {
        self::check_security();
        $transient = get_transient('logistra-robots-printers');
        if ($transient) {
            $printers = $transient;
        } else {
            require_once plugin_dir_path(dirname(__FILE__)) .
                'includes/class-logistra-robots-cargonizer.php';

            $logistra_cargonizer = new Logistra_Robots_Cargonizer();

            $printers = $logistra_cargonizer->get_printers();
            set_transient('logistra-robots-printers', $printers,  2 * MINUTE_IN_SECONDS);
        }

        wp_send_json_success([
            'error' => false,
            'messages' => [__('Hentet printere.', 'logistra-robots')],
            'printers' => $printers,
        ]);
    }

    public static function logistra_get_user_printer()
    {
        self::check_security();
        // $user_id = wp_get_current_user()->get_site_id();
        $user_printer = get_user_option("logistra-robots-user-printer");
        wp_send_json_success([
            'error' => false,
            'messages' => [__('Hentet bruker printer.', 'logistra-robots')],
            'userPrinter' => $user_printer
        ]);
    }

    public static function logistra_set_user_printer()
    {
        self::check_security();
        $printer = self::check_field('printer');
        $user = wp_get_current_user();
        update_user_option($user->data->ID, "logistra-robots-user-printer", $printer);
        wp_send_json_success([
            'error' => false,
            'messages' => [__('Oppdatert bruker printer.', 'logistra-robots')],
        ]);
    }

    public static function logistra_get_shipping_methods_all()
    {
        self::check_security();
        require_once plugin_dir_path(dirname(__FILE__)) .
            'includes/class-logistra-robots-options.php';
        $shippingMethodDTO = [];
        if (wc_shipping_enabled()) {
            $shipping_zones = new WC_Shipping_Zones();
            $zones = $shipping_zones::get_zones();
            if (!empty($zones)) {
                foreach ($zones as $zone) {
                    foreach ($zone['shipping_methods'] as $shipping_method) {
                        $shippingMethodDTO = array_merge(
                            $shippingMethodDTO,
                            Logistra_Robots_Options::get_shipping_method_data(
                                $shipping_method,
                                $zone['zone_name']
                            )
                        );
                    }
                }
            }
        }
        // fallbackFreightProduct special case
        if (get_option('logistra-robots-fallback-freight-product', 'no') === "yes") {
            $zone_name = "Alle";
            $title = "Tilbakefallende Leveranse";
            $id = "fallbackFreightProduct";
            $instance_id = "0";
            $shippingMethodDTO = array_merge(
                $shippingMethodDTO,
                Logistra_Robots_Options::get_shipping_method_data_without_shipping_method(
                    $zone_name,
                    $title,
                    $id,
                    $instance_id
                )
            );
        }
        wp_send_json_success([
            'error' => false,
            'messages' => [__('Hentet frakt metoder.', 'logistra-robots')],
            'shippingMethods' => $shippingMethodDTO,
        ]);
    }

    public static function logistra_get_return_label_settings()
    {
        self::check_security();
        $shippingMethodId = self::check_field('shippingMethod');
        require_once plugin_dir_path(dirname(__FILE__)) .
            'includes/class-logistra-robots-options.php';

        $return_label_settings = Logistra_Robots_Options::get_shipping_method_return_label($shippingMethodId);
        wp_send_json_success([
            'error' => false,
            'messages' => [__('Hentet retur etikett innstillinger.', 'logistra-robots')],
            'returnLabelSettings' => $return_label_settings,
        ]);
    }

    public static function logistra_update_shipping_method_relation_return_label()
    {
        self::check_security();

        $shippingMethodId = self::check_field('shippingMethod');
        $weight = self::check_field('weight');
        $transportProductIdentifier = self::check_field('transportProductIdentifier');
        $transportAgreementId = self::check_field('transportAgreementId');
        $services = self::check_array('services');
        $printerDefault = self::check_field('printerDefault');

        update_option(
            'logistra-robots-shipping-relation-return-label-weight-' .
                $shippingMethodId,
            $weight
        );
        update_option(
            'logistra-robots-shipping-relation-return-label-transport-product-' .
                $shippingMethodId,
            $transportProductIdentifier
        );
        update_option(
            'logistra-robots-shipping-relation-return-label-transport-agreement-' .
                $shippingMethodId,
            $transportAgreementId
        );
        update_option(
            'logistra-robots-shipping-relation-return-label-services-' .
                $shippingMethodId,
            $services
        );
        update_option(
            'logistra-robots-shipping-relation-return-label-printer-default-' .
                $shippingMethodId,
            $printerDefault
        );

        wp_send_json_success([
            'error' => false,
            'messages' => [__('Oppdatert retur etikett.', 'logistra-robots')]
        ]);
    }

    public static function logistra_get_shipping_method_relation_export_settings()
    {
        self::check_security();
        $shippingMethodId = self::check_field('shippingMethod');
        require_once plugin_dir_path(dirname(__FILE__)) .
            'includes/class-logistra-robots-options.php';

        $export_settings = Logistra_Robots_Options::get_shipping_method_export_settings($shippingMethodId);
        wp_send_json_success([
            'error' => false,
            'messages' => [__('Hentet export innstillinger.', 'logistra-robots')],
            'exportSettings' => $export_settings,
        ]);
    }

    public static function logistra_update_shipping_method_relation_export_settings()
    {
        self::check_security();

        $shippingMethodId = self::check_field('shippingMethod');
        $termsOfDelivery = self::check_array('termsOfDelivery');
        $customerNumber = self::check_field('customerNumber');

        update_option(
            'logistra-robots-shipping-relation-export-setings-terms-of-delivery-' .
                $shippingMethodId,
            $termsOfDelivery
        );
        update_option(
            'logistra-robots-shipping-relation-export-setings-customer-number-' .
                $shippingMethodId,
            $customerNumber
        );

        wp_send_json_success([
            'error' => false,
            'messages' => [__('Oppdatert eksport instillinger', 'logistra-robots')]
        ]);
    }

    public static function logistra_get_shipping_method_relation_priority_settings()
    {
        self::check_security();
        $shippingMethodId = self::check_field('shippingMethod');
        require_once plugin_dir_path(dirname(__FILE__)) .
            'includes/class-logistra-robots-options.php';

        $settings = Logistra_Robots_Options::get_shipping_method_priority_settings($shippingMethodId);
        wp_send_json_success([
            'error' => false,
            'messages' => [__('Hentet prioritets innstillinger.', 'logistra-robots')],
            'prioritySettings' => $settings,
        ]);
    }

    public static function logistra_update_shipping_method_relation_priority_settings()
    {
        self::check_security();

        $shippingMethodId = self::check_field('shippingMethod');
        $priority = self::check_array('priority');

        update_option(
            'logistra-robots-shipping-relation-priority-' .
                $shippingMethodId,
            $priority
        );

        wp_send_json_success([
            'error' => false,
            'messages' => [__('Oppdatert prioritets instillinger', 'logistra-robots')]
        ]);
    }


    public static function logistra_update_shipping_method_relation()
    {
        self::check_security();

        $shippingMethodId = self::check_field('shippingMethod');
        $transportProductIdentifier = self::check_field(
            'transportProductIdentifier'
        );
        $transportProductCarrier = self::check_field('transportProductCarrier');
        $transportAgreementId = self::check_field('transportAgreementId');
        $services = self::check_array('services');
        $printer = self::check_field('printer');
        $printTime = self::check_field('printTime');
        $transferTime = self::check_field('transferTime');
        $returnLabel = self::check_field('returnLabel');

        $error = false;

        update_option(
            'logistra-robots-shipping-relation-identifier' . $shippingMethodId,
            $transportProductIdentifier
        );
        update_option(
            'logistra-robots-shipping-relation-carrier' . $shippingMethodId,
            $transportProductCarrier
        );
        update_option(
            'logistra-robots-shipping-relation-transport-agreement-' .
                $shippingMethodId,
            $transportAgreementId
        );
        update_option(
            'logistra-robots-shipping-relation-services-' . $shippingMethodId,
            $services
        );
        update_option(
            'logistra-robots-shipping-relation-selected-printer-' .
                $shippingMethodId,
            $printer
        );
        update_option(
            'logistra-robots-shipping-relation-selected-print-time-' .
                $shippingMethodId,
            $printTime
        );
        update_option(
            'logistra-robots-shipping-relation-selected-transfer-time-' .
                $shippingMethodId,
            $transferTime
        );
        update_option(
            'logistra-robots-shipping-relation-return-label-' .
                $shippingMethodId,
            $returnLabel
        );


        require_once plugin_dir_path(dirname(__FILE__)) .
            'includes/class-logistra-robots-options.php';

        // fallbackFreightProduct special case
        if (strpos($shippingMethodId, "fallbackFreightProduct") !== false) {
            $shipping_method_strings = explode(':', $shippingMethodId);
            $zone_name = "Alle";
            $title = "Tilbakefallende Leveranse";
            $id = $shipping_method_strings[0];
            $instance_id = $shipping_method_strings[1];
            $shipping_method_data = Logistra_Robots_Options::get_shipping_method_data_without_shipping_method(
                $zone_name,
                $title,
                $id,
                $instance_id
            );
        } else {
            $shipping_method_and_zone = Logistra_Robots_Options::get_shipping_method_and_zone(
                $shippingMethodId
            );
            $shipping_method_data = Logistra_Robots_Options::get_shipping_method_data(
                $shipping_method_and_zone['shipping_method'],
                $shipping_method_and_zone['zone_name']
            );
        }


        if ($error) {
            wp_send_json_success([
                'error' => true,
                'messages' => [__('Feil ved oppdatering av frakt relasjon.', 'logistra-robots')],
                'shipping_methods' => $shipping_method_data,
            ]);
        }
        wp_send_json_success([
            'error' => false,
            'messages' => [__('Oppdatert.', 'logistra-robots')],
            'shipping_methods' => $shipping_method_data,
        ]);
    }

    public static function logistra_update_customer_return_options()
    {
        self::check_security();
        $customerReturnMethods = self::check_array("customerReturnMethods");

        foreach ($customerReturnMethods as $key => $customerReturnMethod) {
            if (property_exists($customerReturnMethod, 'productId')) {
                $customerReturnMethods[$key]->productId = intval(
                    $customerReturnMethod->productId
                );
            }
            if (
                !property_exists($customerReturnMethod, 'productId') ||
                intval($customerReturnMethod->productId) <= 0
            ) {
                $query = new WC_Product_Query();
                $query->set(
                    'name',
                    'Retur produkt - ' . $customerReturnMethod->identifier
                );
                $products = $query->get_products();
                if (empty($products)) {
                    $args = [
                        'post_author' => get_current_user(),
                        'post_content' =>
                        'Retur produkt for ' .
                            $customerReturnMethod->identifier,
                        'post_status' => 'Publish', // (Draft | Pending | Publish)
                        'post_title' =>
                        'Retur produkt - ' .
                            $customerReturnMethod->identifier,
                        'post_parent' => '',
                        'post_type' => 'product',
                    ];

                    // Create a simple WooCommerce product
                    $post_id = wp_insert_post(
                        apply_filters(
                            'logistra-robots-create-return-product',
                            $args
                        )
                    );

                    // Setting the product type
                    wp_set_object_terms($post_id, 'simple', 'product_type');

                    // Setting the product price
                    update_post_meta($post_id, '_price', -80);
                    update_post_meta($post_id, '_regular_price', -80);
                    update_post_meta($post_id, '_tax_status', 'taxable');
                    // update_post_meta($post_id, '_visibility', '_visibility_hidden');
                    //Set product hidden:
                    $terms = ['exclude-from-catalog', 'exclude-from-search'];
                    wp_set_object_terms($post_id, $terms, 'product_visibility');
                    $customerReturnMethods[$key]->productId = $post_id;
                } elseif (count($products) == 1) {
                    $customerReturnMethods[$key]->productId = $products[0]->id;
                } else {
                    wp_send_json_success([
                        'error' => true,
                        'messages' => [
                            'Feil ved å finne retur produkt for transportprodukt.',
                        ],
                    ]);
                }
            }
        }

        update_option(
            'logistra-robots-customer-return-methods',
            $customerReturnMethods
        );

        wp_send_json_success([
            'error' => false,
            'messages' => ['Oppdatert kunde retur innstillinger'],
        ]);
    }

    public static function logistra_update_modules()
    {
        self::check_security();

        $modules = self::check_array('modules');

        update_option('logistra-robots-modules', json_encode($modules));

        wp_send_json_success([
            'error' => false,
            'messages' => [__('Oppdaterte moduler.', 'logistra-robots')],
            'modules' => $modules,
        ]);
    }

    /* PUBLIC METHODS */

    public static function logistra_get_service_partners()
    {
        self::check_security();
        $shippingMethodId = self::check_field('shippingMethodId');
        $freightProductId = self::check_field('freightProductId');
        $country = self::check_field('country');
        $postcode = self::check_field('postcode');

        $messages = [];

        if ($country === null) {
            $country = WC()->customer->get_shipping_country();
        }
        if ($postcode === null) {
            $postcode = WC()->customer->get_shipping_postcode();
        }

        // If cant get this dont get service partners
        if ($country === null || $country === "") {
            wp_send_json_success([
                'error' => true,
                'messages' => [__("Trenger å vite hvilket land pakken skal til for å hente utleveringssteder.", 'logistra-robots')],
                'status' => "ERROR",
            ]);
        }
        if ($postcode === null || $postcode === "") {
            wp_send_json_success([
                'error' => true,
                'messages' => [__("Trenger å vite hvilken postkode pakken skal til for å hente utleveringssteder.", 'logistra-robots')],
                'status' => "ERROR",
            ]);
        }

        $transient_shipping_method =
            'logistra-robots-service-partner-response-' .
            $country .
            '-' .
            $postcode .
            '-' .
            $shippingMethodId;

        require_once plugin_dir_path(dirname(__FILE__)) .
            'includes/class-logistra-robots-options.php';

        // try to get transient
        if ($freightProductId === null && $shippingMethodId !== null) {
            $transient_shipping_method_name =
                'logistra-robots-service-partner-response-' .
                $country .
                '-' .
                $postcode .
                '-' .
                $shippingMethodId;
            $transient = get_transient($transient_shipping_method_name);
            if (!empty($transient)) {
                wp_send_json_success([
                    'error' => false,
                    'messages' => ["Hentet utleveringsteder fra transient_shipping_method."],
                    "servicePartnerObject" => $transient,
                    'status' => "READY",
                ]);
            }
        } else if ($freightProductId !== null && $shippingMethodId === null) {
            $transient_freight_product_name =
                'logistra-robots-service-partner-response-' .
                $country .
                '-' .
                $postcode .
                '-' .
                $freightProductId;
            $transient = get_transient($transient_freight_product_name);
            if (!empty($transient)) {
                wp_send_json_success([
                    'error' => false,
                    'messages' => ["Hentet utleveringsteder fra transient_freight_product."],
                    "servicePartnerObject" => $transient,
                    'status' => "READY",
                ]);
            }
        } else {
            wp_send_json_success([
                'error' => true,
                'messages' => ["Trenger frakt metode eller transport produkt"],
                'status' => "ERROR",
            ]);
        }

        // Need freightProductId if not set. 
        if ($freightProductId === null) {
            $shippingMethodOptions = Logistra_Robots_Options::get_shipping_method_options($shippingMethodId);
            $freightProductId = $shippingMethodOptions['productIdentifier'];
        }
        $transportAgreement = Logistra_Robots_Options::get_transport_agreement_for_shipping_method($freightProductId);

        if (!$transportAgreement["service_partner_possible"]) {
            wp_send_json_success([
                'error' => true,
                'messages' => ["Dette transportproduktet har ikke mulighet for utleveringsted"],
                'status' => "NOT_REQUIRED",
            ]);
        }
        $carrier = $transportAgreement["ta_carrier"]["identifier"];
        require_once plugin_dir_path(dirname(__FILE__)) .
            'includes/class-logistra-robots-cargonizer.php';

        $logistra_cargonizer = new Logistra_Robots_Cargonizer();

        $service_partners = $logistra_cargonizer->get_service_partners(
            $country,
            $postcode,
            $carrier
        );

        // save transients
        if ($shippingMethodId !== null) {
            $transient_shipping_method_name =
                'logistra-robots-service-partner-response-' .
                $country .
                '-' .
                $postcode .
                '-' .
                $shippingMethodId;
            set_transient($transient_shipping_method, $service_partners, 7 * DAY_IN_SECONDS);
        }
        if ($freightProductId !== null) {
            $transient_freight_product_name =
                'logistra-robots-service-partner-response-' .
                $country .
                '-' .
                $postcode .
                '-' .
                $freightProductId;
            set_transient($transient_freight_product_name, $service_partners, 7 * DAY_IN_SECONDS);
        }



        array_push($messages, "Hentet ny liste med service partnere.");
        wp_send_json_success([
            'error' => false,
            'messages' => $messages,
            "servicePartnerObject" => $service_partners,
            'status' => "READY",
        ]);
    }

    public static function logistra_check_order_for_return()
    {
        self::check_security();
        $orderId = self::check_field('orderId');
        $email = self::check_field('email');

        require_once plugin_dir_path(dirname(__FILE__)) .
            'includes/class-logistra-robots-utils.php';
        $response = Logistra_Robots_Utils::customer_can_create_return(
            $orderId,
            $email
        );
        if ($response['error']) {
            return wp_send_json_success([
                'error' => true,
                'messages' => $response['messages'],
                'products' => [],
            ]);
        }

        $order = wc_get_order($orderId);
        $products = $order->get_items();
        $productsDataToReturn = [];
        foreach ($products as $product) {
            array_push($productsDataToReturn, $product->get_data());
        }

        return wp_send_json_success([
            'error' => false,
            'messages' => $response['messages'],
            'products' => $productsDataToReturn,
        ]);
    }

    public static function logistra_create_customer_return_order()
    {
        self::check_security();
        $orderId = self::check_field('orderId');
        $email = self::check_field('email');
        $returnMethodId = self::check_field('returnMethodId');
        $returnProducts = self::check_array('returnProducts');

        require_once plugin_dir_path(dirname(__FILE__)) .
            'includes/class-logistra-robots-utils.php';
        $response = Logistra_Robots_Utils::customer_can_create_return(
            $orderId,
            $email
        );
        if ($response['error']) {
            return wp_send_json_success([
                'error' => true,
                'messages' => $response['messages'],
            ]);
        }

        // Check for valid return method
        $returnMethods = get_option(
            'logistra-robots-customer-return-methods',
            []
        );
        $returnMethod = false;
        foreach ($returnMethods as $_returnMethod) {
            if ($_returnMethod->id == $returnMethodId) {
                $returnMethod = $_returnMethod;
            }
        }
        if (!$returnMethod) {
            return wp_send_json_success([
                'error' => true,
                'messages' => array_merge($response['messages'], ['Fant ikke retur frakt metoden på serveren.']),
            ]);
        }
        $customerReturnCount = intval(
            get_post_meta(
                $orderId,
                'logistra-robots-customer-return-count',
                true
            )
        );
        $customerReturnCountLimit = Logistra_Robots_Utils::is_test()
            ? 100
            : 2;
        if ($customerReturnCount > $customerReturnCountLimit) {
            return wp_send_json_success([
                'error' => true,
                'messages' => array_merge($response['messages'], ['Det er allerede opprettet flere enn ' .
                    $customerReturnCountLimit .
                    ' på denne ordren.']),
            ]);
        }

        // Update order with info
        $order = wc_get_order($orderId);
        $orderNoteText = '### Kunde retur bestilt ###';
        $orderNoteText .= '</br></br>';
        $orderNoteText .= 'Frakt: <b>' . $returnMethod->text . '</b>';
        $orderNoteText .= '</br></br>';
        foreach ($returnProducts as $product) {
            if ($product->return) {
                $orderNoteText .=
                    '<b>' .
                    sanitize_textarea_field($product->name) .
                    '</b>' .
                    '</br>';
                $orderNoteText .=
                    '&nbsp; Antall: ' .
                    sanitize_textarea_field($product->quantity) .
                    ' / ' .
                    sanitize_textarea_field($product->quantityOrdered) .
                    '</br>';
                $orderNoteText .=
                    '&nbsp; Årsak:  ' .
                    sanitize_textarea_field($product->reason) .
                    '</br>';
                if ($product->message != '') {
                    $orderNoteText .=
                        '&nbsp; Melding: ' .
                        sanitize_textarea_field($product->message) .
                        '</br>';
                }
                $orderNoteText .= '</br></br>';
            }
        }
        $orderNoteText .= '';

        // Calcualte weight
        $weight = 0;
        foreach ($order->get_items() as $item) {
            if ($item['product_id'] > 0) {
                $toBeReturned = false;
                foreach ($returnProducts as $_returnProduct) {
                    if (
                        $_returnProduct->id === $item->get_id() &&
                        $_returnProduct->return
                    ) {
                        $toBeReturned = $_returnProduct;
                    }
                }
                if ($toBeReturned) {
                    $_product = $order->get_product_from_item($item);
                    if (!is_object($_product)) {
                        continue;
                    } // skip virtual products
                    if (!$_product->is_virtual()) {
                        $product_weight = $_product->get_weight();
                        if ($product_weight) {
                            $weight +=
                                $product_weight * $toBeReturned->quantity;
                        }
                    }
                }
            }
        }
        if ($weight > 0) {
            $weight = $weight;
        }
        $weight_unit = get_option('woocommerce_weight_unit');
        if ($weight_unit !== "kg") {
            $weight = wc_get_weight($weight, "kg", $weight_unit);
        }
        $weight = apply_filters(
            'logistra_robots_set_order_weight',
            round($weight, 3, PHP_ROUND_HALF_DOWN),
            $order->get_id()
        );
        $orderNoteText .= 'Vekt: <b>' . $weight . '</b>' . '</br>';

        require_once plugin_dir_path(dirname(__FILE__)) .
            'includes/class-logistra-robots-options.php';
        $transportAgreement = Logistra_Robots_Options::get_transport_agreement_for_shipping_method(
            $returnMethod->identifier
        );

        $services = [];
        if ($_returnMethod->identifier === 'dhl_domestic_express') {
            foreach ($transportAgreement["services"]["service"] as $service) {
                if ($service['identifier'] === "dhl_express_return") {
                    array_push($services, $service);
                }
            }
        }

        $transportAgreementId = $transportAgreement['ta_id'];
        require_once plugin_dir_path(dirname(__FILE__)) .
            'includes/class-logistra-robots-consignment.php';
        require_once plugin_dir_path(dirname(__FILE__)) .
            'includes/class-logistra-robots-backend.php';
        try {
            $args = array(
                'transportProductIdentifier' => $returnMethod->identifier,
                'transportAgreementId' => $transportAgreementId,
                'transportDescription' => 'Retur på kundeordre:' . $orderId,
                'weight' => $weight,
                'consigneeMessage' => 'Retur bestilt av kunde.',
                'emailLabel' => true,
                'transferNow' => Logistra_Robots_Utils::is_test()
                    ? false
                    : true,
                'services' => $services,
                'printerDefault' => '9999998',
                'orderId' => $orderId,
            );
            $output = Logistra_Robots_Consignment::create_consignment($args);
            $consignment = Logistra_Robots_Consignment::create_json_consignment($output);
            $consignmentResponse = Logistra_Robots_Backend::create_consignments($consignment);
            $handledConsignment = Logistra_Robots_Consignment::handle_consignment_respons($consignmentResponse, [
                'orderId' => $orderId,
                "logSentBefore" => false,
                "completeOrder" => false,
                "title" => "Levering tilknyttet retur opprettet",
            ]);
        } catch (\Throwable $error) {
            wp_send_json_success([
                'error' => true,
                'messages' => [$error->getMessage()],
            ]);
        }

        $consignmentResults = [];
        $trackingLinks = [];

        $consignmentId = property_exists($consignmentResponse, 'number')
            ? $consignmentResponse->{'number'}
            : 'NO NUMBER FOUND';

        $consignmentResults = [
            'label' => '',
            'tracking' => '',
            'net' => '',
            'gross' => '',
        ];
        $consignmentResults['label'] = property_exists($consignmentResponse, 'consignment-pdf')
            ? $consignmentResponse->{'consignment-pdf'}
            : 'Not found';

        $consignmentResults['tracking'] = property_exists($consignmentResponse, 'tracking-url')
            ? $consignmentResponse->{'tracking-url'}
            : 'Not found';

        $consignmentResults['net'] = property_exists($consignmentResponse, 'net')
            ? $consignmentResponse->{'net'}
            : 'Not found';

        $consignmentResults['gross'] = property_exists($consignmentResponse, 'gross')
            ? $consignmentResponse->{'gross'}
            : 'Not found';

        update_post_meta(
            $orderId,
            'logistra-robots-customer-return-label-' . $consignmentId,
            $consignmentResults['label']
        );
        update_post_meta(
            $orderId,
            'logistra-robots-customer-return-tracking-' . $consignmentId,
            $consignmentResults['tracking']
        );
        update_post_meta(
            $orderId,
            'logistra-robots-customer-return-net-' . $consignmentId,
            $consignmentResults['net']
        );
        update_post_meta(
            $orderId,
            'logistra-robots-customer-return-gross-' . $consignmentId,
            $consignmentResults['gross']
        );
        $orderNoteText .=
            'Label: <a href=' .
            $consignmentResults['label'] .
            ' target="_blank">Klikk her</a>' .
            '</br>';
        $orderNoteText .=
            'Sporing: <a href=' .
            $consignmentResults['tracking'] .
            ' target="_blank">Klikk her</a>' .
            '</br>';
        $orderNoteText .=
            'Net: <span>' .
            $consignmentResults['net'] .
            '</span>' .
            '</br>';
        $orderNoteText .=
            'Gross: <span>' .
            $consignmentResults['gross'] .
            '</span>' .
            '</br>';

        array_push(
            $trackingLinks,
            $consignmentResults['tracking']
        );

        // Update data and que emails
        update_post_meta(
            $orderId,
            'logistra-robots-customer-return-status',
            'created'
        );
        update_post_meta(
            $orderId,
            'logistra-robots-customer-return-count',
            $customerReturnCount + 1
        );

        // $shop_base_tax_rate = WC_Tax::get_shop_base_rate();
        // $tax_classes = WC_Tax::get_tax_classes();
        $return_product_args = [
            'quantity' => 1,
            // "total" => 150,
        ];
        if ($consignmentResults['net'] > 0) {
            array_merge($return_product_args, [
                'subtotal' =>
                -1 * abs($consignmentResults['net']),
            ]);
        }
        if ($consignmentResults['gross'] > 0) {
            array_merge($return_product_args, [
                'total' =>
                -1 * abs($consignmentResults['gross']),
            ]);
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
            $orderNoteText .=
                '</br></br> Error when adding return product:' .
                $e->getMessage() .
                '</br></br>';
        }
        $email_args = [
            'orderId' => $orderId,
            'return_method' => $returnMethod->text,
            'return_products' => $returnProducts,
            'trackingLinks' => $trackingLinks,
        ];

        // If one need to debug this action,scedule it 10 min ahead in time. Go into Woocommerce - Status - Scheduled actions and run it from there.
        // WC()->queue()->schedule_single(
        //     strtotime("+10 min"),
        //     'trigger_customer_return_woocommerce_email',
        //     [$email_args],
        //     $group = 'logistra-robots-customer-return'
        // );
        WC()
            ->queue()
            ->add(
                'trigger_customer_return_woocommerce_email',
                [$email_args],
                $group = 'logistra-robots-customer-return'
            );

        try {
            $admin_email = get_bloginfo('admin_email');
            $headers = array('Content-Type: text/plain; charset=UTF-8');
            wc_mail($admin_email, "Ny retur " . strval($args["orderId"]), $orderNoteText, $headers);
        } catch (Exception $e) {
            $order->add_order_note("Kunne ikke sende epost til admin ved retur opprettelse.", 0, true);
        }

        $order->add_order_note($orderNoteText, 0, true);




        wp_send_json_success([
            'error' => false,
            'messages' => [
                __('Retur opprettet, sjekk din epost.', 'logistra-robots'),
            ],
        ]);
    }

    public static function logistra_complete_picked_order()
    {
        self::check_security();
        $orderId = self::check_field('orderId');
        try {
            if (get_option("logistra-robots-picklist-active") !== "yes") {
                throw new Exception(__("Plukkliste ikke aktivert", 'logistra-robots'));
            }
            $user = wp_get_current_user();
            if (count($user->roles) === 0) {
                throw new Exception(__("Din bruker har ingen rolle i denne butikken.", "logistra-robots"));
            }
            $order = wc_get_order($orderId);
            $orderNoteText = "";
            // Complete order to status
            $completeOrderToStatus = get_option('logistra-robots-setting-complete-order-to-status', null);
            $new_status = 'wc-completed';
            if ($completeOrderToStatus !== null && $completeOrderToStatus !== "") {
                $new_status = $completeOrderToStatus;
            }
            if (!wc_is_order_status($new_status)) {
                throw new Exception("Fullfør " . $new_status . " status ikke funnet.");
            }
            $success = $order->update_status($new_status);
            if (!$success) {
                throw new Exception("Prøvde å fullføre, men systemet sa at det ikke gikk. Kontakt din administrator.");
            }
            $orderNoteText .= __('- Ordren ble fullført ved skanning av plukkliste av bruker ' . $user->locale_get_display_name(), 'logistra-robots') . '</br>';
            $order->add_order_note($orderNoteText);
            $create_label = get_option('logistra-robots-setting-send-consignment-on-complete-order', null) === 'yes';
            $response_text = $create_label ? __("Ordre fullført, vil opprette frakt.", 'logistra-robots') : __("Ordre fullført.", "logistra-robots");
            wp_send_json_success([
                'error' => false,
                'messages' => [$response_text],
            ]);
        } catch (\Throwable $th) {
            wp_send_json_success([
                'error' => true,
                'messages' => [__('Plukkliste funksjonalitet er ikke aktivert.', 'logistra-robots')],
            ]);
        }
    }
    /* PRIVATE METHODS */

    private static function check_security()
    {
        check_ajax_referer('randomTextForLogistraIntegration', 'security');
    }
    private static function check_array($requestVariableName)
    {
        $sanitized = sanitize_textarea_field($_REQUEST[$requestVariableName]);
        $stripped = stripcslashes($sanitized);
        $decoded = json_decode($stripped);
        return $decoded;
    }
    private static function check_textarea($requestVariableName)
    {
        $variable = sanitize_textarea_field($_REQUEST[$requestVariableName]);
        if (
            $variable === 'null' ||
            $variable === 'undefined' ||
            $variable === ''
        ) {
            $variable = null;
        }
        if ($variable === 'true') {
            $variable = 'yes';
        }
        if ($variable === 'false') {
            $variable = 'no';
        }
        return $variable;
    }
    private static function check_field($requestVariableName)
    {
        $variable = sanitize_text_field($_REQUEST[$requestVariableName]);
        if (
            $variable === 'null' ||
            $variable === 'undefined' ||
            $variable === ''
        ) {
            $variable = null;
        }
        if ($variable === 'true') {
            $variable = 'yes';
        }
        if ($variable === 'false') {
            $variable = 'no';
        }
        return $variable;
    }
} // End class AJAX
new Ajax();
