<?php
if (!defined('ABSPATH')) {
    exit;
}

add_action('woocommerce_shipping_init', 'logistra_robots_shipping_method_init');
add_action('woocommerce_shipping_methods', 'add_logistra_robots_shipping_method');


function add_logistra_robots_shipping_method($methods)
{
    $methods['logistra_robots_shipping_method'] = 'WC_Logistra_Robots_Shipping_Method';
    return $methods;
}

function logistra_robots_shipping_method_init()
{
    if (!class_exists('WC_Logistra_Robots_Shipping_Method')) {
        class WC_Logistra_Robots_Shipping_Method extends WC_Shipping_Method
        {
            /**
             * Constructor for your shipping class
             *
             * @access public
             * @return void
             */
            public function __construct($instance_id = 0)
            {
                $this->id                       = 'logistra_robots_shipping_method';
                $this->instance_id              = absint($instance_id);
                $this->method_title             = __('Wildrobot fraktmetode (Logistra Cargonizer)', 'logistra_robots');
                $this->method_description       = __('Lag fraktmetoder med parametre for vekt, gratis frakt og estimert kost.', 'logistra_robots'); // 
                // $this->enabled                  = "yes"; // This can be added as an setting but for this example its forced enabled

                $this->supports           = array(
                    'shipping-zones',
                    'instance-settings',
                    'instance-settings-modal',
                );

                $this->init();
            }

            /**
             * Init your settings
             *
             * @access public
             * @return void
             */
            function init()
            {
                // Load the settings API
                $this->instance_form_fields = $this->settings(); // This is part of the settings API. Override the method to add your own settings
                // $this->init_settings(); // This is part of the settings API. Loads settings you previously init.

                $this->title        = $this->get_option('title');
                // $this->description        = $this->get_option('description');
                $this->tax_status        = $this->get_option('tax_status');
                $this->cost        = $this->get_option('cost');
                $this->weight_controlled        = $this->get_option('weight_controlled');
                $this->from_weight        = $this->get_option('from_weight');
                $this->too_weight        = $this->get_option('too_weight');
                $this->weight_free_treshhold        = $this->get_option('weight_free_treshhold');
                $this->free_treshhold        = $this->get_option('free_treshhold');
                $this->free_value        = $this->get_option('free_value');
                $this->max_value_treshhold        = $this->get_option('max_value_treshhold');
                $this->max_value        = $this->get_option('max_value');
                $this->min_value        = $this->get_option('min_value');
                $this->min_value_treshhold        = $this->get_option('min_value_treshhold');
                $this->estimate_freight_cost        = $this->get_option('estimate_freight_cost');
                $this->estimate_freight_cost_required        = $this->get_option('estimate_freight_cost_required');
                $this->estimate_freight_cost_fixed        = $this->get_option('estimate_freight_cost_fixed');
                $this->estimate_freight_cost_percentage        = $this->get_option('estimate_freight_cost_percentage');
                $this->estimate_freight_cost_rouding        = $this->get_option('estimate_freight_cost_rouding');
                $this->estimate_freight_cost_volume        = $this->get_option('estimate_freight_cost_volume');
                $this->debug        = $this->get_option('debug');
                $this->coupon_free_freight        = $this->get_option('coupon_free_freight');
                $this->exclude_classes        = $this->get_option('exclude_classes');
                $this->require_classes        = $this->get_option('require_classes');
                $this->some_classes        = $this->get_option('some_classes');

                // Save settings in admin if you have any defined
                add_action('woocommerce_update_options_shipping_' . $this->id, array($this, 'process_admin_options'));
            }

            /**
             * calculate_shipping function.
             *
             * @access public
             * @param mixed $package
             * @return void
             */
            public function calculate_shipping($package = array())
            {
                if ($this->debug === "yes") {
                    $logger = new WC_Logger();
                    $context = ['source' => 'logistra-robots-freight-method'];
                };
                $has_cost = false;
                $valid = true;
                $rate = array(
                    'id'      => $this->get_rate_id(),
                    'label'   => $this->title,
                    'cost'    => 0,
                    'package' => $package,
                );

                if ($this->cost !== '') {
                    $has_cost    = true;
                    $rate['cost'] = $this->cost;
                }

                $weight = $this->get_package_weight($package);
                if ($this->weight_controlled === "yes") {
                    if ($weight >= $this->from_weight && $weight < $this->too_weight) {
                        $has_cost = true;
                    } else {
                        $valid = false;
                    }
                }

                $product_factory = new WC_Product_Factory();
                if ($this->some_classes) {
                    $valid = false;
                }
                foreach ($package['contents'] as $product) {
                    if ($this->exclude_classes) {
                        $_product = $product_factory->get_product($product['product_id']);
                        $shipping_class_id = $_product->get_shipping_class_id();
                        if (!empty($shipping_class_id)) {
                            if (in_array($shipping_class_id, $this->exclude_classes)) {
                                $valid = false;
                            }
                        }
                    }
                    if ($this->require_classes) {
                        $_product = $product_factory->get_product($product['product_id']);
                        $shipping_class_id = $_product->get_shipping_class_id();
                        if (empty($shipping_class_id)) {
                            $valid = false;
                        } else if (!in_array($shipping_class_id, $this->require_classes)) {
                            $valid = false;
                        }
                    }
                    if ($this->some_classes) {
                        $_product = $product_factory->get_product($product['product_id']);
                        $shipping_class_id = $_product->get_shipping_class_id();
                        if (!empty($shipping_class_id) && in_array($shipping_class_id, $this->some_classes)) {
                            $valid = true;
                        }
                    }
                }

                // If shp still valid lets calc value of order
                if ($valid) {
                    // calculate order total
                    $order_total = 0;

                    foreach ($package['contents'] as $product) {
                        $order_total = $order_total + $product['line_subtotal'];
                        $order_total = $order_total + $product['line_subtotal_tax'];
                    }

                    // Calculate freight cost
                    $should_calculate_freight_cost = $rate["id"] !== null && $this->estimate_freight_cost === "yes";
                    if ($should_calculate_freight_cost) {
                        try {
                            $country = $package["destination"]["country"];
                            $postcode = $package["destination"]["postcode"];
                            $city = $package["destination"]["city"];
                            $address_1 = $package["destination"]["address"];
                            if ($country === null || $country === "") {
                                if ($this->estimate_freight_cost_required === "yes") {
                                    $valid = false;
                                }
                                throw new Exception("No country to estimate freight cost");
                            }

                            if ($postcode === null || $postcode === "") {
                                if ($this->estimate_freight_cost_required === "yes") {
                                    $valid = false;
                                }
                                throw new Exception("No postcode to estimate freight cost");
                            }

                            require_once plugin_dir_path(dirname(__FILE__)) .
                                'includes/class-logistra-robots-cargonizer.php';
                            $logistra_cargonizer = new Logistra_Robots_Cargonizer();
                            require_once plugin_dir_path(dirname(__FILE__)) .
                                'includes/class-logistra-robots-options.php';

                            $shipping_method_options = Logistra_Robots_Options::get_shipping_method_options($rate["id"]);
                            if (!array_key_exists("transportAgreement", $shipping_method_options) || !array_key_exists("productIdentifier", $shipping_method_options) || !$shipping_method_options["transportAgreement"]->ta_id) {
                                if ($this->estimate_freight_cost_required === "yes") {
                                    $valid = false;
                                }
                                if ($this->debug === "yes") {
                                    $logger->info("Du må koble et leveranse produkt til fraktmetode " . $this->title . " for å gjør frakt estimering på den.", $context);
                                }
                                throw new Exception("Shipping method has not been properly setup to estimate freight cost");
                            }

                            $volume = 0;
                            if ($this->estimate_freight_cost_volume === "yes") {
                                $volume = $this->get_package_volume($package);
                            }

                            $weight_for_shipping = $weight === 0 ? strval(1) : strval($weight);

                            $consignments = new SimpleXMLElement('<?xml version="1.0" encoding="UTF-8"?><consignments></consignments>', null, false);
                            $consignment = $consignments->addChild('consignment');
                            $consignment->addAttribute("transport_agreement", $shipping_method_options["transportAgreement"]->ta_id);
                            $product = $consignment->addChild('product', $shipping_method_options["productIdentifier"]);
                            $parts = $consignment->addChild('parts');

                            if ($shipping_method_options["transportAgreement"]->requires_service_partner === true) {
                                $servicePartnersObject = Logistra_Robots_Cargonizer::get_service_partners(
                                    $country,
                                    $postcode,
                                    $shipping_method_options["carrier"],
                                    $shipping_method_options["productIdentifier"]
                                );
                                $bestMatch = $servicePartnersObject["servicePartners"][0];

                                $service_partner = $parts->addChild('service_partner');
                                $service_partner->addChild('number', $bestMatch["number"]);
                                $service_partner->addChild('name', $bestMatch["name"]);
                                $service_partner->addChild('address1', $bestMatch["address1"]);
                                $service_partner->addChild('postcode', $bestMatch["postcode"]);
                                $service_partner->addChild('city', $bestMatch["city"]);
                                $service_partner->addChild('country', $bestMatch["country"]);
                            }


                            $consignee = $parts->addChild('consignee');
                            $consignee->addChild('name', "Estimate freight");
                            $consignee->addChild('country', $country);
                            $consignee->addChild('postcode', strval($postcode));
                            $consignee->addChild('phone', strval("12345678"));
                            $consignee->addChild('contact-person', strval("Only for estimation"));
                            $consignee->addChild('address1', $address_1);

                            $items = $consignment->addChild('items');
                            $item = $items->addChild('item');
                            $item->addAttribute("type", "package");
                            $item->addAttribute("amount", "1");
                            $item->addAttribute("weight", $weight_for_shipping);
                            $item->addAttribute("volume", strval($volume));
                            $item->addAttribute("description", "Only for estimation");

                            // Services
                            $services = $consignment->addChild('services');

                            // Spesific rules
                            foreach ($shipping_method_options["services"] as $service) {
                                if ($service["identifier"] == "dhl_express_customs_value") {
                                    $export_settings = Logistra_Robots_Options::get_shipping_method_export_settings($rate["id"]);
                                    // Fix for diff PHP version
                                    $export_code = is_array($export_settings["termsOfDelivery"]) ? $export_settings["termsOfDelivery"]["code"] : $export_settings["termsOfDelivery"]->code;
                                    if (empty($export_settings["customerNumber"]) || empty($export_code)) {
                                        throw new Exception("Cant estimate freight when service dhl_express_customs_value is added but not valid export settings.");
                                    }
                                    $some_service = $services->addChild('service');
                                    $some_service->addAttribute("id", $service["identifier"]);
                                    $some_service->addChild("amount", $order_total);
                                    $some_service->addChild("currency", strtolower(get_woocommerce_currency()));
                                    $some_service->addChild("paid_by_custno", $export_settings["customerNumber"]);

                                    $tod = $consignment->addChild('tod');
                                    $tod->addAttribute("code", $export_code);
                                    $tod->addAttribute("country", $country);
                                    $tod->addAttribute("postcode", strval($postcode));
                                    $tod->addAttribute("city", $city);
                                } else if ($service["identifier"] == "dhl_express_electronic_invoice") {
                                    $electronicInvoiceDHL = Logistra_Robots_Options::get_shipping_method_electronic_invoice_settings($rate["id"]);
                                    // if (empty($priority_settings["priority"]->value)) {
                                    //     throw new Exception("Cant estimate freight when service bring_priority is added but not valid priority settings.");
                                    // }
                                    $some_service = $services->addChild('service');
                                    $some_service->addAttribute("id", $service["identifier"]);
                                    $some_service->addChild("reason_for_export", $electronicInvoiceDHL['reasonForExport']);
                                    $some_service->addChild("type_of_export", $electronicInvoiceDHL['typeOfExport']);
                                    $some_service->addChild("other_remarks", $electronicInvoiceDHL['otherRemarks']);
                                    $some_service->addChild("data", json_encode((object) array(
                                        "items" =>  []
                                    )));
                                } else if ($service["identifier"] == "bring_priority") {
                                    $priority_settings = Logistra_Robots_Options::get_shipping_method_priority_settings($rate["id"]);
                                    if (empty($priority_settings["priority"]->value)) {
                                        throw new Exception("Cant estimate freight when service bring_priority is added but not valid priority settings.");
                                    }
                                    $some_service = $services->addChild('service');
                                    $some_service->addAttribute("id", $service["identifier"]);
                                    $some_service->addAttribute("type", $priority_settings["priority"]->value);
                                } else {
                                    $some_service = $services->addChild('service');
                                    $some_service->addAttribute("id", $service["identifier"]);
                                }
                            }

                            $output = $consignments->asXML();
                            if ($this->debug === "yes") {
                                $logger->info("Freight cost REQUST: " . wc_print_r($output, true), $context);
                            }
                            $estimated_costs = $logistra_cargonizer->estimate_consignment($output);
                            if ($this->debug === "yes") {
                                $logger->info("Freight cost RESPONSE: " . wc_print_r($estimated_costs, true), $context);
                            };

                            if (!array_key_exists("net-amount", $estimated_costs)) {
                                if ($this->estimate_freight_cost_required === "yes") {
                                    $valid = false;
                                }
                                throw new Exception("Not valid respons from Logistra when estimating freight cost");
                            }
                            if (!is_numeric($estimated_costs["net-amount"]) || $estimated_costs["net-amount"] <= 0) {
                                if ($this->estimate_freight_cost_required === "yes") {
                                    $valid = false;
                                }
                                throw new Exception("Not valid respons from Logistra when estimating freight cost, cost was <= 0 or not a number");
                            }
                            $estimated_cost = intval($estimated_costs["net-amount"]);
                            $estimated_cost = $this->estimate_freight_cost_fixed + $estimated_cost;
                            if ($this->debug === "yes") {
                                $logger->info('Estimated cost after fixed ' . $estimated_cost, $context);
                            };
                            if ($this->estimate_freight_cost_percentage > 0) {
                                $estimated_cost = $estimated_cost + ($estimated_cost * ($this->estimate_freight_cost_percentage / 100));
                                if ($this->debug === "yes") {
                                    $logger->info('Estimated cost after percentage ' . $estimated_cost, $context);
                                };
                            }

                            if ($this->estimate_freight_cost_rouding === "yes") {
                                $new_shipping_tax = WC_Tax::calc_shipping_tax($estimated_cost, $rate);
                                $estimated_cost_with_tax = $estimated_cost + $new_shipping_tax["cost"];
                                $estimated_after_tax = (ceil($estimated_cost_with_tax / 10) - 0.1) * 10;
                                $tax_rate = WC_Tax::get_shipping_tax_rates();
                                $estimated_cost =  $estimated_after_tax / (100 + $tax_rate[1]["rate"]) * 100;
                                if ($this->debug === "yes") {
                                    $logger->info('Estimated cost with tax before rouding:   ' . $estimated_cost_with_tax, $context);
                                    $logger->info('Estimated cost after rouding with tax:    ' . $estimated_after_tax, $context);
                                    $logger->info('Estimated cost after rouding without tax: ' . $estimated_cost, $context);
                                };
                            }

                            $rate['cost'] = $estimated_cost;
                            $has_cost = true;
                        } catch (\Throwable $error) {
                            if ($this->estimate_freight_cost_required === "yes") {
                                $valid = false;
                            }
                            if ($this->debug === "yes") {
                                $logger->error($error->getMessage(), $context);
                            };
                        }
                    }
                    $weight_free_treshhold = intval($this->weight_free_treshhold);
                    if ($weight_free_treshhold  > 0) {
                        if ($this->debug === "yes") {
                            $logger->info("Vekt: " . $weight . " Vektfrigrense: " . $weight_free_treshhold, $context);
                        };
                        if ($weight < $weight_free_treshhold) {
                            $rate['cost'] = 0;
                            $rate['label'] = $rate['label'] . ' ' . apply_filters('logistra_robots_free_label_title_extended', __('(Gratis)', 'logistra-robots'));
                        }
                    }
                    if ($this->free_treshhold === "yes") {
                        $notice = get_option('logistra-robots-free-freight-notice', null) === "yes";
                        $almost_value = get_option('logistra-robots-free-freight-almost-value', 0);

                        if ($order_total >= floatval($this->free_value)) {
                            if ($notice === "yes") {
                                wc_clear_notices();
                                $message = apply_filters('logistra_robots_free_freight_message', sprintf(__('Du har nå gratis frakt på %s', 'logistra-robots'), $rate['label']));
                                wc_add_notice($message, 'success');
                            }
                            $rate['cost'] = 0;
                            $rate['label'] = $rate['label'] . ' ' . apply_filters('logistra_robots_free_label_title_extended', __('(Gratis)', 'logistra-robots'));
                            $has_cost = true;
                        } else if ($notice && $almost_value > 0 &&  $order_total >= floatval($this->free_value) - $almost_value) {
                            wc_clear_notices();
                            $message = apply_filters('logistra_robots_free_freight_message', sprintf(__('%s kr fra fraktfri levering. <a href="%s">Fortsett å handle</a>', 'logistra-robots'), round(floatval($this->free_value) - $order_total, 0, PHP_ROUND_HALF_UP), wc_get_page_permalink("shop")));
                            wc_add_notice($message, 'notice');
                        }
                    }

                    // If customers attaches a coupon with free freight and store has put this option on, set cost to 0.
                    if ($this->coupon_free_freight === "yes") {
                        $coupons = WC()->cart->get_coupons();
                        if ($coupons) {
                            foreach ($coupons as $code => $coupon) {
                                if ($coupon->is_valid() && $coupon->get_free_shipping()) {
                                    if ($this->debug === "yes") {
                                        $logger->info("Fant fri frakt kupong kode", $context);
                                    };
                                    $rate['cost'] = 0;
                                    break;
                                }
                            }
                        }
                    }
                    if ($this->min_value_treshhold === "yes" && $order_total < floatval($this->min_value)) {
                        if ($this->debug === "yes") {
                            $logger->info("Fraktmetode fjernet fra valg fordi den er under  verdi. Total " . $order_total . " Max: " . floatval($this->min_value), $context);
                        };
                        $valid = false;
                    }

                    if ($this->max_value_treshhold === "yes" && $order_total > floatval($this->max_value)) {
                        if ($this->debug === "yes") {
                            $logger->info("Fraktmetode fjernet fra valg fordi den er over max verdi. Total " . $order_total . " Max: " . floatval($this->max_value), $context);
                        };
                        $valid = false;
                    }
                }


                if ($has_cost && $valid) {
                    $this->add_rate($rate);
                    do_action('woocommerce_' . $this->id . '_shipping_add_rate', $this, $rate);
                }
            }

            public function get_package_weight($package = array())
            {
                $weight =  round(WC()->cart->get_cart_contents_weight(), 3, PHP_ROUND_HALF_DOWN);
                return $weight;
            }

            public function get_package_volume($package = array())
            {
                $volume    = 0;
                $_pf = new WC_Product_Factory();

                foreach ($package['contents'] as $item) {
                    if ($item['product_id'] > 0) {
                        $_product = $_pf->get_product($item['product_id']);
                        if (!is_object($_product)) continue; // skip virtual products

                        if (!$_product->is_virtual()) {

                            if ($_product->get_length() && $_product->get_width() && $_product->get_height()) {
                                $volume += ($_product->get_length() * $_product->get_width() * $_product->get_height()) * $item['quantity'];
                            }
                        }
                    }
                }
                $volume_unit = get_option('woocommerce_dimension_unit');
                // ensures we have cm
                if ($volume_unit !== "cm") {
                    $volume = wc_get_dimension($volume, "cm", $volume_unit);
                }
                // Logistra must be dm3 so we need to convert it
                $volume = $volume * 0.001;
                if ($volume > 0)
                    return round($volume, 3, PHP_ROUND_HALF_DOWN);
                return 0;
            }


            function settings()
            {
                $shipping_classes = WC()->shipping()->get_shipping_classes();
                $shipping_classes_options = [];
                foreach ($shipping_classes as $shipping_class) {
                    $shipping_classes_options[$shipping_class->term_id] = $shipping_class->name;
                }
                return array(
                    'title' => array(
                        'title' => __('Tittel', 'logistra-robots'),
                        'type' => 'text',
                        'description' => __('Dette er hva kunden ser i utsjekkingsprosessen.', 'logistra-robots'),
                        'default' => __('Wildrobot fraktmetode (husk å endre tittel).', 'logistra-robots')
                    ),
                    // 'description' => array(
                    //     'title' => __('Description', 'logistra-robots'),
                    //     'type' => 'textarea',
                    //     'description' => __('Forklaring på fraktmetoden som kunden ser i kassen.', 'logistra-robots'),
                    //     'default' => __("...", 'logistra-robots')
                    // ),
                    'tax_status' => array(
                        'title'                 => __('Merverdiavgift (MVA)', 'logistra-robots'),
                        'type'                  => 'select',
                        'class'                 => 'wc-enhanced-select',
                        'default'               => 'taxable',
                        'options'               => array(
                            'taxable'               => __('Avgiftspliktig', 'logistra-robots'),
                            'none'                  => _x('Ingen', 'Tax status', 'logistra-robots')
                        )
                    ),
                    'cost' => array(
                        'title'                 => __('Fraktpris', 'logistra-robots'),
                        'type'                  => 'number',
                        'placeholder'           => '',
                        'description'           => "Pris for fraktmetoden.",
                        'default'               => '0',
                        'desc_tip'              => true
                    ),
                    'exclude_classes' => array(
                        'title'                 => __('Eksluder fraktklasser', 'logistra-robots'),
                        'type'                  => 'multiselect',
                        'description'           => __('Hvis du velger klasser her, vil fraktmetoden bli fjernet i handlekurven og utsjekk dersom et av produktene har denne klassen. For å fjerne markering, hold inne CTRL (Windows/Linux) / Command (MacOS) og klikk med musen.', 'logistra-robots'),
                        'class'                 => 'wc-enhanced-select',
                        'default'               => [],
                        'options'               => $shipping_classes_options,
                        'desc_tip'              => true
                    ),
                    'require_classes' => array(
                        'title'                 => __('Påkrev fraktklasser', 'logistra-robots'),
                        'type'                  => 'multiselect',
                        'description'           => __('Hvis du velger klasser her vil fraktmetoden kun bli synlig dersom ALLE produktene i handlekurven har en av disse klassene. For å fjerne markering, hold inne CTRL (Windows/Linux) / Command (MacOS) og klikk med musen.', 'logistra-robots'),
                        'class'                 => 'wc-enhanced-select',
                        'default'               => [],
                        'options'               => $shipping_classes_options,
                        'desc_tip'              => true
                    ),
                    'some_classes' => array(
                        'title'                 => __('Noen fraktklasser', 'logistra-robots'),
                        'type'                  => 'multiselect',
                        'description'           => __('Hvis du velger klasser her vil fraktmetoden kun bli synlig dersom en av produktene i handlekurven har denne klassen. For å fjerne markering, hold inne CTRL (Windows/Linux) / Command (MacOS) og klikk med musen.', 'logistra-robots'),
                        'class'                 => 'wc-enhanced-select',
                        'default'               => [],
                        'options'               => $shipping_classes_options,
                        'desc_tip'              => true
                    ),
                    'weight_controlled' => array(
                        'title'                 => __('Vektstyrt', 'logistra-robots'),
                        'type'                  => 'checkbox',
                        'class'                 => '',
                        'css'                   => 'width: 16px; paddding-top: 10px;',
                        'placeholder'           => '',
                        'label'                 => __('Hvis valgt, vises fraktmetoden kun for ordrer hvor samlet vekt er innenfor angitt vekt-intervall. Dette krever at du har angitt vekt på dine produkter i nettbutikken.', 'logistra-robots'),
                        // 'description'           => __('Skal frakmetoden styres av vekt på ordren?', 'logistra-robots'),
                        'default'               => 'no',
                        'desc_tip'              => false,
                        'custom_attributes'     => array(),
                        'disabled'              => false,
                    ),
                    'from_weight' => array(
                        'title'                 => __('Fra vekt(' . get_option('woocommerce_weight_unit') . ')', 'logistra-robots'),
                        'type'                  => 'number',
                        'placeholder'           => '',
                        'description'           => 'Fra vekt er inklusiv. Skriver du 1, vil den altså gjelde for et produkt på akkurat 1 ' . get_option('woocommerce_weight_unit') . '. Vekt styrt må være aktivert.',
                        'default'               => '0',
                        'desc_tip'              => true
                    ),
                    'too_weight' => array(
                        'title'                 => __('Til vekt (' . get_option('woocommerce_weight_unit') . ')', 'logistra-robots'),
                        'type'                  => 'number',
                        'placeholder'           => '',
                        'description'           => "Til vekt er eksklusiv. Skriver du 2, vil den gjelde opp til 2 og IKKE for et produkt på akkurat 2 " . get_option('woocommerce_weight_unit') . ". Vekt styrt må være aktivert.",
                        'default'               => '0',
                        'desc_tip'              => true
                    ),
                    'weight_free_treshhold' => array(
                        'title'                 => __('Fraktfri levering under vekt (' . get_option('woocommerce_weight_unit') . ')', 'logistra-robots'),
                        'type'                  => 'number',
                        'placeholder'           => '',
                        'description'           => '0 verdi her vil deaktivere dette valget. Dersom vekten er under dette tallet vil kostnaden på ordren gå til 0. Oppgis i nettbutikkens vektenhet(' . get_option('woocommerce_weight_unit') . ').',
                        'default'               => '0',
                        'desc_tip'              => true
                    ),
                    'free_treshhold' => array(
                        'title'                 => __('Fraktfri levering over orderverdi', 'logistra-robots'),
                        'type'                  => 'checkbox',
                        'class'                 => '',
                        'css'                   => 'width: 16px; paddding-top: 10px;',
                        'placeholder'           => '',
                        'label'                 => __('Hvis valgt, vil pakken sendes fraktfritt om ordren overstiger angitt ordreverdi. Sett verdi i neste felt.', 'logistra-robots'),
                        'description'           => __('Inkludert MVA dersom du har valgt avgift på frakt. Eksludert MVA dersom du har ikke-avgift.', 'logistra-robots'),
                        'default'               => 'no',
                        'desc_tip'              => true,
                        'custom_attributes'     => array(),
                        'disabled'              => false,
                    ),
                    'free_value' => array(
                        'title'                 => __('Fraktfritt levert om ordren overstiger (' . get_option('woocommerce_currency') . ')', 'logistra-robots'),
                        'type'                  => 'number',
                        'placeholder'           => '',
                        'description'           => "Dersom verdien av ordren blir lik eller over dette tallet vil kostnaden på ordren gå til 0.",
                        'default'               => '0',
                        'desc_tip'              => true
                    ),
                    'min_value_treshhold' => array(
                        'title'                 => __('Skjul fraktmetode under beløp', 'logistra-robots'),
                        'type'                  => 'checkbox',
                        'class'                 => '',
                        'css'                   => 'width: 16px; paddding-top: 10px;',
                        'placeholder'           => '',
                        'label'                 => __('Hvis valgt, skjules fraktmetoden dersom verdien av er under angitt beløp.', 'logistra-robots'),
                        'description'           => __('Med denne instillingen kan du skjule fraktmetoden om ordren er under angitt verdi.', 'logistra-robots'),
                        'default'               => 'no',
                        'desc_tip'              => true,
                        'custom_attributes'     => array(),
                        'disabled'              => false,
                    ),
                    'min_value' => array(
                        'title'                 => __('Skjul fraktmetoden om ordren er under (' . get_option('woocommerce_currency') . ')', 'logistra-robots'),
                        'type'                  => 'number',
                        'placeholder'           => '',
                        'description'           => "Dersom verdien av ordren er under dette tallet vil ikke fraktmetoden bli tilgjengelig for kunde.",
                        'default'               => '0',
                        'desc_tip'              => true
                    ),
                    'max_value_treshhold' => array(
                        'title'                 => __('Skjul fraktmetode over beløp', 'logistra-robots'),
                        'type'                  => 'checkbox',
                        'class'                 => '',
                        'css'                   => 'width: 16px; paddding-top: 10px;',
                        'placeholder'           => '',
                        'label'                 => __('Hvis valgt, skjules fraktmetoden dersom verdien av ordren overstiger angitt beløp.', 'logistra-robots'),
                        'description'           => __('Noen transportprodukter som f eks "Pakke i postkassen", "Pose på døren",  "Mypack Home Small" eller "helthjem" er ikke beregenet for kostbare forsendelser. Med denne instillingen kan du skjule fraktmetoden for ordre over hvis verdi.', 'logistra-robots'),
                        'default'               => 'no',
                        'desc_tip'              => true,
                        'custom_attributes'     => array(),
                        'disabled'              => false,
                    ),
                    'max_value' => array(
                        'title'                 => __('Skjul fraktmetoden om ordren overstiger (' . get_option('woocommerce_currency') . ')', 'logistra-robots'),
                        'type'                  => 'number',
                        'placeholder'           => '',
                        'description'           => "Dersom verdien av ordren blir over dette tallet vil ikke fraktmetoden bli tilgjengelig for kunde.",
                        'default'               => '0',
                        'desc_tip'              => true
                    ),
                    'coupon_free_freight' => array(
                        'title'                 => __('Mulighet for kupong', 'logistra-robots'),
                        'type'                  => 'checkbox',
                        'class'                 => '',
                        'css'                   => 'width: 16px; paddding-top: 10px;',
                        'placeholder'           => '',
                        'label'                 => __('Hvis valgt, leveres ordren fraktfritt dersom kupong med gratis frakt legges til av kunden.', 'logistra-robots'),
                        // 'description'           => __('', 'logistra-robots'),
                        'default'               => 'no',
                        'desc_tip'              => true,
                        'custom_attributes'     => array(),
                        'disabled'              => false,
                    ),
                    'estimate_freight_cost' => array(
                        'title'                 => __('Benytt reel estimert kostnad', 'logistra-robots'),
                        'type'                  => 'checkbox',
                        'class'                 => '',
                        'css'                   => 'width: 16px; paddding-top: 10px;',
                        'placeholder'           => '',
                        'label'                 => __('Hvis valgt benyttes reele fraktkostnader på fraktmetoden. Dette krever at transportøren støtter estimerte fraktpriser basert på mottakers postnummer og vekt og evt. volum. Kontakt gjerne Logistra om du er usikkert på noe i denne sammenheng. Merk. ved bruk av fraktmetoder som tilbyr alternative hentesteder så beregnes ikke pris på alternativt hentested, prisen beregnes ut fra orginalt hentested (det nærmeste mottakers adresse). Denne funksjonaliteten kan påvirke hastigheten på nettbutikken din da den krever potensielt mange eksterne forespørsler.', 'logistra-robots'),
                        'description'           => __('Krever at fraktmetoden er relatert til en leveranse i Logistra innstillinger. Gjør et API-kall til Logistra når kunden legger til varer for å prøve å få en estimert pris på leveransen som puttes inn i kostnaden til fraktmetoden.', 'logistra-robots'),
                        'default'               => 'no',
                        'desc_tip'              => true,
                        'custom_attributes'     => array(),
                        'disabled'              => false,
                    ),
                    'estimate_freight_cost_required' => array(
                        'title'                 => __('Estimer kostnad: Påkrev estimat', 'logistra-robots'),
                        'type'                  => 'checkbox',
                        'class'                 => '',
                        'css'                   => 'width: 16px; paddding-top: 10px;',
                        'placeholder'           => '',
                        'label'                 => __('Skjuler fraktmetoden dersom det ikke finnes et estimat.', 'logistra-robots'),
                        'description'           => __('Hvis api-kallet ikke kan gjøre et kost estimat f eks pga manglende postnummer, innstillinger, for høy vekt, volum eller andre årsaker. Så skjuler den denne fraktmetoden fra å bli valgt.', 'logistra-robots'),
                        'default'               => 'no',
                        'desc_tip'              => true,
                        'custom_attributes'     => array(),
                        'disabled'              => false,
                    ),
                    'estimate_freight_cost_fixed' => array(
                        'title'                 => __('Estimer kostnad: Fast påslag på estimatet angitt i ' . get_option('woocommerce_currency'), 'logistra-robots'),
                        'type'                  => 'number',
                        'placeholder'           => '',
                        // 'description'           => "",
                        'default'               => '0',
                        'desc_tip'              => true
                    ),
                    'estimate_freight_cost_percentage' => array(
                        'title'                 => __('Estimer kostnad: Fast påslag på estimatet angitt i prosent', 'logistra-robots'),
                        'type'                  => 'number',
                        'placeholder'           => '',
                        // 'description'           => "Legger et påslag på estimatet til fraktkostnaden",
                        'default'               => '0',
                        'desc_tip'              => true
                    ),
                    'estimate_freight_cost_rouding' => array(
                        'title'                 => __('Estimer kostnad: Avrund estimat', 'logistra-robots'),
                        'type'                  => 'checkbox',
                        'class'                 => '',
                        'css'                   => 'width: 16px; paddding-top: 10px;',
                        'placeholder'           => '',
                        'label'                 => __('Skal estimert kostnad bli opprundet til nærmeste 9', 'logistra-robots'),
                        // 'description'           => __('', 'logistra-robots'),
                        'default'               => 'no',
                        'desc_tip'              => true,
                        'custom_attributes'     => array(),
                        'disabled'              => false,
                    ),
                    'estimate_freight_cost_volume' => array(
                        'title'                 => __('Estimer kostnad: Beregn volum', 'logistra-robots'),
                        'type'                  => 'checkbox',
                        'class'                 => '',
                        'css'                   => 'width: 16px; paddding-top: 10px;',
                        'placeholder'           => '',
                        'label'                 => __('Vil sende inn kalkulert volum av alle produkter i handlekurven for å få estimert pris. (OBS. bruker kun volum fra produkter hvor det er angitt lengde, bredde, høyde. Merk at det er pakiningsstørrelse det tas hensyn til i fraktsammenheng. Om flere produkter sendes i en annen eske, er denne eskens størrelse som er den korrekte å benytte i fraktsammenheng, men Woocommerce har ingen egne register for å kunne anngi slike esker. Du bør derfor ta høyde for at denne beregningen i enkelte tilfeller vil være feil om flere produkter sendes i samme eske. Les mer om fraktbegregningsvekt på transportøren sin hjemmesider om du er usikker på noe i denne sammenheng. ', 'logistra-robots'),
                        // 'description'           => __('', 'logistra-robots'),
                        'default'               => 'no',
                        'desc_tip'              => true,
                        'custom_attributes'     => array(),
                        'disabled'              => false,
                    ),
                    'debug' => array(
                        'title'                 => __('Feilsøking', 'logistra-robots'),
                        'type'                  => 'checkbox',
                        'class'                 => '',
                        'css'                   => 'width: 16px; paddding-top: 10px;',
                        'placeholder'           => '',
                        'label'                 => __('Vil logge alle forspørsler i WC -> Status -> Logs -> logistra-robots-freight-method', 'logistra-robots'),
                        // 'description'           => __('', 'logistra-robots'),
                        'default'               => 'no',
                        'desc_tip'              => true,
                        'custom_attributes'     => array(),
                        'disabled'              => false,
                    ),

                );
            } // End init_form_fields()
        }
    }
}
