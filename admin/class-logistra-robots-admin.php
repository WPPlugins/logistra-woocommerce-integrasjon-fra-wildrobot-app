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

        add_filter('woocommerce_settings_tabs_array', array($this, 'addSettingsTab'), 90);
        add_action('woocommerce_settings_tabs_' . $this->setting_name . '_tab', array($this, 'settingsTab'));
        add_action('woocommerce_admin_order_actions_start', array($this, 'sendOrderAction'));
        add_action('woocommerce_shipping_zone_method_deleted', array($this, 'deleteTransportRelation'), 10, 3);

        // Checkout field for service partner
        add_action('woocommerce_admin_order_data_after_shipping_address', array($this, 'add_service_partner_picker_field_to_checkout'), 10, 1);

        // Filter for static weight
        add_filter('logistra_robots_set_order_weight', array($this, 'set_static_weight_on_transports'), 10, 2);

        // Add tracking URL to order emails
        add_filter('woocommerce_email_order_meta_fields', array($this, 'display_tracking_in_email'), 10, 3);

        // Add box on edit order screen
        add_action('add_meta_boxes_shop_order', array($this, 'robots_logistra_box_send'));
        add_action('add_meta_boxes_shop_order', array($this, 'robots_logistra_box_return'));
    }

    public function robots_logistra_box_send()
    {
        add_meta_box(
            'logistra_robots_send',
            __('Frakt', 'logistra-robots'),
            array($this, 'robots_logistra_box_content_send'),
            'shop_order',
            'side',
            'high'
        );
    }

       public function robots_logistra_box_return()
    {
        add_meta_box(
            'logistra_robots_return',
            __('Retur', 'logistra-robots'),
            array($this, 'robots_logistra_box_content_return'),
            'shop_order',
            'side',
            'high'
        );
    }

    public function robots_logistra_box_content_send()
    {
        $order_id = intval($_GET['post']);

        // To show if order has been sent
        $sent = (get_post_meta($order_id, 'logistra-robots-sent', true) == 'yes') ? "true" : "false";

        echo "<div class='logistra-robots-send-order' data-id=" . $order_id . " data-sent=" . $sent . "></div>";
    }

     public function robots_logistra_box_content_return()
    {
        $order_id = intval($_GET['post']);

        // To show if order has been sent
        $sent = (get_post_meta($order_id, 'logistra-robots-sent', true) == 'yes') ? "true" : "false";

        echo "<div class='logistra-robots-return-order' data-id=" . $order_id . " data-sent=" . $sent . "></div>";
    }

    public function display_tracking_in_email($fields, $sent_to_admin, $order)
    {
        array_push($fields, array(
            'label' => __('Sporing', 'logistra-robots'),
            'value' => get_post_meta($order->get_id(), 'logistra-robots-tracking-url', true),
        ));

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

    /**
     * These buttons will be controlled by VUE. They are instanced with vue\src\main.js and controlled vue\src\sendOrderButton.vue
     * 
     *
     * @param  mixed $order
     *
     * @return void
     */
    function sendOrderAction($order)
    {
        // We need to attach some data to the DOM element to instantiate the VUE components correctly and wihtout extra backend calls
        // To show if order has been sent
        $sent = (get_post_meta($order->get_id(), 'logistra-robots-sent', true) == 'yes') ? "true" : "false";
        // To distiguish each button /vue instance
        $order_id = $order->get_id();
        echo "<div class='logistra-robots-send-order' data-id=" . $order_id . " data-sent=" . $sent . "></div>";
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

        echo "<div id='logistra-settings'>Loading</div>";
    }

    /* When shipment method is delete, clean up the option. */
    public function deleteTransportRelation($instance_id, $method_id, $id)
    {
        delete_option('logistra-robots-shipping-relation-' . $method_id . ':' . $instance_id);
    }

    /**
     * Register the stylesheets for the admin area.
     *
     * @since    1.0.0
     */
    public function enqueue_styles()
    {

        /**
         * This function is provided for demonstration purposes only.
         *
         * An instance of this class should be passed to the run() function
         * defined in Logistra_Robots_Loader as all of the hooks are defined
         * in that particular class.
         *
         * The Logistra_Robots_Loader will then create the relationship
         * between the defined hooks and the functions defined in this
         * class.
         */

        wp_enqueue_style($this->plugin_name, plugin_dir_url(__FILE__) . 'css/logistra-robots-admin.css', array(), $this->version, 'all');
    }

    /**
     * Register the JavaScript for the admin area.
     *
     * @since    1.0.0
     */
    public function enqueue_scripts()
    {

        /**
         * This function is provided for demonstration purposes only.
         *
         * An instance of this class should be passed to the run() function
         * defined in Logistra_Robots_Loader as all of the hooks are defined
         * in that particular class.
         *
         * The Logistra_Robots_Loader will then create the relationship
         * between the defined hooks and the functions defined in this
         * class.
         */

        wp_enqueue_script($this->plugin_name . '-stripe', "https://js.stripe.com/v3/", array('jquery'), $this->version, false);
        wp_enqueue_script($this->plugin_name . '-admin', plugin_dir_url(__FILE__) . 'js/logistra-robots-admin.js', array('jquery'), $this->version, false);

        // Vue cli outputs files different when running watch and building. Use path to check for file and URL to enqueue
        if (file_exists(plugin_dir_path(__FILE__) . 'partials/logistra-settings/app.js')) {
            $appjs = plugin_dir_url(__FILE__) . 'partials/logistra-settings/app.js';
        } else if (!empty(glob(plugin_dir_path(__FILE__) . 'partials/logistra-settings/js/app*.js'))) {
            $full_path = glob(plugin_dir_path(__FILE__) . 'partials/logistra-settings/js/app*.js')[0];
            $app_pos = strpos($full_path, "app.");
            $file_name = substr($full_path, $app_pos);
            $appjs = plugin_dir_url(__FILE__) . 'partials/logistra-settings/js/' . $file_name;
        } else {
            var_dump("Cannot get JS files");
        }

        wp_enqueue_script($this->plugin_name . '-logistra-settings', $appjs, array('jquery'), $this->version, true);
        wp_localize_script(
            $this->plugin_name . '-logistra-settings',
            'logistraSettings',
            array(
                'wc_ajax_url' => WC()->ajax_url(),
                'security' => wp_create_nonce($this->securityNounce),
                'apikey' => get_option('logistra-robots-apikey', null),
                'token' => get_option('logistra-robots-token', null),
                'settingsCurrentTab' => get_option('logistra-robots-settings-current-tab', null),
                'senderid' => get_option('logistra-robots-senderid', null),
                'senderName' => get_option('logistra-robots-sender-name', null),
                'woocommercePageTitle' => site_url(),
                'woocommerceShopName' => get_bloginfo("name"),
                'transportAgreementsHash' => get_option('logistra-robots-transport-agreements-hash', null),
                'transportAgreements' => "\"" . get_option('logistra-robots-transport-agreements', json_encode(new stdClass())) . "\"", // Objects will be JSON.parsed() two times in main.js
                'printerDefault' => get_option('logistra-robots-printer-default', null),
                'printerInterval' => get_option('logistra-robots-printer-interval', null),
                'printerIntervalTime' => get_option('logistra-robots-printer-interval-time', null),
                'settingCompleteOrder' => get_option('logistra-robots-setting-complete-order', null),
                'apikeyLabel' => __('Logistra Cargonizer API nøkkel🔑', 'logistra-robots'),
                'apikeyPlaceholder' => __('Kopier/lim inn inn din API nøkkel fra Logistra Cargonizer', 'logistra-robots'),
                'apikeyTip' => __('Før vi kan sende noen forsendelser trenger du et abonnement hos Logistra på EDI løsningen Cargonizer (https://logistra.no). Når du har opprettet kontoen vil du finne API nøkkelen i Cargonizers Innstillinger (https://cargonizer.no/profile).', 'logistra-robots'),
                'save' => __('Lagre 💾', 'logistra-robots'),
                'saved' => __('Alt er lagret 😊', 'logistra-robots'),
                'saveing' => __('Lagrer 🤔', 'logistra-robots'),
                'update' => __('Oppdater 🌀', 'logistra-robots'),
                'error' => __('Feil oppsto 🤕', 'logistra-robots'),
                'send' => __('Send 📧', 'logistra-robots'),
                'sendAgain' => __('Send ⚠️', 'logistra-robots'),
                'overrideTransportProduct' => __('Overstyr fraktprodukt', 'logistra-robots'),
                'sendTip' => __('Sender ordre til Cargonizer for transportbehandling.', 'logistra-robots'),
                'selectWebshop' => __('Logistra avsender 🏬', 'logistra-robots'),
                'selectWebshopTip' => __('Dette er avsenderkontoen din i Cargonizer som du ønsker å sende på vegne av.', 'logistra-robots'),
                'selectWebshopNoneSelected' => __('Velg konto 🤷‍', 'logistra-robots'),
                'selectNewSender' => __('Endre avsenderkonto 👉', 'logistra-robots'),
                'assignTransportAgreements' => __('Her kobler du fraktmetoder som dine kunder velger i nettbutikken mot frakt-alternativ som for eksempel MyPack Collect fra PostNord. Noen frakprodukter har nyttige tjenester, slik som varslingstjenester, da popper dette opp og du kan valgfritt skru disse på som standard. Du kan også overstyre om du ønsker en spesefikk printer for enkelte frakt-alternativ, tidspunkt for print eller tidspunkt for videre overføring fra Cargonizer til transportør på hvert transportprodukt. Det du registrerer her vil altså overstyre det du som standard innstillinger (velges senere i oppsettet) for akkurat denne fraktmetoden og transportalternativ. Snedig 😎', 'logistra-robots'),
                'assignTransportAgreementsTip' => __('Koble fraktmetoder fra nettbutikken med transportalternativ i Cargonizer.', 'logistra-robots'),
                'updateTransportAgreements' => __('Oppdater transport-alternativ 🧐', 'logistra-robots'),
                'amountTransportAgreements' => __('Du har %AMOUNT% transport-alternativ å velge mellom', 'logistra-robots'),
                'transportAgreementNeedUpdate' => __('Vi trenger å hente dine transport-alternativ fra Cargonizer 🚛', 'logistra-robots'),
                'transportAgreementGetLastest' => __('Verifiser transportavtaler i Cargonizer 🔮', 'logistra-robots'),
                'transportAgreementIsLatest' => __('Dine lagrede transport-avtaler er de nyeste ✔️', 'logistra-robots'),
                'transportAgreementNotLatest' => __('⚠️ Dine transport-avtaler har endret seg. TRYKK HER for å lagre de nye transport-alternativene ⚠️', 'logistra-robots'),
                'createShippingMethods' => __('Du har ingen leveransemetoder i nettbutikken din. Lag dette under Woocommerce -> instillinger -> Frakt 🤖', 'logistra-robots'),
                'choosePrinter' => __('Velg standard etiketteskriver/printer 🖨️ Denne brukes om ikke annet er definert per frakt-alternativ.', 'logistra-robots'),
                'choosePrinterInterval' => __('Velg når du ønsker at fraktetikett printes 🧻', 'logistra-robots'),
                'printerIntevalNow' => __('Ved opprettelse', 'logistra-robots'),
                'printerIntevalInterval' => __('Velg intervall', 'logistra-robots'),
                'printerIntevalTime' => __('Klokkeslett', 'logistra-robots'),
                'transferIntevalTime' => __('Klokkeslett', 'logistra-robots'),
                'transferIntevalNone' => __('Ingen overføring (gjør dette selv)', 'logistra-robots'),
                'printerIntevalManual' => __('Velg manuelt', 'logistra-robots'),
                'completeOrderWhenCreatingTransport' => __('Fullføre ordre ved opprettelse av fraktoppdrag? 💁🏻', 'logistra-robots'),
                'completeOrderWhenCreatingTransportTip' => __('Når du sender ordre til Cargonizer, skal vi fullføre ordre i Woocommerce samtidig?', 'logistra-robots'),
                'pickupPointCart' => get_option('logistra-robots-pickuppoint-cart', 'yes'),
                'choosePickupPointCart' => __('Valg av utleveringssted i handlekurven? 🛒', 'logistra-robots'),
                'choosePickupPointCartTip' => __('Henter eventuelt utleveringsteder / PickupPoints tilknyttet fraktmetoden kunden har valgt når kunden er i handlekurven. Som standard hentes utleveringsstedet nærmest mottakerens adresse, men om dette alternativet aktiveres kan kunden velge det utleveringsstedet som er best for dem selv. Kan vises både i handlekurv og kasse uavhengig av hverandre.', 'logistra-robots'),
                'pickupPointCheckout' => get_option('logistra-robots-pickuppoint-checkout', 'yes'),
                'choosePickupPointCheckout' => __('Velge utleveringssted i kassen? 📇', 'logistra-robots'),
                'choosePickupPointCheckoutTip' => __('Henter eventuelt utleveringsteder / PickupPoints tilknyttet fraktmetoden kunden har valgt i kassen. Som standard hentes utleveringsstedet nærmest mottakerens adresse, men om dette alternativet aktiveres kan kunden velge det opphentingstedet som er best for dem selv. Kan vises både i handlekurv og kasse uavhengig av hverandre.', 'logistra-robots'),
                'addOrgNameToOrder' => get_option('logistra-robots-add-org-name-to-order', 'no'),
                'staticWeightOnOrders' => get_option('logistra-robots-static-weight-on-orders', 'no'),
                'staticWeightInKg' => get_option('logistra-robots-static-weight-in-kg', 0),
                'addOrgNameToOrderText' => __('Legg til bedriftens navn på fraktoppdraget? 🧀', 'logistra-robots'),
                'addOrgNameToOrderTextTip' => __('Kreves for enkelte fraktalternativ. Prøver å hente det fra ordre om kunde har skrevet det i kassen eller på kunde dersom du har en utvidelse som legger dette til på kundekortet.', 'logistra-robots'),
                'staticWeightOnOrdersText' => __('Standard vekt på ordre? 🐋', 'logistra-robots'),
                'staticWeightOnOrdersTextTip' => __('De fleste transportører krever at du oppgir en vekt på forsendelsen. Om dere har registrert vekt på deres produkter i WooCommerce så trenger dere ikke huke av for dette, men om dere ikke har registrert vekten på deres produkter så kan dere sette en standard vekt på forsendelsen her. Alt gods sendt med de fleste transportører veies og måles også av transportør selv på terminal.', 'logistra-robots'),
                'staticWeightInKgText' => __('Standard vekt i kg.', 'logistra-robots'),
                'createReturn' => __('Lag retur-forsendelse', 'logistra-robots'),
                'notSent' => __('Ikke sendt 🙅‍♀️', 'logistra-robots'),
                'returnTextTip' => __('Lag en retur forsendelse som du kan gi til kunde om de ønsker å returnere varer.', 'logistra-robots'),
                'chooseReturnTransport' => __('Velg retur fraktmetode', 'logistra-robots'),
                'chooseSendTransport' => __('Velg annen fraktmetode', 'logistra-robots'),
                'chooseTransferMethod' => __('Velg når fraktinformasjonen fra en ordre skal overføres fra Cargonizer til transportøren 🚛 Denne er relativ til printtidspunktet.', 'logistra-robots'),
                'chooseTransferMethodTip' => __('Noen nettbutikker trenger egne overføringstidspunkter for fraktinformasjonen. Dette kan være for å sammle opp flere forsendelser så det blir billigere eller at visse type frakt skal komme på riktig forsendelsestidspunkt.', 'logistra-robots'),
                'transferMethodNow' => __('Fortløpende', 'logistra-robots'),
                'transferMethodTime' => __('Klokkeslett etter print', 'logistra-robots'),
                'transferMethodManual' => __('Manuelt', 'logistra-robots'),
                'transferMethodInterval' => __('Interval', 'logistra-robots'),
                'chooseTime' => __('Velg tid 🧭', 'logistra-robots'),
                'updateTime' => __('Oppdater 🖨', 'logistra-robots'),
                'updateTransfer' => __('Oppdater 🚛', 'logistra-robots'),
                'selectedTransferMethod' => get_option('logistra-robots-selected-transfer-method', null),
                'selectedTransferTime' => get_option('logistra-robots-selected-transfer-time',  null),
                'selectedPrinterText' => __('Printer', 'logistra-robots'),
                'selectedPrinterTimeText' => __('Print tidspunk 🖨', 'logistra-robots'),
                'selectedTransferTimeText' => __('Overføring tidspunk 🚛', 'logistra-robots'),
                'billingEmail' => __('Epost', 'logistra-robots'),
                'billingEmailPlaceholder' => __('Registrer ...', 'logistra-robots'),
                'woocommerceEmail' => get_option('admin_email'),
                'card' => __('Kort', 'logistra-robots'),
                'wildRobotApiKey' => __('WildRobot API nøkkel', 'logistra-robots'),
                'wildRobotApiKeyCareful' => __('Ikke endre denne om du ikke vet hva du gjør. Du kan miste tilkoblingen til abonnementet ditt.', 'logistra-robots'),
                'connectionWarning1' => __("Du har tidligere etablert forbindelse. Det kan være en server som ikke kan nås.", 'logistra-robots'),
                'connectionWarning2' => __("Fant ingen tidligere forbindelser, prøver derfor å lage en ny for denne nettbutikken.", 'logistra-robots'),
                'connectionEstablished' => __("Forbindelse etablert", 'logistra-robots'),
                'chooseNewSender' => __("Din tidligere avsender er ikke lenger en del av dine valg på denne API nøkkel. Vennligst velg en ny avsender.", 'logistra-robots'),
                'overrideTransportProductTip' => __("Overstyr transport produkt for denne ordren.", 'logistra-robots'),
                'overrideTransportProductMessage' => __("Overstyrer transport produkt for denne ordren.", 'logistra-robots'),
                'choosePrinterNullOption' => __("-- Velg en printer --", 'logistra-robots'),
                'noPrinterFound' => __("-- Fant ingen printer, kontakt Logistra --", 'logistra-robots'),
                'chooseSenderBefore' => __("🔔Du må velge avsender før vi kan hente dine transport produkter. 🔔", 'logistra-robots'),
                'registerApiKeyBefore' => __("🔔Du må registre API nøkkel til Logistra Cargonizer.🔔", 'logistra-robots'),
                'consignmentDescriptionProductNamesDesc' => __("Produktnavn på transportetikette.", 'logistra-robots'),
                'consignmentDescriptionProductNamesTip' => __("Skriv alle produktnavn på transportetikette.", 'logistra-robots'),
                'consignmentDescriptionProductNames' => get_option('logistra-robots-consignment-description-product-names', null),
            )
        );
    }
}
