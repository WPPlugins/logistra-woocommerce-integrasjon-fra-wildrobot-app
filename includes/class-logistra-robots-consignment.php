<?php

class Logistra_Robots_Consignment
{
    public static function handle_consignment_respons($consignment_response, $args)
    {
        $args = wp_parse_args($args, [
            "orderId" => null,
            "logSentBefore" => true,
            "completeOrder" => true,
            "title" => null
        ]);
        if ($args['title'] === null) {
            $orderNoteText = "<b>Levering opprettet</b>";
        } else {
            $orderNoteText = "<b>" . $args['title'] . "</b>";
        }
        $orderNoteText .= '</br></br>';
        $messages = array();

        /* no reponse */
        if ($consignment_response === null || $consignment_response === 404 || empty($consignment_response)) {
            throw new Exception(__('Ingen kobling til fraktserver.', 'logistra-robots'));
        }

        /* error */
        if (property_exists($consignment_response, 'error')) {
            if (is_string($consignment_response->error)) {
                $orderNoteText .=  substr($consignment_response->error, 0, 80) . '</br>';
                array_push($messages, substr($consignment_response->error, 0, 80));
            } else if (is_array($consignment_response->error)) {
                foreach ($consignment_response->error as $error) {
                    $orderNoteText .= substr($error, 0, 80) . '</br>';
                    array_push($messages, substr($error, 0, 80));
                }
            }
            if ($args['orderId'] !== null) {
                $order = wc_get_order($args['orderId']);
                $orderNoteText .= __('Det oppsto en feil ved sending av denne ordren til Logistra.', 'logistra-robots');
                $orderNoteText .= '</br></br>';
                $order->add_order_note($orderNoteText);
            }
            $messagesAsString = implode(",", $messages);
            throw new Exception($messagesAsString ? $messagesAsString : "Fant ingen feilmelding.");
        }

        /* Log order created */
        if (property_exists($consignment_response, 'id') && property_exists($consignment_response, 'number')) {
            $orderNoteText .= "<b>Sendingsnummer</b>" . '</br>';
            $orderNoteText .= $consignment_response->{'number'} . '</br>';
            $orderNoteText .= '</br>';
            if (property_exists($consignment_response, 'product') && property_exists($consignment_response->product, 'name')) {
                array_push($messages, sprintf(__("Levering %s opprettet med %s"), $consignment_response->{'number'}, $consignment_response->product->name));
            } else {
                array_push($messages, sprintf(__("Levering %s opprettet"), $consignment_response->{'number'}));
            }
        }

        /* Cost estimate */
        if (property_exists($consignment_response, 'cost-estimate-gross') &&  $consignment_response->{'cost-estimate-gross'} != 0) {
            $orderNoteText .= '<b>' . __('Estimert fraktkost:', 'logistra-robots') . '</b>' . '</br>';
            $orderNoteText .= sprintf(__('Kr. %s eks. mva.', 'logistra-robots'), $consignment_response->{'cost-estimate-gross'}) . '</br>';
            $orderNoteText .= '</br>';
            array_push($messages, sprintf(__("Estimert fraktkost: %s"), $consignment_response->{'cost-estimate-gross'}));
        }

        /* tracking-url */
        if (property_exists($consignment_response, 'tracking-url')) {
            $orderNoteText .= '<b>' . __('Sporing:', 'logistra-robots') . '</b>' . '</br>';
            $orderNoteText .= sprintf('<a href="%2$s" target="_blank">%1$s</a> ', __('Klikk for å spore pakken:', 'logistra-robots'), $consignment_response->{'tracking-url'}) . '</br>';
            $orderNoteText .= '</br>';
            if ($args['orderId'] !== null) {
                update_post_meta($args['orderId'], 'logistra-robots-tracking-url', $consignment_response->{'tracking-url'});
            }
        }

        /* consignment-pdf */
        if (property_exists($consignment_response, 'consignment-pdf')) {
            $orderNoteText .= '<b>' . __('Etikett:', 'logistra-robots') . '</b>' . '</br>';
            $orderNoteText .= sprintf('<a href="%2$s" target="_blank">%1$s</a> ', __('Klikk her for å laste ned:', 'logistra-robots'), $consignment_response->{'consignment-pdf'}) . '</br>';
            $orderNoteText .= '</br>';
        }

        /* Log if we have sent this order before */
        if ($args['logSentBefore'] === true && $args['orderId'] !== null) {
            if (!update_post_meta($args['orderId'], 'logistra-robots-sent', 'yes')) {
                $orderNoteText .= '<b>Nb!</b>' . '</br>';
                $orderNoteText .= __('- Denne ordren har tidligere blitt sendt til Logistra Cargonizer.', 'logistra-robots') . '</br>';
            }
        }

        /* Order related actions */
        if ($args['orderId'] !== null) {
            $order = wc_get_order($args['orderId']);

            /* Should we complete the order */
            if ($args['completeOrder'] === true && (get_option('logistra-robots-setting-complete-order') == 'yes') ? true : false) {
                $completeOrderToStatus = get_option('logistra-robots-setting-complete-order-to-status', null);
                $new_status = 'wc-completed';
                if ($completeOrderToStatus !== null && $completeOrderToStatus !== "") {
                    $new_status = $completeOrderToStatus;
                }
                if (wc_is_order_status($new_status)) {
                    $order->update_status($new_status);
                    $orderNoteText .= __('- Ordren ble fullført ved opprettelse av levering.', 'logistra-robots') . '</br>';
                }
            }
            /* Log info to order */
            $order = wc_get_order($args['orderId']);
            $order->add_order_note($orderNoteText);
        }


        return $messages;
    }

    public static function create_consignment($args)
    {
        $args = wp_parse_args($args, [
            "orderId" => null,
            'shippingMethod' => null,
            "transportAgreementId" => null,
            "transportProductIdentifier" => null,
            "packages" => null,
            "weight" => null,
            "transferNow" => null,
            'transportDescription' => null,
            "consigneeMessage" => null,
            "carrierMessage" => null,
            "length" => null,
            "width" => null,
            "height" => null,
            "returnAddress" => null,
            "printerDefault" => null,
            "printerInterval" => null,
            "printTime" => null,
            "transferInterval" => null,
            "transferTime" => null,
            "services" => null,
            "carrier" => null,
            "pickuppoint" => null,
            "country" => null,
            "postcode" => null,
            "emailLabel" => null,
            "bookingRequest" => null,
            "consignee" => null,
            "verification" => null,
            "returnLabel" => null,
        ]);

        $output = array();

        // All variables set her may be overriden later if args provided
        if ($args['shippingMethod'] !== null) {
            require_once plugin_dir_path(dirname(__FILE__)) .
                'includes/class-logistra-robots-options.php';
            $shipping_method_options = Logistra_Robots_Options::get_shipping_method_options($args['shippingMethod']);
            $test = get_option('logistra-robots-fallback-freight-product', 'no');
            if (($shipping_method_options["productIdentifier"] === null || $shipping_method_options["transportAgreementId"] === null) && get_option('logistra-robots-fallback-freight-product', 'no') === "yes") {
                $shipping_method_options = Logistra_Robots_Options::get_shipping_method_options("fallbackFreightProduct:0");
            }

            if ($shipping_method_options['returnLabel'] === "yes") {
                $return_label_settings = Logistra_Robots_Options::get_shipping_method_return_label($args['shippingMethod']);
                $output['returnLabel'] = $return_label_settings;
            }
            /* transferNow */
            if ($shipping_method_options['selectedTransferTime'] === null && get_option('logistra-robots-selected-transfer-method', null) === "now") {
                $output['transferNow'] = true;
            } else {
                $output['transferNow'] = false;
            }

            /* transportAgreementId */
            if ($shipping_method_options["transportAgreementId"] !== null) {
                $output['transportAgreementId'] = $shipping_method_options["transportAgreementId"];
            }

            /* transportProductIdentifier */
            if ($shipping_method_options["productIdentifier"] !== null) {
                $output['transportProductIdentifier'] = $shipping_method_options["productIdentifier"];
            }

            /* print */
            $shippingMethodSpesificPrinter = ($shipping_method_options['printer'] !== null && $shipping_method_options['printer'] !== "");
            if ($shippingMethodSpesificPrinter) {
                $output['printerDefault']  = $shipping_method_options['printer'];
            } else {
                $output['printerDefault'] = get_option('logistra-robots-printer-default', null);
            }
            $shippingMethodSpesificPrintTime = ($shipping_method_options['selectedPrintTime'] !== null && $shipping_method_options['selectedPrintTime'] !== "");
            if ($shippingMethodSpesificPrintTime) {
                $printerInterval = 'time';
                $printTime = $shipping_method_options['selectedPrintTime'];
            } else {
                $printerInterval =  get_option('logistra-robots-printer-interval', null);
                $printTime = get_option('logistra-robots-printer-interval-time', null);
            }
            $output['printTime'] = self::get_print_time($printerInterval, $printTime);


            /* transfer */
            $shippingMethodSpesificTransferInterval = $shipping_method_options['selectedTransferTime'] !== null && $shipping_method_options['selectedTransferTime'] !== "";
            if ($shippingMethodSpesificTransferInterval) {
                $output['transferInterval'] = $shipping_method_options['selectedTransferTime'];
            } else {
                $output['transferInterval']  = get_option('logistra-robots-selected-transfer-method', null);
            }
            $shippingMethodSpesificTransferTime = ($shipping_method_options['selectedTransferTime'] !== null && $shipping_method_options['selectedTransferTime'] !== "");
            if ($shippingMethodSpesificTransferTime) {
                $transferTime = $shipping_method_options['selectedTransferTime'];
            } else {
                $transferTime = get_option('logistra-robots-selected-transfer-time', null);
            }
            $transferTime = $shippingMethodSpesificTransferTime ? $shipping_method_options['selectedTransferTime'] : get_option('logistra-robots-selected-transfer-time', null);
            $output["transferTime"] = self::get_transfer_time($output['transferInterval'], $transferTime, $output['printTime']);

            /* Services */
            $output["services"]  = $shipping_method_options["services"];

            /* servicePartner */
            if ($args["orderId"] !== null && $shipping_method_options['carrier'] !== null) {
                $output["pickuppoint"] = get_post_meta($args["orderId"], '_shipping_service_partner', true);
                $output["servicePartner"] = self::get_pickupoint_for_order($output["pickuppoint"], $shipping_method_options['carrier'], $args["orderId"]);
            }
        }

        /* transferNow */
        if ($args['transferNow'] !== null) {
            $output['transferNow'] = $args['transferNow'];
        } else {
            $output['transferNow'] = get_option('logistra-robots-selected-transfer-method', null) === "now";
        }

        /* transportDescription */
        if ($args['transportDescription'] !== null) {
            $output['transportDescription'] = $args['transportDescription'];
        } elseif ($args['orderId'] !== null) {
            $output['transportDescription'] = self::get_transport_description_from_order(
                $args['orderId']
            );
        } else {
            throw new Exception('Fant ikke tranport beskrivelse');
        }

        /* consignee */
        if ($args['consignee'] !== null) {
            if ($args['consignee']['name'] !== null) {
                $output['consignee']['name'] = $args['consignee']['name'];
            } else {
                throw new Exception('Må definere consignee navn når du overskriver consignee.');
            }
            if ($args['consignee']['address1'] !== null) {
                $output['consignee']['address1'] = $args['consignee']['address1'];
            } else {
                throw new Exception('Må definere consignee address1 når du overskriver consignee.');
            }
            if ($args['consignee']['country'] !== null) {
                $output['consignee']['country'] = $args['consignee']['country'];
            } else {
                $output['consignee']['country'] = "NO";
            }
            if ($args['consignee']['postcode'] !== null) {
                $output['consignee']['postcode'] = $args['consignee']['postcode'];
            } else {
                throw new Exception('Må definere consignee postcode når du overskriver consignee.');
            }
            if ($args['consignee']['city'] !== null) {
                $output['consignee']['city'] = $args['consignee']['postcode'];
            } else {
                throw new Exception('Må definere consignee by(city) når du overskriver consignee.');
            }
            if ($args['consignee']['phone'] !== null) {
                $output['consignee']['phone'] = $args['consignee']['phone'];
            }
            if ($args['consignee']['mobile'] !== null) {
                $output['consignee']['mobile'] = $args['consignee']['mobile'];
            }
            if ($args['consignee']['email'] !== null) {
                $output['consignee']['email'] = $args['consignee']['email'];
            }
            if ($args['consignee']['contactPerson'] !== null) {
                $output['consignee']['contact-person'] = $args['consignee']['contactPerson'];
            }
            if ($args['consignee']['address2'] !== null) {
                $output['consignee']['address2'] = $args['consignee']['address2'];
            }
        } else if ($args['orderId'] !== null) {
            $output['consignee'] = self::get_consignee_for_order($args['orderId']);
        } else {
            throw new Exception('Du må enten sende inn Ordre ID eller Consignee (navn, adresse, by, postkode).');
        }

        /* weight */
        if ($args['weight'] !== null) {
            $output['weight'] = $args['weight'];
        } elseif (get_option('logistra-robots-static-weight-on-orders') === 'yes') {
            $output['weight'] = get_option('logistra-robots-static-weight-in-kg', 0);
        } elseif ($args['orderId'] !== null) {
            $output['weight'] = self::get_weight_for_order(
                $args['orderId']
            );
        } else {
            throw new Exception('Fant ikke vekt. Du kan sette en statisk fast vekt i Woocommerce -> Logistra -> Innstillinger');
        }

        /* transportAgreementId */
        if ($args['transportAgreementId'] !== null) {
            $output['transportAgreementId'] = $args['transportAgreementId'];
        } else if (!array_key_exists("transportAgreementId", $output) && $args['verification'] !== "no") {
            throw new Exception('Ordre ikke tilkoblet et fraktprodukt. Sett opp dette eller vurder å overkjør ordre.');
        }

        /* transportProductIdentifier */
        if ($args["transportProductIdentifier"] !== null) {
            $output['transportProductIdentifier'] = $args["transportProductIdentifier"];
        } else if (!array_key_exists("transportProductIdentifier", $output) && $args['verification'] !== "no") {
            throw new Exception('Må enten definere en ordre som har en fraktmetode med tilkoblet transportprodukt eller et spesifikkt transportprodukt.');
        }

        /* packages */
        if ($args["packages"] !== null) {
            $output['packages'] = $args["packages"];
        }
        /* bookingRequest */
        if ($args["bookingRequest"] !== null) {
            $output['bookingRequest'] = $args["bookingRequest"];
        } else {
            $output['bookingRequest'] = get_option('logistra-robots-activated-manual-pickup', null) == "yes";
        }
        /* consignee_message */
        if ($args["consigneeMessage"] !== null) {
            $output['consigneeMessage'] = $args["consigneeMessage"];
        } else if ($args["orderId"] !== null) {
            $output['consigneeMessage'] = self::get_consignee_message_from_order($args["orderId"]);
        } else {
            $output['consigneeMessage'] =  'Avsender: ' . esc_html(get_bloginfo("name"));
        }

        /* carrier_message */
        if ($args["carrierMessage"] !== null) {
            $output['carrierMessage'] = $args["carrierMessage"];
        } else if ($args["orderId"] !== null) {
            $output['consigneeMessage'] = self::get_carrier_message_for_order($args["orderId"]);
        }
        $test = get_option('logistra-robots-calculate-volume');
        /* Volume */
        if ($args['length'] !== null && $args['height'] !== null && $args['width'] !== null && $args['volume'] === null) {
            $output['dimensions'] = self::get_dimensions($args);
        } else if ($args['length'] !== null && $args['height'] !== null && $args['width'] !== null && $args['volume'] !== null) {
            $output['dimensions'] = array(
                'length' => $args['length'],
                'height' => $args['height'],
                'width' => $args['width'],
                'volume' => $args['volume'],
            );
        } else if ($args['orderId'] !== null && get_option('logistra-robots-calculate-volume') === "yes") {
            $output['dimensions'] = self::get_dimensions_from_order($args['orderId']);
        }

        /* returnAddress */
        if ($args['returnAddress'] === null) {
            $output['returnAddress'] = self::get_return_address();
        }

        /* printerDefault */
        /* 
        1. Overkjørings printer
        2. Bruker printer
        3. Fraktmetoden printer blir så valgt
        4. Deretter går den på default printer */
        /* printerDefault */

        // 3
        if (!array_key_exists("printerDefault", $output) || $output["printerDefault"] === null) {
            $output['printerDefault'] = get_option('logistra-robots-printer-default', null);
        }
        // 2
        $user_id = wp_get_current_user()->get_site_id();
        $user_printer = get_user_option("logistra-robots-user-printer");
        if ($user_printer !== null && !empty($user_printer)) {
            $output['printerDefault'] = $user_printer;
        }
        // 1
        if ($args['printerDefault'] !== null) {
            $output['printerDefault'] = $args['printerDefault'];
        }


        /* printerInterval */
        if ($args['printerInterval'] !== null && $args['printTime'] !== null) {
            $output['printTime'] = self::get_print_time($args['printerInterval'], $args['printTime']);
        } else if (!array_key_exists("printTime", $output)) {
            $printerInterval = get_option('logistra-robots-printer-interval', null);
            $printTime = get_option('logistra-robots-printer-interval-time', null);
            $output['printTime'] = self::get_print_time($printerInterval, $printTime);
        }

        /* transferTime */
        if ($args['transferInterval'] !== null && $args['transferTime'] !== null) {
            $output['transferTime'] = self::get_print_time($args['transferInterval'], $args['transferTime'], $output['printTime']);
        } else if (!array_key_exists("transferTime", $output)) {
            $transferInterval = get_option('logistra-robots-selected-transfer-method', null);
            $transferTime = get_option('logistra-robots-selected-transfer-time', null);
            $output['transferTime'] = self::get_transfer_time($transferInterval, $transferTime, $output['printTime']);
        }

        // services
        if ($args["services"] !== null) {
            $output["services"] = $args['services'];
        }
        // email_label
        if ($args["emailLabel"] !== null) {
            $output["email_label"] = $args['emailLabel'];
        }

        /* servicePartner */
        if (!empty($output["transportProductIdentifier"])) {
            require_once plugin_dir_path(dirname(__FILE__)) .
                'includes/class-logistra-robots-options.php';
            $transportAgreement = Logistra_Robots_Options::get_transport_agreement_for_shipping_method($output["transportProductIdentifier"]);
            $carrier = $transportAgreement["ta_carrier"]["identifier"];
            // Maybe get from order
            if ($args["orderId"] !== null) {
                $order_pickuppoint = get_post_meta($args["orderId"], '_shipping_service_partner', true);
                // Not allready set, has order pickuoint and not planned on overrid
                if (!array_key_exists("servicePartner", $output) && !empty($order_pickuppoint) && $args["pickuppoint"] === null) {
                    $output["pickuppoint"] = get_post_meta($args["orderId"], '_shipping_service_partner', true);
                    $output["servicePartner"] = self::get_pickupoint_for_order($output["pickuppoint"], $carrier, $args["orderId"]);
                }
            }
            // Override
            if ($args["pickuppoint"] !== null) {
                $output["pickuppoint"] = $args['pickuppoint'];
                $postcode_pickuppoint = $args['postcode'] ? $args['postcode'] : $output["consignee"]["postcode"];
                $country_pickuppoint =  $args['country'] ? $args['country'] : $output["consignee"]["country"];
                $output["servicePartner"] = self::get_pickupoint($args['pickuppoint'], $carrier,  $country_pickuppoint, $postcode_pickuppoint);
            }
            // fallback
            if ($transportAgreement["requires_service_partner"] && !array_key_exists("servicePartner", $output)) {
                $postcode_pickuppoint = $args['postcode'] ? $args['postcode'] : $output["consignee"]["postcode"];
                $country_pickuppoint =  $args['country'] ? $args['country'] : $output["consignee"]["country"];
                $output["servicePartner"] = self::get_pickupoint($args['pickuppoint'], $carrier, $country_pickuppoint, $postcode_pickuppoint);
            }
        }

        // orderId
        if ($args["orderId"] !== null) {
            $output["orderId"] = $args['orderId'];
        }

        // Estimate
        if ($args["estimate"] !== null) {
            $output["estimate"] = $args['estimate'];
        }

        // bookingRequest
        if ($args["bookingRequest"] !== null) {
            $output["bookingRequest"] = $args['bookingRequest'];
        }

        // verification
        if ($args["verification"] !== null) {
            $output["verification"] = $args['verification'];
        }

        // Make sure test variables are set correctly
        require_once plugin_dir_path(dirname(__FILE__)) .
            'includes/class-logistra-robots-utils.php';
        if (Logistra_Robots_Utils::is_test()) {
            $output['transferNow'] = false;
            $output['transferTime'] = strtotime('+59 year');
        }


        // Handle spesific delivery cases
        // ANCHOR dhl_express_worldwide_nondoc
        if ($output["transportProductIdentifier"] === "dhl_express_worldwide_nondoc") {
            if (empty($args['orderId'])) {
                if ($args['verification'] === "yes") {
                    throw new Exception('Leveranser med DHL Express Worldwide (nondoc) må være knyttet til en ordre for å hente toll beløp og valuta.');
                }
            }
            $amounts = self::get_order_amounts($args['orderId']);
            require_once plugin_dir_path(dirname(__FILE__)) .
                'includes/class-logistra-robots-options.php';
            $export_settings = Logistra_Robots_Options::get_shipping_method_export_settings($args['shippingMethod']);
            if (array_key_exists("termsOfDelivery", $export_settings)) {
                $output["termsOfDelivery"] =  array(
                    'code' => $export_settings["termsOfDelivery"]->code,
                    'country' => $output["consignee"]["country"],
                    'postcode' => $output['consignee']['postcode'],
                    'city' => $output['consignee']['city'],
                    'amount' => $amounts['amount'],
                    'currency' => $amounts['currency'],
                    "customerNumber" => $export_settings["customerNumber"],
                );
            } else {
                if ($args['verification'] === "yes") {
                    throw new Exception('Leveranser med DHL Express Worldwide (nondoc) krever at leveringsbetingelser er satt opp.');
                }
            }
        }
        if ($output["services"] !== null) {
            foreach ($output["services"] as $service) {
                if ($service->identifier === "bring_priority") {
                    if ($args['shippingMethod'] === null) {
                        throw new Exception('Leveranser med tjensten prioritet må angis med prioritetsnivå');
                    }
                    require_once plugin_dir_path(dirname(__FILE__)) .
                        'includes/class-logistra-robots-options.php';
                    $priority_settings = Logistra_Robots_Options::get_shipping_method_priority_settings($args['shippingMethod']);
                    $service->user_values = $priority_settings["priority"];
                }
            }
        }

        // $json = self::create_json_consignment();
        return $output;
    }

    public static function create_json_consignment($args)
    {
        $args = wp_parse_args($args, [
            "packages" => 1,
            "email_label" => false,
            "services" => array(),
            "print" => false,
            "estimate" => true,
            "email_label" => false,
            "bookingRequest" => false,
            "consigneeMessage" => null,
            "carrierMessage" => null,
            "dimensions" => null,
            "returnAddress" => null,
            "orderId" => null,
            "verification" => "yes",
            'servicePartner' => null,
            "termsOfDelivery" => null
        ]);

        // Check for data errors
        if (empty($args["services"])) {
            $args["services"] = [];
        }
        if ($args['verification'] === "no" && empty($args["transportAgreementId"])) {
            $args["transportAgreementId"] = "";
        }
        if ($args['verification'] === "no" && empty($args["transportProductIdentifier"])) {
            $args["transportProductIdentifier"] = "";
        }

        // Verfication
        if ($args['verification'] === "yes") {
            if (empty($args['printerDefault'])) {
                throw new Exception('Fant ingen printer definert for oppdraget. Standard printer kan defineres i Woocommerce -> Innstillinger -> Logistra');
            }
            if (empty($args['transportAgreementId'])) {
                throw new Exception('Fant ingen transport avtale id');
            }
            if (empty($args['transportProductIdentifier'])) {
                throw new Exception('Fant ingen transport produkt');
            }
            if (empty($args['consignee'])) {
                throw new Exception('Fant ingen transport mottaker');
            }
        }
        $consignmentArray = array(
            "print" => array(
                'printerDefault' => $args['printerDefault'],
                'printTime' => $args['printTime'],
            ),
            "transfer" => array(
                'transferTime' =>  $args['transferTime'],
                'auto' => $args['transferNow'],
            ),
            "consignment" => array(
                (object) array(
                    '_attributes' => array(
                        'transport_agreement' =>  $args['transportAgreementId'],
                        'print' => $args['print'],
                        'estimate' => $args['estimate'],
                    ),
                    'transfer' => $args['transferNow'],
                    'email_label_to_consignee' => $args['email_label'],
                    'values' => array(
                        'value' => array(
                            (object) array(
                                '_attributes' => array(
                                    'name' => 'provider',
                                    'value' => "WildRobot.app",
                                )
                            ),
                            (object) array(
                                '_attributes' => array(
                                    'name' => 'provider-email',
                                    'value' => "bipbop@wildrobot.app",
                                )
                            ),
                            (object) array(
                                '_attributes' => array(
                                    'name' => 'provider-version',
                                    'value' => LOGISTRA_ROBOTS_PLUGIN_VERSION,
                                )
                            )
                        ),
                    ),
                    "booking_request" => $args['bookingRequest'],
                    'product' => $args["transportProductIdentifier"],
                    "parts"      => array(
                        "consignee" => $args['consignee'],
                    ),
                    "items"      => array(
                        array(
                            "item" => array(
                                "_attributes" => array(
                                    "amount"      => $args['packages'],
                                    "description" => substr($args['transportDescription'], 0, 200),
                                    "type"        => "PK",
                                    "weight"      => $args['weight'],
                                ),
                            )
                        ),
                    ),
                ),
            ),
        ); // END consignments array

        if ($args['carrierMessage'] !== null) {
            $consignmentArray["consignment"][0]->messages["carrier"] = $args['carrierMessage'];
        }
        if ($args['consigneeMessage'] !== null) {
            $consignmentArray["consignment"][0]->messages["consignee"] = $args['consigneeMessage'];
        }

        if ($args['servicePartner'] !== null) {
            $consignmentArray["consignment"][0]->parts["service_partner"] = array(
                "number" => $args['servicePartner']["number"],
                "name" => $args['servicePartner']["name"],
                "address1" =>  array_key_exists('address1', $args['servicePartner']) ? $args['servicePartner']["address1"] : "",
                "postcode" => $args['servicePartner']["postcode"],
                "city" => $args['servicePartner']["city"],
                "country" => $args['servicePartner']["country"],
            );
        }

        if ($args['orderId'] !== null) {
            $order = wc_get_order($args['orderId']);
            $consignmentArray["consignment"][0]->values["value"] = array_merge($consignmentArray["consignment"][0]->values["value"], array(
                (object) array(
                    '_attributes' => array(
                        'name' => 'ordre_id',
                        'value' => $order->get_order_number(),
                    )
                )
            ));

            $consignmentArray["consignment"][0]->references["consignor"] = $order->get_order_number();
            $consignmentArray["consignment"][0]->references["consignee"] = "Ordre nr: " . $order->get_order_number();
        }

        if ($args['dimensions'] !== null) {
            $consignmentArray["consignment"][0]->items[0]["item"]["_attributes"] = array_merge($consignmentArray["consignment"][0]->items[0]["item"]["_attributes"], $args['dimensions']);
        }
        if ($args['returnAddress'] !== null) {
            $consignmentArray["consignment"][0]->parts["return_address"] = $args['returnAddress'];
        }
        // Services
        $serviceArray = array();
        foreach ($args['services'] as $service) {
            if (is_array($service)) {
                // wildrobot_booking_request
                if ($service['identifier'] === "wildrobot_booking_request") {
                    $consignmentArray["consignment"][0]->booking_request = true;
                    continue;
                }
                // bring_priority
                if ($service['identifier'] === "bring_priority") {
                    array_push($serviceArray, (object) array(
                        '_attributes' => array(
                            'id' => $service['identifier'],
                            'type' =>  $service['user_values']->value
                        )
                    ));
                    continue;
                }
                // Add all services to consignment
                array_push($serviceArray, (object) array(
                    '_attributes' => array(
                        'id' => $service['identifier'],
                    )
                ));
            } else {
                // wildrobot_booking_request
                if ($service->identifier === "wildrobot_booking_request") {
                    $consignmentArray["consignment"][0]->booking_request = true;
                    continue;
                }
                // bring_priority
                if ($service->identifier === "bring_priority") {
                    array_push($serviceArray, (object) array(
                        '_attributes' => array(
                            'id' => $service->identifier,
                            'type' =>  $service->user_values->value
                        )
                    ));
                    continue;
                }
                // Add all services to consignment
                array_push($serviceArray, (object) array(
                    '_attributes' => array(
                        'id' => $service->identifier,
                    )
                ));
            }
        }
        $consignmentArray["consignment"][0]->services["service"] =  $serviceArray;

        // Handle spesific rules
        if ($consignmentArray["consignment"][0]->product === "dhl_domestic_express") {
            unset($consignmentArray["consignment"][0]->references["consignee"]);
        }

        // ANCHOR dhl_express_worldwide_nondoc
        if ($args["termsOfDelivery"] !== null) {
            $consignmentArray["consignment"][0]->tod = (object) array(
                '_attributes' => array(
                    'code' => $args["termsOfDelivery"]['code'],
                    'country' => $args["termsOfDelivery"]['country'],
                    'postcode' => $args["termsOfDelivery"]['postcode'],
                    'city' => $args["termsOfDelivery"]['city'],
                )
            );
            $added_customs_value = false;
            foreach ($consignmentArray["consignment"][0]->services["service"] as $service) {
                if ($service->_attributes["id"] === "dhl_express_customs_value") {
                    $service->amount = $args["termsOfDelivery"]['amount'];
                    $service->currency = strtolower($args["termsOfDelivery"]["currency"]);
                    $service->paid_by_custno = $args["termsOfDelivery"]["customerNumber"];
                    $added_customs_value = true;
                }
            }
            if ($args['verification'] === "yes" && !$added_customs_value) {
                throw new Exception('Leveranser med DHL Express Worldwide (nondoc) krever at tjenesten Tollverdi er lagt til.');
            }
        }


        return apply_filters('logistra-robots-consignment', $consignmentArray);
    }

    public static function create_consignment_with_shipping_method($args)
    {
        if ($args['orderId'] === null) {
            throw new Exception('Kan ikke lage consingment fra fraktmetode uten ordre id');
        }
        $order = wc_get_order($args['orderId']);
        $shipping_methods = $order->get_shipping_methods();
        foreach ($shipping_methods as $shipping_method) {
            $args['shippingMethod'] = $shipping_method;
            break; // TODO - Handle multiple shipping methods
        }
        return self::create_consignment($args);
    }

    private static function get_consignee_for_order($orderId)
    {
        $order = wc_get_order($orderId);
        $country = !empty($order->get_shipping_country()) ? $order->get_shipping_country() : $order->get_billing_country();
        if (strlen($country) === 0) {
            $country = "NO";
        }
        return array(
            "name"     => apply_filters('logistra_robots_parts_cosignee_name', self::get_name_for_order($orderId)),
            "address1" => esc_html(!empty($order->get_shipping_address_1()) ? $order->get_shipping_address_1() : $order->get_billing_address_1()),
            "country"  => apply_filters('logistra_robots_parts_cosignee_country', $country, $orderId),
            "postcode" => !empty($order->get_shipping_postcode()) ? $order->get_shipping_postcode() : $order->get_billing_postcode(),
            "city"     => !empty($order->get_shipping_city()) ? $order->get_shipping_city() : $order->get_billing_city(),
            "phone"    => $order->get_billing_phone(),
            "mobile"   => apply_filters("logistra-robots-consignment-consignee-mobile", $order->get_billing_phone(), $orderId),
            "email"    => apply_filters("logistra-robots-consignment-consignee-email", esc_html($order->get_billing_email()), $orderId),
            "contact-person"    => esc_html(!empty($order->get_formatted_shipping_full_name()) ? $order->get_formatted_shipping_full_name() : $order->get_formatted_billing_full_name()),
            "address2"    => esc_html(!empty($order->get_shipping_address_2()) ? $order->get_shipping_address_2() : $order->get_billing_address_2())
        );
    }
    private static function get_carrier_message_for_order($orderId)
    {
        $order = wc_get_order($orderId);
        return esc_html($order->get_customer_note());
    }
    private static function get_name_for_order($orderId)
    {
        $order = wc_get_order($orderId);
        $name = !empty(str_replace(" ", "", $order->get_formatted_shipping_full_name())) ? $order->get_formatted_shipping_full_name() : $order->get_formatted_billing_full_name();
        // Should we add company information
        if (get_option('logistra-robots-add-org-name-to-order') == 'yes') {
            $org_name_from_order = $order->get_shipping_company() ? $order->get_shipping_company() : $order->get_billing_company();
            if ($org_name_from_order) {
                // removed Name
                $name = $org_name_from_order . " v/" . $name;
            } else {
                // try to get it from the user
                $org_name_from_customer = (get_user_meta($order->get_customer_id(), 'shipping_company', true))
                    ? get_user_meta($order->get_customer_id(), 'shipping_company', true)
                    : get_user_meta($order->get_customer_id(), 'billing_company', true);
                if ($org_name_from_customer) {
                    $name = $org_name_from_customer  . " v/" . $name;
                }
            }
            return esc_html($name);
        }
        return esc_html($name);
    }

    private static function get_pickupoint_for_order($selected_pickuppoint, $carrier, $orderId)
    {
        $order = wc_get_order($orderId);
        $country = !empty($order->get_shipping_country()) ? $order->get_shipping_country() : $order->get_billing_country();
        $postcode = !empty($order->get_shipping_postcode()) ? $order->get_shipping_postcode() : $order->get_billing_postcode();
        return self::get_pickupoint($selected_pickuppoint, $carrier, apply_filters('logistra_robots_parts_cosignee_country', "NO", $orderId, $country), $postcode);
    }
    private static function get_order_amounts($orderId)
    {
        $order = wc_get_order($orderId);
        $tax = $order->get_total_tax();
        $amount = $order->get_total();
        $currency = $order->get_currency();
        return [
            "amount" => $amount - $tax,
            "currency" => $currency
        ];
    }

    private static function get_pickupoint($selected_pickuppoint, $carrier, $country, $postcode)
    {
        $country = empty($country) ? apply_filters('logistra_robots_default_pickuppoint_country', "NO") : $country;
        require_once plugin_dir_path(dirname(__FILE__)) .
            'includes/class-logistra-robots-cargonizer.php';
        $servicePartnersObject = Logistra_Robots_Cargonizer::get_service_partners(
            $country,
            $postcode,
            $carrier
        );
        $servicePartners = $servicePartnersObject["servicePartners"];
        $bestMatch = $servicePartners[0];
        foreach ($servicePartners as $key => $servicePartner) {
            if (intval($selected_pickuppoint) == intval($servicePartner['number'])) {
                $bestMatch = $servicePartner;
            }
        }
        return $bestMatch;
    }

    private static function get_print_time($printerInterval, $printTimeString)
    {
        // Calculate local time
        $nowLocal = strToTime(current_time('mysql'));
        switch ($printerInterval) {
            case 'time':
                $printTimeDate = strtotime($printTimeString);
                $printTimeInFuture = $printTimeDate - $nowLocal > 0 ? true : false;
                if ($printTimeInFuture) {
                    $printTime = $printTimeDate;
                } else {
                    $printTime = strToTime(' +1day', $printTimeDate);
                }
                break;
            case 'manual':
                $printTime = strtotime('+59 year');
                break;
            default:
                $printTime = $nowLocal;
                break;
        }
        // Print time must be UTC 
        return self::localToUTCtime($printTime);/* + $diffUTC, */
    }

    private static function get_transfer_time($transferInterval, $transferTimeString, $printTime)
    {
        $nowLocal = strToTime(current_time('mysql'));
        switch ($transferInterval) {
            case 'time':
                $transferTimeDate = strtotime($transferTimeString);
                // $future = $nowLocal - $transferTimeDate ? false : true;
                $transferTimeAfterPrintTime = $transferTimeDate - $printTime > 0 ? true : false;
                if ($transferTimeAfterPrintTime) {
                    $transferTime = $transferTimeDate;
                } else {
                    $transferTime = strToTime(' +1day', $transferTimeDate);
                }
                break;
            case 'manual':
                $transferTime = strtotime('+59 year');
                break;
            case 'none':
                $transferTime = strToTime('+59 year');
                break;
            default:
                $transferTime = $nowLocal;
                break;
        }
        // Transfer time must be UTC 
        return self::localToUTCtime($transferTime);
    }
    private static function localToUTCtime($local)
    {
        $nowLOCAL = strToTime(current_time('mysql'));
        $tz = date_default_timezone_get();
        date_default_timezone_set('UTC');

        $nowUTC = time();

        date_default_timezone_set($tz);
        $diff = $nowUTC - $nowLOCAL;
        $utc = $local + $diff;
        return $utc;
    }

    private static function get_return_address()
    {
        $array = array();
        // Add return address
        $returnAddress1 = get_option('logistra-robots-return-address-address1', false);
        $returnPostcode = get_option('logistra-robots-return-address-postcode', false);
        $returnCity = get_option('logistra-robots-return-address-city', false);
        $returnCountry = get_option('logistra-robots-return-address-country', false);
        if ($returnAddress1 && $returnAddress1 !== "") {
            if ($returnPostcode && $returnPostcode !== "") {
                if ($returnCity && $returnCity !== "") {
                    if ($returnCountry && $returnCountry !== "") {
                        $array = array(
                            "name"   => apply_filters('logistra_robots_parts_return_address_name', get_bloginfo("name")),
                            "address1"     =>  esc_html(get_option('logistra-robots-return-address-address1', false)),
                            "address2" => esc_html(get_option('logistra-robots-return-address-address2', false)),
                            "postcode"  => esc_html(get_option('logistra-robots-return-address-postcode', false)),
                            "city" => esc_html(get_option('logistra-robots-return-address-city', false)),
                            "country"     => esc_html(get_option('logistra-robots-return-address-country', false)),
                        );
                    }
                }
            }
        }
        return $array;
    }

    private static function get_dimensions_from_order($orderId)
    {
        $order = wc_get_order($orderId);
        $_pf = new WC_Product_Factory();

        $values = [
            "length" => 0,
            "width" => 0,
            "height" => 0,
            "volume" => 0,
        ];
        if (sizeof($order->get_items(), false) > 0) {
            $max_dimensions = [
                "length" => 0,
                "width" => 0,
                "height" => 0,
            ];
            foreach ($order->get_items() as $item) {
                if ($item['product_id'] > 0) {
                    $_product = $_pf->get_product($item['product_id']);
                    if (!is_object($_product)) continue; // skip virtual products

                    if (!$_product->is_virtual()) {
                        $dimensions = [
                            "length" => intval($_product->get_length()),
                            "width" => intval($_product->get_width()),
                            "height" => intval($_product->get_height()),
                        ];
                        $dimension_diff = [
                            "length" => $max_dimensions["length"] - $dimensions["length"],
                            "width" => $max_dimensions["width"] - $dimensions["width"],
                            "height" => $max_dimensions["height"] - $dimensions["height"],
                        ];
                        asort($dimension_diff);
                        $i = 0;
                        foreach ($dimension_diff as $dimension => $value) {
                            if ($i !== 2) {
                                $max_dimensions[$dimension] = $max_dimensions[$dimension] + $dimensions[$dimension];
                            } else {
                                $max_dimensions[$dimension] = max($max_dimensions[$dimension], ($dimensions[$dimension] * $item['quantity']));
                            }
                            $i++;
                        }
                        if ($dimensions["length"] && $dimensions["width"] && $dimensions["height"]) {
                            $values["length"] = $values["length"] + ($dimensions["length"] * $item['quantity']);
                            $values["width"] = $values["width"] + ($dimensions["width"] * $item['quantity']);
                            $values["height"] = $values["height"] + ($dimensions["height"] * $item['quantity']);
                            $values["volume"] = $values["volume"] + (($dimensions["length"] * $dimensions["width"] * $dimensions["height"]) * $item['quantity']);
                        }
                    }
                }
            }
            // TODO Box / package volume calculator
            // $values["box_volume"] = $max_dimensions["length"] * $max_dimensions["width"] * $max_dimensions["height"];
            $volume_unit = get_option('woocommerce_dimension_unit');
            // ensures we have cm
            if ($volume_unit !== "cm") {
                $values["volume"] = wc_get_dimension($values["volume"], "cm", $volume_unit);
            }
            // Logistra must be dm3 so we need to convert it
            $values["volume"] = $values["volume"] * 0.001;
            $values["volume"] = $values["volume"] > 0 ? round($values["volume"], 3, PHP_ROUND_HALF_DOWN) : 0;
            return $values;
        }
    }
    private static function get_dimensions($args)
    {
        $array = array();
        if ($args['length'] && $args['height'] && $args['width']) {
            $array["length"] = strval($args['length']);
            $array["height"] = strval($args['height']);
            $array["width"] = strval($args['width']);

            $volume = $args['length'] * $args['height'] * $args['width'];
            $volume_unit = get_option('woocommerce_dimension_unit');
            // ensures we have cm
            if ($volume_unit !== "cm") {
                $volume = wc_get_dimension($volume, "cm", $volume_unit);
            }
            // Logistra must be dm3 so we need to convert it
            $volume = $volume * 0.001;
            $array["volume"] = strval($volume);
        }
        return $array;
    }

    private static function get_transport_description_from_order($orderId)
    {
        $order = wc_get_order($orderId);
        if (get_option('logistra-robots-consignment-description-product-names') === 'yes') {
            $all_products = $order->get_items();
            $name_array = [];
            foreach ($all_products as $key => $product) {
                array_push(
                    $name_array,
                    $product->get_quantity() . 'x' . $product->get_name() . ','
                );
            }
            $transport_description = join(' ', $name_array);
        } else {
            $transport_description = sprintf(
                __('%s produkter', 'logistra-robots'),
                count($order->get_items())
            );
        }
        return esc_html($transport_description);
    }

    private static function get_consignee_message_from_order($orderId)
    {
        $order = wc_get_order($orderId);
        return  __('Avsender: ', 'logistra-robots') . esc_html(get_bloginfo("name")) . ',' . __(' Mottaker: ', 'logistra-robots') . esc_html($order->get_formatted_shipping_full_name());;
    }

    private static function get_weight_for_order($orderId)
    {
        $order = wc_get_order($orderId);
        $weight    = 0;
        if (sizeof($order->get_items(), false) > 0) {
            foreach ($order->get_items() as $item) {
                if ($item['product_id'] > 0) {
                    $_product = $order->get_product_from_item($item);
                    if (!is_object($_product)) continue; // skip virtual products
                    if (!$_product->is_virtual()) {
                        $product_weight = $_product->get_weight();

                        if ($product_weight) {
                            $weight += $_product->get_weight() * $item['qty'];
                        }
                    }
                }
            }
            $weight_unit = get_option('woocommerce_weight_unit');
            if ($weight_unit !== "kg") {
                $weight = wc_get_weight($weight, "kg", $weight_unit);
            }
        }
        if ($weight > 0) $weight = $weight; // todo: implement weight packaging
        return apply_filters('logistra_robots_set_order_weight', round($weight, 3, PHP_ROUND_HALF_DOWN), $orderId);
    }
}
