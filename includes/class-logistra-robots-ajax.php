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
            'logistra_update_customer_return_options' => false,
            'logistra_update_sender' => false,
            'logistra_get_shipping_methods_all' => false,
            'logistra_update_transport_products' => false,
            'logistra_update_shipping_method_relation' => false,
            'logistra_get_printers' => false,
            'logistra_get_transport_products' => false,
            'logistra_create_consignment' => false,
            'logistra_create_goods_letter' => false,
            'logistra_get_consignment_defaults' => false,
            'logistra_check_order_for_return' => true,
            'logistra_get_service_partners' => true,
            'logistra_create_customer_return_order' => true,
            'logistra_print_picklist' => false,
            'logistra_complete_picked_order' => true,
            'logistra_get_pages' => false,
            'logistra_get_return_label_settings' => false,
            'logistra_get_user_printer' => false,
            'logistra_set_user_printer' => false,
            'logistra_update_settings' => false,
            'logistra_get_settings' => false,
            'logistra_get_shipping_method_relation_export_settings' => false,
            'logistra_get_shipping_method_relation_priority_settings' => false,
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

    public static function logistra_update_settings()
    {
        try {
            self::check_security();
            $settings = self::check_array('settings');
            foreach ($settings as $key => $value) {
                update_option($key, $value);
            }
            wp_send_json_success(true);
        } catch (\Throwable $error) {
            wp_send_json_error($error->getMessage(), $error->getCode());
        }
    }
    public static function logistra_delete_settings()
    {
        try {
            self::check_security();
            $settings = self::check_array('settings');
            foreach ($settings as $key => $value) {
                delete_option($key);
            }
            wp_send_json_success(true);
        } catch (\Throwable $error) {
            wp_send_json_error($error->getMessage(), $error->getCode());
        }
    }

    public static function logistra_get_settings()
    {
        try {
            self::check_security();
            $settings = self::check_array('settings');
            $values = [];
            foreach ($settings as $key) {
                $values[$key] = get_option($key, null);
            }
            wp_send_json_success($values);
        } catch (\Throwable $error) {
            wp_send_json_error($error->getMessage(), $error->getCode());
        }
    }

    public static function logistra_update_sender()
    {
        try {
            self::check_security();
            $settings = self::check_array('settings');
            // Since we are actually updateing the API key to something else we should clear some options.

            delete_option('logistra-robots-senderid');
            delete_option('logistra-robots-senders');
            delete_option('logistra-robots-sender-name');
            delete_option('logistra-robots-transport-agreements');

            foreach ($settings as $key => $value) {
                update_option($key, $value);
            }

            wp_send_json_success(true);
        } catch (\Throwable $error) {
            wp_send_json_error($error->getMessage(), $error->getCode());
        }
    }

    public static function logistra_get_pages()
    {
        try {
            self::check_security();
            $pages = get_pages();
            wp_send_json_success($pages);
        } catch (\Throwable $error) {
            wp_send_json_error($error->getMessage(), $error->getCode());
        }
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
            Logistra_Robots_Backend::create_picklist($pdf, get_option("logistra-robots-picklist-printer"));


            wp_send_json_success(true);
        } catch (\Throwable $error) {
            wp_send_json_error($error->getMessage(), $error->getCode());
        }
    }

    // TODO _ Fix this so it can receive an array and return array. Check textarea
    public static function logistra_get_transport_products()
    {
        try {
            self::check_security();
            $tp = get_option(
                'logistra-robots-transport-agreements',
                []
            );

            wp_send_json_success($tp);
        } catch (\Throwable $error) {
            wp_send_json_error($error->getMessage(), $error->getCode());
        }
    }

    // TODO _ Fix this so it can receive an array and return array. Check textarea
    public static function logistra_update_transport_products()
    {
        try {
            self::check_security();
            $freightProducts = self::parse_value($_REQUEST['freightProducts']);

            update_option('logistra-robots-transport-agreements', $freightProducts);

            wp_send_json_success(true);
        } catch (\Throwable $error) {
            wp_send_json_error($error->getMessage(), $error->getCode());
        }
    }

    public static function logistra_create_consignment()
    {
        try {
            self::check_security();
            $args = self::check_array("args");
            $useShippingMethod = $args['useShippingMethod'];
            $orderId = $args["orderId"];


            require_once plugin_dir_path(dirname(__FILE__)) .
                'includes/class-logistra-robots-consignment.php';
            require_once plugin_dir_path(dirname(__FILE__)) .
                'includes/class-logistra-robots-backend.php';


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
                Logistra_Robots_Consignment::handle_consignment_respons($return_consignment_response, [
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

            wp_send_json_success([
                'messages' => $handledConsignment,
            ]);
        } catch (\Throwable $error) {
            wp_send_json_error($error->getMessage(), $error->getCode());
        }
    }
    public static function logistra_create_goods_letter()
    {
        try {
            self::check_security();
            $args = self::check_array("args");

            require_once plugin_dir_path(dirname(__FILE__)) .
                'includes/class-logistra-robots-consignment.php';
            require_once plugin_dir_path(dirname(__FILE__)) .
                'includes/class-logistra-robots-backend.php';
            require_once plugin_dir_path(dirname(__FILE__)) .
                'includes/class-logistra-robots-options.php';

            $transport_agreements = get_option('logistra-robots-transport-agreements');
            foreach ($transport_agreements as $ta) {
                if ($ta->identifier === "varebrev_split") {
                    $args["transportAgreementId"] = $ta->ta_id;
                    break;
                }
            }
            if (!$args["transportAgreementId"]) {
                throw new Exception("Fant ikke hovedsending i dine fraktavtaler. Sjekk med Logistra at dette er en del av dine transportavtaler. ");
            }

            $consignment = Logistra_Robots_Consignment::create_json_goods_letter($args);
            $consignmentResponse = Logistra_Robots_Backend::create_consignments($consignment);

            wp_send_json_success([
                'messages' => ["Opprettet hovedsending"],
            ]);
        } catch (\Throwable $error) {
            wp_send_json_error($error->getMessage(), $error->getCode());
        }
    }

    public static function logistra_get_consignment_defaults()
    {

        try {
            self::check_security();
            $args = self::check_array("args");
            $useShippingMethod = $args['useShippingMethod'];
            $orderId = $args["orderId"];
            $args["verification"] = "no";

            require_once plugin_dir_path(dirname(__FILE__)) .
                'includes/class-logistra-robots-consignment.php';

            if ($useShippingMethod === "yes" && $orderId !== null) {
                $output = Logistra_Robots_Consignment::create_consignment_with_shipping_method($args);
                $consignment = Logistra_Robots_Consignment::create_json_consignment($output);
            } else {
                $output = Logistra_Robots_Consignment::create_consignment($args);
                $consignment = Logistra_Robots_Consignment::create_json_consignment($output);
            }
            wp_send_json_success($consignment);
        } catch (\Throwable $error) {
            wp_send_json_error($error->getMessage(), $error->getCode());
        }
    }

    public static function logistra_get_printers()
    {
        try {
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

            // TODO fix return
            wp_send_json_success([
                'error' => false,
                'messages' => [__('Hentet printere.', 'logistra-robots')],
                'printers' => $printers,
            ]);
        } catch (\Throwable $error) {
            wp_send_json_error($error->getMessage(), $error->getCode());
        }
    }

    public static function logistra_get_user_printer()
    {
        try {
            self::check_security();
            // $user_id = wp_get_current_user()->get_site_id();
            $user_printer = get_user_option("logistra-robots-user-printer");
            if (!$user_printer) {
                throw new Exception("Kunne ikke hente bruker spesifikk instilling logistra-robots-user-printer");
            }
            wp_send_json_success($user_printer);
        } catch (\Throwable $error) {
            wp_send_json_error($error->getMessage(), $error->getCode());
        }
    }

    public static function logistra_set_user_printer()
    {
        try {
            self::check_security();
            $printer = self::check_field('printer');
            $user = wp_get_current_user();
            update_user_option($user->data->ID, "logistra-robots-user-printer", $printer);
            wp_send_json_success(true);
        } catch (\Throwable $error) {
            wp_send_json_error($error->getMessage(), $error->getCode());
        }
    }

    public static function logistra_get_shipping_methods_all()
    {
        try {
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
                            if ($shipping_method->enabled === "yes") {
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
            }

            // handle shipping methods without zone
            $zero_zone = $shipping_zones::get_zone_by();
            $zero_zone_shipping_methods = $zero_zone->get_shipping_methods(true);
            foreach ($zero_zone_shipping_methods as $zero_zone_shipping_method) {
                if ($zero_zone_shipping_method->enabled === "yes") {
                    $shippingMethodDTO = array_merge(
                        $shippingMethodDTO,
                        Logistra_Robots_Options::get_shipping_method_data(
                            $zero_zone_shipping_method,
                            $zero_zone->get_zone_name()
                        )
                    );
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
            wp_send_json_success($shippingMethodDTO);
        } catch (\Throwable $error) {
            wp_send_json_error($error->getMessage(), $error->getCode());
        }
    }

    public static function logistra_get_return_label_settings()
    {
        try {
            self::check_security();
            $shippingMethodId = self::check_field('shippingMethod');
            require_once plugin_dir_path(dirname(__FILE__)) .
                'includes/class-logistra-robots-options.php';

            $return_label_settings = Logistra_Robots_Options::get_shipping_method_return_label($shippingMethodId);
            wp_send_json_success($return_label_settings);
        } catch (\Throwable $error) {
            wp_send_json_error($error->getMessage(), $error->getCode());
        }
    }

    public static function logistra_get_shipping_method_relation_export_settings()
    {
        try {
            self::check_security();
            $shippingMethodId = self::check_field('shippingMethod');
            require_once plugin_dir_path(dirname(__FILE__)) .
                'includes/class-logistra-robots-options.php';

            $export_settings = Logistra_Robots_Options::get_shipping_method_export_settings($shippingMethodId);
            wp_send_json_success($export_settings);
        } catch (\Throwable $error) {
            wp_send_json_error($error->getMessage(), $error->getCode());
        }
    }

    public static function logistra_get_shipping_method_relation_priority_settings()
    {
        try {
            self::check_security();
            $shippingMethodId = self::check_field('shippingMethod');
            require_once plugin_dir_path(dirname(__FILE__)) .
                'includes/class-logistra-robots-options.php';

            $settings = Logistra_Robots_Options::get_shipping_method_priority_settings($shippingMethodId);
            wp_send_json_success($settings['priority']);
        } catch (\Throwable $error) {
            wp_send_json_error($error->getMessage(), $error->getCode());
        }
    }


    public static function logistra_update_shipping_method_relation()
    {
        try {
            self::check_security();
            $settings = self::check_array('settings');
            $shippingMethodId = self::check_field('shippingMethodId');

            foreach ($settings as $key => $value) {
                update_option($key, $value);
            }

            // fallbackFreightProduct special case
            require_once plugin_dir_path(dirname(__FILE__)) .
                'includes/class-logistra-robots-options.php';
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

            wp_send_json_success($shipping_method_data);
        } catch (\Throwable $error) {
            wp_send_json_error($error->getMessage(), $error->getCode());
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
        try {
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
                        throw new Exception('Feil ved å finne retur produkt for transportprodukt.');
                    }
                }
            }

            update_option(
                'logistra-robots-customer-return-methods',
                $customerReturnMethods
            );

            wp_send_json_success(true);
        } catch (\Throwable $error) {
            wp_send_json_error($error->getMessage(), $error->getCode());
        }
    }

    /* PUBLIC METHODS */

    public static function logistra_get_service_partners()
    {
        try {
            self::check_security();
            $shippingMethodId = self::check_field('shippingMethodId');
            $freightProductId = self::check_field('freightProductId');
            $country = self::check_field('country');
            $postcode = self::check_field('postcode');

            if ($country === null) {
                $country = WC()->customer->get_shipping_country();
            }
            if ($postcode === null) {
                $postcode = WC()->customer->get_shipping_postcode();
            }

            // If cant get this dont get service partners
            if ($country === null || $country === "") {
                throw new Exception("Trenger land pakken skal til for å hente utleveringssteder.");
            }
            if ($postcode === null || $postcode === "") {
                throw new Exception("Trenger postkode pakken skal til for å hente utleveringssteder.");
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
                    wp_send_json_success($transient);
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
                    wp_send_json_success($transient);
                }
            } else {
                throw new Exception("Trenger frakt metode eller transport produkt.");
            }

            // Need freightProductId if not set. 
            if ($freightProductId === null) {
                $shippingMethodOptions = Logistra_Robots_Options::get_shipping_method_options($shippingMethodId);
                $freightProductId = $shippingMethodOptions['productIdentifier'];
            }
            // TODO CONVERT TO OBJECT
            $transportAgreement = Logistra_Robots_Options::get_transport_agreement_for_shipping_method($freightProductId);

            if (!$transportAgreement->service_partner_possible) {
                throw new Exception("Dette transportproduktet har ikke mulighet for utleveringsted.");
            }
            $carrier = $transportAgreement->ta_carrier->identifier;
            require_once plugin_dir_path(dirname(__FILE__)) .
                'includes/class-logistra-robots-cargonizer.php';

            $logistra_cargonizer = new Logistra_Robots_Cargonizer();

            $service_partners = $logistra_cargonizer->get_service_partners(
                $country,
                $postcode,
                $carrier,
                $freightProductId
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

            wp_send_json_success($service_partners);
        } catch (\Throwable $error) {
            wp_send_json_error($error->getMessage(), $error->getCode());
        }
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
        try {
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

            $transportAgreementId = $transportAgreement->ta_id;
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

            $consignmentId = $consignmentResponse->cargonizerShipment->number
                ? $consignmentResponse->{'number'}
                : 'NO NUMBER FOUND';

            $consignmentResults = [
                'label' => '',
                'tracking' => '',
                'net' => '',
                'gross' => '',
            ];
            $consignmentResults['label'] = $consignmentResponse->cargonizerShipment->consignmentPdf;

            $consignmentResults['tracking'] = $consignmentResponse->cargonizerShipment->trackingUrl;

            $consignmentResults['net'] = $consignmentResponse->cargonizerShipment->costNet;

            $consignmentResults['gross'] = $consignmentResponse->cargonizerShipment->costGross;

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
        } catch (\Throwable $error) {
            wp_send_json_error($error->getMessage(), $error->getCode());
        }
    }

    public static function logistra_complete_picked_order()
    {
        try {
            self::check_security();
            $orderId = self::check_field('orderId');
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
            wp_send_json_success($response_text);
        } catch (\Throwable $error) {
            wp_send_json_error($error->getMessage(), $error->getCode());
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
        $decodedArray = json_decode($stripped);
        if (is_object($decodedArray)) {
            $decodedArray = json_decode($stripped, true);
        }
        $array = [];
        foreach ($decodedArray as $key => $value) {
            $stripped_key = is_string($key) ? stripcslashes($key) : $key;
            $array[$stripped_key] = self::parse_value($value);
        }
        if (count($array) === 0) {
            return null;
        }
        return $array;
    }
    private static function check_field($requestVariableName)
    {
        $variable = sanitize_text_field($_REQUEST[$requestVariableName]);
        return  self::parse_value($variable);
    }

    private static function parse_value($variable)
    {
        if (is_array($variable) || is_object($variable)) {
            return $variable;
        }
        // pare array
        if (substr($variable, 0, 1) === "[" && substr($variable, strlen($variable) - 1, 1) === "]") {
            $variable = json_decode(stripslashes($variable));
            $last_error = json_last_error_msg();
            if ($last_error !== "No error") {
                throw new Exception($last_error);
            }
            return $variable;
        }
        // parse object
        if (substr($variable, 0, 1) === "{" && substr($variable, strlen($variable) - 1, 1) === "}") {
            $decoded_first = json_decode($variable, true, 512, JSON_THROW_ON_ERROR);
            if ($decoded_first === null) {
                $variable = json_decode($variable, true);
            } else {
                $variable = $decoded_first;
            }
            $last_error = json_last_error_msg();
            if ($last_error !== "No error") {
                throw new Exception($last_error);
            }
            return $variable;
        }
        if (
            $variable === 'null' ||
            $variable === 'undefined' ||
            $variable === ''
        ) {
            $variable = null;
        }
        if ($variable === 'true' || $variable === true) {
            $variable = 'yes';
        }
        if ($variable === 'false' || $variable === false) {
            $variable = 'no';
        }
        return $variable;
    }
} // End class AJAX
new Ajax();
