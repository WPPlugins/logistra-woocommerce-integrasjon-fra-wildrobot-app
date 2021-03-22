<?php

/**
 * The admin-specific functionality of the plugin.
 *
 * @link       https://wildrobot.app/logistra
 * @since      1.0.0
 *
 * @package    Logistra_Robots
 * @subpackage Logistra_Robots/admin
 */


/**
 * The admin-specific functionality of the plugin.
 *
 * Defines the plugin name, version, and two examples hooks for how to
 * enqueue the admin-specific stylesheet and JavaScript.
 *
 * @package    Logistra_Robots
 * @subpackage Logistra_Robots/admin
 * @author     Robertosnap <robertosnap+spam@pm.me>
 */
class Logistra_Robots_Admin
{
    /**
     * The ID of this plugin.
     *
     * @since    1.0.0
     * @access   private
     * @var      string    $plugin_name    The ID of this plugin.
     */
    private $plugin_name;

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
     * @param      string    $plugin_name       The name of this plugin.
     * @param      string    $version    The version of this plugin.
     */

    public function __construct($plugin_name, $version)
    {
        $this->plugin_name = $plugin_name;
        $this->version = $version;

        $this->setting_name = 'logistra_robots';
        $this->securityNounce = 'randomTextForLogistraIntegration';

        add_filter('woocommerce_settings_tabs_array', [$this, 'addSettingsTab'], 90);
        add_action('woocommerce_settings_tabs_' . $this->setting_name . '_tab', [$this, 'settingsTab']);
        add_action('woocommerce_shipping_zone_method_deleted', [$this, 'deleteTransportRelation'], 10, 3);

        // Send order button
        add_action('woocommerce_admin_order_actions_end', [$this, 'sendOrderAction',]);

        // Checkout field for service partner
        add_action('woocommerce_admin_order_data_after_shipping_address', [$this, 'add_service_partner_picker_field_to_checkout'], 10, 1);

        // Filter for static weight
        add_filter('logistra_robots_set_order_weight', [$this, 'set_static_weight_on_transports'], 10, 2);

        // Add tracking URL to order emails
        add_filter('woocommerce_email_order_meta_fields', [$this, 'display_tracking_in_email'], 10, 3);

        // Add box on edit order screen
        add_action('add_meta_boxes_shop_order', [$this, 'robots_logistra_box_send',]);
        add_action('add_meta_boxes_shop_order', [$this, 'robots_logistra_box_return',]);

        // Add SubMenu
        add_action('admin_menu', [$this, 'robots_logistra_submenu_page'], 99);

        // Send order when proccessed
        add_action('woocommerce_order_status_completed', [$this, 'send_order'], 10);

        // Adding to admin order list bulk dropdown a custom action 'send_order_transport'
        add_filter('bulk_actions-edit-shop_order', [$this, 'bulk_actions_send_order_transport'], 20, 1);
        add_filter('bulk_actions-edit-shop_order', [$this, 'bulk_actions_picklist_order'], 20, 1);
        // Action for bulk
        add_filter('handle_bulk_actions-edit-shop_order', [$this, 'bulk_action_send_order_transport'], 10, 3);
        add_filter('handle_bulk_actions-edit-shop_order', [$this, 'bulk_action_picklist_order'], 10, 3);
        // The results notice from bulk action on orders
        add_action('admin_notices', [$this, 'bulk_action_send_order_transport_admin_notice',]);
        add_action('admin_notices', [$this, 'bulk_action_picklist_order_admin_notice',]);

        // Add email for customer returns
        add_filter('woocommerce_email_classes', [$this, 'add_customer_return_woocommerce_email'], 10);
        // trigger the email, we MUST initaite the WC()->mailer() class first
        add_action('trigger_customer_return_woocommerce_email', [$this, 'trigger_customer_return_woocommerce_email'], 11);

        // Custom hook to send orders
        add_action("logistra-robots-send-order", [$this, 'send_order', 10, 1]);

        // Add qrcode to packing slip
        add_action('wpo_wcpdf_after_document_label', [$this, 'logistra_robots_packing_slip_qr_code'], 10, 2);
    }

    function wcpdf_custom_mm_page_size($paper_format, $template_type)
    {
        if (get_option("logistra-robots-picklist-active") === "yes") {
            // change the values below
            $width = 102; //mm!
            $height = 192; //mm!

            //convert mm to points
            $paper_format = array(0, 0, ($width / 25.4) * 72, ($height / 25.4) * 72);
        }

        return $paper_format;
    }


    function wpo_wcpdf_custom_styles($document_type, $document)
    {
        if (get_option("logistra-robots-picklist-active") === "yes") {
?>
            @page {
            margin-top: 2mm;
            margin-bottom: 2mm;
            margin-left: 4mm;
            margin-right: 2mm;
            }

            .document-type-label {
            float:left;
            }

            h1 {
            font-size: 8pt;
            margin: 5mm 0;
            }

            body {
            font-size: 6pt;
            }

            table.head {
            margin-bottom: 2mm;
            }
            <?php
        }
    }

    // ADD QR CODE to packing slip 
    function logistra_robots_packing_slip_qr_code($template_type, $order)
    {
        if (get_option("logistra-robots-picklist-active") === "yes") {
            $order_id = $order->get_id();
            require_once plugin_dir_path(dirname(__FILE__)) .
                'includes/class-logistra-robots-utils.php';

            $qr_url = Logistra_Robots_Utils::picklist_qr_code_url($order_id);

            // $document = wcpdf_get_document($template_type, $order);
            if ($template_type == 'packing-slip') {
            ?>

                <div class="qr-code" style="display:inline;">
                    <img src="<?php echo $qr_url ?>">
                </div>
<?php
            }
        }
    }
    public function add_customer_return_woocommerce_email($email_classes)
    {
        $modules = get_option('logistra-robots-modules', []);
        if (is_array($modules) && in_array('customerReturn', $modules)) {
            // include our custom email class
            require_once plugin_dir_path(dirname(__FILE__)) . '/includes/class-wc-customer-return-email.php';

            // add the email class to the list of email classes that WooCommerce loads
            $email_classes['WC_Customer_Return_Email'] = new WC_Customer_Return_Email();
        }
        return $email_classes;
    }

    public function trigger_customer_return_woocommerce_email($args)
    {
        $modules = get_option('logistra-robots-modules', []);
        if (in_array('customerReturn', $modules)) {
            $mailer = WC()->mailer();
            $mailer->emails['WC_Customer_Return_Email']
                ->trigger($args);
        }
    }

    public function bulk_action_send_order_transport_admin_notice()
    {
        if (empty($_REQUEST['orders_sent_transport'])) {
            return;
        } // Exit
        $count = intval($_REQUEST['processed_count']);
        $count_error = intval($_REQUEST['errors_count']);

        printf('<div id="message" class="updated fade"><p>' . _n('Sendte %s / %s ordre for transport.', 'Sendte %s / %s ordre for transport. Sjekk Woocommerce -> Status -> Logs -> logistra-robots-bulk-.log for å se årsak.', $count_error + 1, 'orders_sent_transport') . '</p></div>', $count, $count + $count_error);
    }

    public function bulk_action_picklist_order_admin_notice()
    {
        if (empty($_REQUEST['picklist_order'])) {
            return;
        } // Exit
        $count = intval($_REQUEST['processed_count']);
        $count_error = intval($_REQUEST['errors_count']);

        printf('<div id="message" class="updated fade"><p>' . _n('Lagde %s / %s plukklister.', 'Lagde %s / %s plukklister. Sjekk Woocommerce -> Status -> Logs -> logistra-robots-picklist-.log for å se årsak.', $count_error + 1, 'orders_sent_transport') . '</p></div>', $count, $count + $count_error);
    }

    public function bulk_action_picklist_order($redirect_to, $action, $post_ids)
    {
        if ($action !== 'picklist_order') {
            return $redirect_to;
        } // Exit
        // change layout and style on packing-slip so it fits printer.
        add_filter('wpo_wcpdf_paper_format', [__CLASS__, 'wcpdf_custom_mm_page_size'], 10, 2);
        add_action('wpo_wcpdf_custom_styles', [__CLASS__, 'wpo_wcpdf_custom_styles'], 10, 2);
        $logger = new WC_Logger();
        $context = ['source' => 'logistra-robots-picklist'];
        $logger->info('_________Startet bulk plukkliste generering______________', $context);
        $logger->info(wc_print_r($post_ids, true), $context);

        $processed_ids = [];
        $error_ids = [];
        require_once plugin_dir_path(dirname(__FILE__)) .
            'includes/class-logistra-robots-utils.php';
        require_once plugin_dir_path(dirname(__FILE__)) .
            'includes/class-logistra-robots-backend.php';

        foreach ($post_ids as $order_id) {
            try {
                if (empty($order_id)) {
                    throw new Exception(__('Må ha ordre id for å generere plukkliste.', 'logistra-robots'));
                }

                // Create and send a ready PDF picklist for print
                $pdf = Logistra_Robots_Utils::create_picklist_pdf($order_id);
                $picklist_res = Logistra_Robots_Backend::create_picklist($pdf, get_option("logistra-robots-picklist-printer"));
            } catch (\Throwable $error) {
                $logger->error("Feil ordre ID: " . $order_id . ". " . $error->getMessage(), $context);
                $error_ids[] = $order_id;
                continue;
            }

            $logger->info("Opprettet plukkliste for " . $order_id . " med bulk. " . wc_print_r($picklist_res, true), $context);
            $processed_ids[] = $order_id;
        }

        return $redirect_to = add_query_arg(['picklist_order' => 1, 'processed_count' => count($processed_ids), 'errors_count' => count($error_ids), 'processed_ids' => implode(',', $processed_ids),], $redirect_to);
    }

    public function bulk_action_send_order_transport($redirect_to, $action, $post_ids)
    {
        if ($action !== 'send_order_transport') {
            return $redirect_to;
        } // Exit
        $logger = new WC_Logger();
        $context = ['source' => 'logistra-robots-bulk'];
        $logger->info('_________Startet bulk send ordre for transport______________', $context);
        $logger->info(wc_print_r($post_ids, true), $context);

        $processed_ids = [];
        $error_ids = [];

        foreach ($post_ids as $orderId) {

            try {
                require_once plugin_dir_path(dirname(__FILE__)) . 'includes/class-logistra-robots-consignment.php';
                require_once plugin_dir_path(dirname(__FILE__)) . 'includes/class-logistra-robots-backend.php';

                $args = ["orderId" => $orderId];
                $output = Logistra_Robots_Consignment::create_consignment_with_shipping_method($args);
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
                $consignment = Logistra_Robots_Consignment::create_json_consignment($output);
                $consignmentResponse = Logistra_Robots_Backend::create_consignments($consignment);
                $handledConsignment = Logistra_Robots_Consignment::handle_consignment_respons($consignmentResponse, ['orderId' => $orderId, "title" => "Levering opprettet med bulk"]);
            } catch (\Throwable $error) {
                $logger->error("Feil orderId: " . $orderId . ". " . $error->getMessage(), $context);
                $error_ids[] = $orderId;
                continue;
            }

            $logger->info("Sent orderId " . $orderId . " med bulk. " . wc_print_r($handledConsignment, true), $context);
            $processed_ids[] = $orderId;
        }

        return $redirect_to = add_query_arg(['orders_sent_transport' => 1, 'processed_count' => count($processed_ids), 'errors_count' => count($error_ids), 'processed_ids' => implode(',', $processed_ids),], $redirect_to);
    }

    public function bulk_actions_send_order_transport($actions)
    {
        $actions['send_order_transport'] = __('Send ordre med transport', 'logistra-robots');
        return $actions;
    }

    public function bulk_actions_picklist_order($actions)
    {
        if (get_option("logistra-robots-picklist-active") === "yes") {
            $actions['picklist_order'] = __('Lag plukkliste ', 'logistra-robots');
        }
        return $actions;
    }

    public function send_order($order_id)
    {
        $send_order_on_complete_order = get_option('logistra-robots-setting-send-consignment-on-complete-order', null) === 'yes';
        if ($send_order_on_complete_order) {
            try {
                $logger = new WC_Logger();
                $context = ['source' => 'logistra-robots-send'];
                require_once plugin_dir_path(dirname(__FILE__)) . 'includes/class-logistra-robots-consignment.php';
                require_once plugin_dir_path(dirname(__FILE__)) . 'includes/class-logistra-robots-backend.php';

                $args = ["orderId" => $order_id];
                $output = Logistra_Robots_Consignment::create_consignment_with_shipping_method($args);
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
                $consignment = Logistra_Robots_Consignment::create_json_consignment($output);
                $consignmentResponse = Logistra_Robots_Backend::create_consignments($consignment);
                $handledConsignment = Logistra_Robots_Consignment::handle_consignment_respons($consignmentResponse, ['orderId' => $order_id,]);
                $logger->info("Sent ordre id " . $order_id . " ved fullføring av ordre. " . wc_print_r($handledConsignment, true), $context);
            } catch (Exception $error) {
                $logger->error("Feil orderId: " . $order_id . " ved fullføring av ordre. " . $error->getMessage(), $context);
                echo 'Caught exception: ', $error->getMessage(), "\n";
            }
        }
    }

    public function robots_logistra_submenu_page()
    {
        add_submenu_page('woocommerce', 'Transport', 'Transport', 'manage_options', admin_url('admin.php?page=wc-settings&tab=logistra_robots_tab'));
    }

    public function robots_logistra_box_send()
    {
        add_meta_box('logistra_robots_send', __('Frakt', 'logistra-robots'), [$this, 'robots_logistra_box_content_send'], 'shop_order', 'side', 'high');
    }

    public function robots_logistra_box_return()
    {
        add_meta_box('logistra_robots_return', __('Retur', 'logistra-robots'), [$this, 'robots_logistra_box_content_return'], 'shop_order', 'side', 'high');
    }

    public function robots_logistra_box_content_send()
    {
        $order_id = intval($_GET['post']);

        // To show if order has been sent
        $sent = get_post_meta($order_id, 'logistra-robots-sent', true) == 'yes' ? 'true' : 'false';

        echo "<div id='logistra-robots-send-order-content-box' data-id=" . $order_id . ' data-sent=' . $sent . ' ></div>';

        // Add picklist if active to the order content box
        if (get_option("logistra-robots-picklist-active") === "yes") {
            $picked = get_post_meta($order_id, 'logistra-robots-picked', true) == 'yes' ? 'true' : 'false';

            echo "<div id='logistra-robots-picklist-content-box' data-id=" . $order_id . ' data-picked=' . $picked . ' ></div>';
        }
    }

    public function robots_logistra_box_content_return()
    {
        $order_id = intval($_GET['post']);

        // To show if order has been sent
        $sent = get_post_meta($order_id, 'logistra-robots-sent', true) == 'yes' ? 'true' : 'false';

        echo "<div id='logistra-robots-return-order-content-box' data-id=" . $order_id . ' data-sent=' . $sent . '></div>';
    }

    public function display_tracking_in_email($fields, $sent_to_admin, $order)
    {
        $tracking_url = get_post_meta($order->get_id(), 'logistra-robots-tracking-url', true);

        if (get_option('logistra-robots-freight-track-url-email', null) !== 'no' && strlen($tracking_url) > 0) {
            $tracking_field = ['label' => __('Sporing', 'logistra-robots'), 'value' => __(wp_sprintf('<a href="%s">Klikk her</a>', $tracking_url))];
            array_push($fields, apply_filters("logistra-robots-freight-track-email-field", $tracking_field, $fields, $sent_to_admin, $order));
        }

        return $fields;
    }

    public function set_static_weight_on_transports($weight, $order_id)
    {
        if (get_option('logistra-robots-static-weight-on-orders', 'no') == 'yes') {
            $weight = get_option('logistra-robots-static-weight-in-kg', 0);
        }
        return $weight;
    }

    public function add_service_partner_picker_field_to_checkout($order)
    {
        echo '<p><strong>' . __('Utleveringssted') . ':</strong> ' . get_post_meta($order->get_id(), '_shipping_service_partner', true) . '</p>';
    }

    function sendOrderAction($order)
    {
        // We need to attach some data to the DOM element to instantiate the REACT components correctly and wihtout extra backend calls
        // To show if order has been sent
        $sent = get_post_meta($order->get_id(), 'logistra-robots-sent', true) == 'yes' ? 'true' : 'false';
        // To distiguish each button /vue instance
        $order_id = $order->get_id();
        echo "<div class='logistra-robots-send-order' data-id=" . $order_id . ' data-sent=' . $sent . ' ></div>';

        if (get_option("logistra-robots-picklist-active") === "yes") {
            $picked = get_post_meta($order_id, 'logistra-robots-picked', true) == 'yes' ? 'true' : 'false';

            echo "<div class='logistra-robots-picklist-order' data-id=" . $order_id . ' data-picked=' . $picked . ' ></div>';
        }
    }

    public function addSettingsTab($settings_tabs)
    {
        $tab_name = $this->setting_name . '_tab';
        $settings_tabs[$tab_name] = __('Logistra', 'logistra-robots');
        return $settings_tabs;
    }

    public function settingsTab()
    {
        if (!current_user_can('manage_options')) {
            _e('You dont have permission to manage options. Please contact site administrator', 'logistra-robots');
            return;
        }

        echo "<div id='logistra-robot-react-settings-app'>Loading...</div>";
        // echo "<div class='logistra-robots-send-order' data-id=12 data-sent=true></div>";

    }

    /* When shipment method is delete, clean up the option. */
    public function deleteTransportRelation($instance_id, $method_id, $id)
    {
        delete_option('logistra-robots-shipping-relation-' . $method_id . ':' . $instance_id);
        delete_option('logistra-robots-shipping-relation-' . $method_id . ':' . $instance_id);
        delete_option('logistra-robots-shipping-relation-transport-agreement-' . $method_id . ':' . $instance_id);
        delete_option('logistra-robots-shipping-relation-services-' . $method_id . ':' . $instance_id);
        delete_option('logistra-robots-shipping-relation-selected-printer-' . $method_id . ':' . $instance_id);
        delete_option('logistra-robots-shipping-relation-selected-print-time-' . $method_id . ':' . $instance_id);
        delete_option('logistra-robots-shipping-relation-selected-transfer-time-' . $method_id . ':' . $instance_id);
    }

    /**
     * Register the stylesheets for the admin area.
     *
     * @since    1.0.0
     */
    public function enqueue_styles()
    {
        // wp_enqueue_style($this->plugin_name, plugin_dir_url(__FILE__) . 'css/logistra-robots-admin.css', array(), $this->version, 'all');

    }

    /**
     * Register the JavaScript for the admin area.
     *
     * @since    1.0.0
     */
    public function enqueue_scripts()
    {
        // delete_option('logistra-robots-transport-agreements');
        $wc_statuses = wc_get_order_statuses();
        $user = wp_get_current_user();
        $caps = $user->allcaps;
        $php_to_js_variables = array(
            'version' => "woo_plugin_" . $this->version,
            'wc_ajax_url' => WC()->ajax_url(),
            'security' => wp_create_nonce($this->securityNounce),
            'wc_caps' => $caps,
            'wc_statuses' => $wc_statuses,
            'apikey' => get_option('logistra-robots-apikey', null),
            'apikeyV1' => get_option('logistra-robots-apikey-v1', null),
            'token' => get_option('logistra-robots-token', null),
            'tokenV1' => get_option('logistra-robots-token-v1', null),
            'modules' => get_option('logistra-robots-modules', []),
            'settingsCurrentTab' => get_option('logistra-robots-settings-current-tab', null),
            'senderid' => get_option('logistra-robots-senderid', null),
            'senderName' => get_option('logistra-robots-sender-name', null),
            'printers' => get_option('logistra-robots-printers', []),
            'woocommerceEmail' => get_option('admin_email'),
            'woocommercePageTitle' => site_url(),
            'woocommerceShopName' => get_bloginfo('name'),
            'woocommerceDimensionUnit' => get_option('woocommerce_dimension_unit'),
            'migrations' => get_option('logistra-robots-migrations', []),
            'wildrobotUsername' => get_option('logistra-robots-wildrobot-username', null),
            // 'printerDefault' => get_option('logistra-robots-printer-default', null),
            // 'printerInterval' => get_option('logistra-robots-printer-interval', null),
            // 'printerIntervalTime' => get_option('logistra-robots-printer-interval-time', null),
            // 'completeOrder' => get_option('logistra-robots-setting-complete-order', null),
            // 'sendConsignmentOnCompleteOrder' => get_option('logistra-robots-setting-send-consignment-on-complete-order', null),
            // 'pickupPointCart' => get_option('logistra-robots-pickuppoint-cart', 'yes'),
            // 'pickupPointCheckout' => get_option('logistra-robots-pickuppoint-checkout', 'yes'),
            // 'addOrgNameToOrder' => get_option('logistra-robots-add-org-name-to-order', 'no'),
            // 'staticWeightOnOrders' => get_option('logistra-robots-static-weight-on-orders', 'no'),
            // 'staticWeightInKg' => get_option('logistra-robots-static-weight-in-kg', 0),
            // 'transferMethod' => get_option('logistra-robots-selected-transfer-method', null),
            // 'transferTime' => get_option('logistra-robots-selected-transfer-time', null),
            // 'consignmentDescriptionProductNames' => get_option('logistra-robots-consignment-description-product-names', null),
            // 'returnAddress1' => get_option('logistra-robots-return-address-address1', ''),
            // 'returnAddress2' => get_option('logistra-robots-return-address-address2', ''),
            // 'returnCity' => get_option('logistra-robots-return-address-city', ''),
            // 'returnCountry' => get_option('logistra-robots-return-address-country', ''),
            // 'returnPostcode' => get_option('logistra-robots-return-address-postcode', ''),
            // 'useTableRateIntegration' => get_option('logistra-robots-use-table-rate-integration', null),
            // 'activatedManualPickup' => get_option('logistra-robots-activated-manual-pickup', null),
            // 'freightTrackUrlEmail' => get_option('logistra-robots-freight-track-url-email', 'yes'),
            // 'freeFreightNotice' => get_option('logistra-robots-free-freight-notice', ''),
            // 'freeFreightAlmostValue' => get_option('logistra-robots-free-freight-almost-value', 0),
            // 'returnDaysDeadline' => get_option('logistra-robots-setting-customer-return-days-deadline', 14),
            // 'picklistActive' => get_option('logistra-robots-picklist-active', "no"),
            // 'picklistPrinter' => get_option('logistra-robots-picklist-printer', null),
            // 'picklistShowDescription' => get_option('logistra-robots-picklist-show-description', 'no'),
            // 'picklistPage' => get_option('logistra-robots-picklist-page', null),
            // 'fallbackFreightProduct' => get_option('logistra-robots-fallback-freight-product', 'no'),
            // 'calculateVolume' => get_option('logistra-robots-calculate-volume', 'no'),
            // 'completeOrderToStatus' => get_option('logistra-robots-setting-complete-order-to-status', null),
            // 'customerReturnMethods' => json_encode(get_option('logistra-robots-customer-return-methods', [])),
        );

        /*
            Settings.js
        */
        // if (array_key_exists('tab', $_GET) && $_GET['tab'] === 'logistra_robots_tab') {
        //     wp_enqueue_script($this->plugin_name . '-stripe', 'https://js.stripe.com/v3/', null, $this->version, false);
        // }

        $adminJs = $this->get_hashed_js_dir_url('partials/frontend', 'admin');
        wp_enqueue_script($this->plugin_name . '-logistra-admin-js', $adminJs, null, $this->version, true);
        wp_localize_script($this->plugin_name . '-logistra-admin-js', 'logistraRobotsAdmin', $php_to_js_variables);
    }

    public function get_hashed_js_dir_url($folder, $file)
    {
        $files = glob(plugin_dir_path(__FILE__) . $folder . '/' . $file . '*.js');
        if (!empty($files)) {
            $full_path = $files[0];
            $app_pos = strpos($full_path, $file . '.');
            $file_name = substr($full_path, $app_pos);
            return plugin_dir_url(__FILE__) . $folder . '/' . $file_name;
        } else {
            // var_dump("Cannot get WildRobot JS files for => " . $folder . '/' . $file);
            return 'http://localhost:3000/static/js/bundle.js';
        }
    }
}
