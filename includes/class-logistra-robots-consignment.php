<?php

class Logistra_Robots_Consignment
{
    public static function handle_consignment_respons($shipment, $args)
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
        if ($shipment === null || $shipment === 404 || empty($shipment)) {
            throw new Exception(__('Ingen kobling til fraktserver.', 'logistra-robots'));
        }

        /* error */
        if (property_exists($shipment, 'error')) {
            if (is_string($shipment->error)) {
                $orderNoteText .=  substr($shipment->error, 0, 80) . '</br>';
                array_push($messages, substr($shipment->error, 0, 80));
            } else if (is_array($shipment->error)) {
                foreach ($shipment->error as $error) {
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
        if (property_exists($shipment->cargonizerShipment, 'id') && property_exists($shipment->cargonizerShipment, 'number')) {
            $orderNoteText .= "<b>Sendingsnummer</b>" . '</br>';
            $orderNoteText .= $shipment->cargonizerShipment->{'number'} . '</br>';
            $orderNoteText .= '</br>';
            if ($shipment->cargonizerShipment->productName !== null) {
                array_push($messages, sprintf(__("Levering %s opprettet med %s"), $shipment->cargonizerShipment->number, $shipment->cargonizerShipment->productName));
            } else {
                array_push($messages, sprintf(__("Levering %s opprettet"), $shipment->cargonizerShipment->number));
            }
        }

        /* Cost estimate */
        if ($shipment->cargonizerShipment->costGross !== null && $shipment->cargonizerShipment->costGross != 0) {
            $orderNoteText .= '<b>' . __('Estimert fraktkost(Brutto):', 'logistra-robots') . '</b>' . '</br>';
            $orderNoteText .= sprintf(__('Kr. %s eks/mva (Cargonizer brutto)', 'logistra-robots'), $shipment->cargonizerShipment->costGross) . '</br>';
            if ($shipment->cargonizerShipment->costNet !== null && $shipment->cargonizerShipment->costNet != 0) {
                $orderNoteText .= sprintf(__('Kr. %s eks/mva (Cargonizer netto)', 'logistra-robots'), $shipment->cargonizerShipment->costNet) . '</br>';
            }
            $orderNoteText .= '</br>';
            array_push($messages, sprintf(__("Estimert fraktkost: %s"), $shipment->cargonizerShipment->costGross));
        }

        if ($shipment->cargonizerShipment->emailLabel === true) {
            $orderNoteText .= 'Etikett sent til kunde' . '</br>';
            $orderNoteText .= '</br>';
            array_push($messages, sprintf(__("Etikett sent til kunde")));
        }

        /* tracking-url */
        if (property_exists($shipment->cargonizerShipment, 'trackingUrl')) {
            $orderNoteText .= '<b>' . __('Sporing:', 'logistra-robots') . '</b>' . '</br>';
            $orderNoteText .= sprintf('<a href="%2$s" target="_blank">%1$s</a> ', __('Klikk for å spore pakken:', 'logistra-robots'), $shipment->cargonizerShipment->trackingUrl) . '</br>';
            $orderNoteText .= '</br>';
            if ($args['orderId'] !== null) {
                update_post_meta($args['orderId'], 'logistra-robots-tracking-url', $shipment->cargonizerShipment->trackingUrl);
            }
        }

        /* consignment-pdf */
        if (property_exists($shipment->cargonizerShipment, 'consignmentPdf')) {
            $orderNoteText .= '<b>' . __('Etikett:', 'logistra-robots') . '</b>' . '</br>';
            $orderNoteText .= sprintf('<a href="%2$s" target="_blank">%1$s</a> ', __('Klikk her for å laste ned:', 'logistra-robots'), $shipment->cargonizerShipment->consignmentPdf) . '</br>';
            $orderNoteText .= '</br>';
        }

        /* Log if we have sent this order before */
        if ($args['logSentBefore'] === true && $args['orderId'] !== null) {
            if (!update_post_meta($args['orderId'], 'logistra-robots-sent', 'yes')) {
                $orderNoteText .= '<b>Nb!</b>' . '</br>';
                $orderNoteText .= __('- Denne ordren har tidligere blitt sendt til Logistra Cargonizer.', 'logistra-robots') . '</br>';
            }
        }
        // Log who send the order
        $user = wp_get_current_user();
        if ($user) {
            $orderNoteText .= '<b>' . __('Sendt av:', 'logistra-robots') . '</b>' . '</br>';
            $orderNoteText .= sprintf('%2$s (%1$s)', $user->ID, $user->display_name) . '</br>';
            $orderNoteText .= '</br>';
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

        $logger = new WC_Logger();
        $context = ['source' => 'logistra-robots-send-order-from-shipping-method'];

        // All variables set her may be overriden later if args provided
        if ($args['shippingMethod'] !== null) {
            require_once plugin_dir_path(dirname(__FILE__)) .
                'includes/class-logistra-robots-options.php';
            $shipping_method_options = Logistra_Robots_Options::get_shipping_method_options($args['shippingMethod']);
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


            $logger->info("Ordre: " . $args['orderId'] . " tilsvarer fraktprodukt (for overkjørelse): " . $shipping_method_options["productIdentifier"], $context);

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
            $output["services"]  = (array) $shipping_method_options["services"];

            /* servicePartner */
            if ($args["orderId"] !== null && $shipping_method_options['carrier'] !== null && $shipping_method_options["productIdentifier"] !== null) {
                $output["pickuppoint"] = get_post_meta($args["orderId"], '_shipping_service_partner', true);
                $output["servicePartner"] = self::get_pickupoint_for_order($output["pickuppoint"], $shipping_method_options['carrier'], $args["orderId"], $shipping_method_options["productIdentifier"]);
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
        if ($args['consignee'] !== null && count($args['consignee']) !== 0) {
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
            $weight_unit = get_option('woocommerce_weight_unit');
            if ($weight_unit !== "kg") {
                $args['weight'] = wc_get_weight($weight, "kg", $weight_unit);
            }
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
            $output['carrierMessage'] = self::get_carrier_message_for_order($args["orderId"]);
        }

        /* Volume */
        if ($args["packages"] !== null) {
            if (count($args["packages"]) >= 1) {
                foreach ($args["packages"] as $key => $package) {
                    if (!empty($package->_attributes->length) && !empty($package->_attributes->height) && !empty($package->_attributes->width)) {
                        $dimensions = [
                            "length" => intval($package->_attributes->length),
                            "height" => intval($package->_attributes->height),
                            "width" => intval($package->_attributes->width),
                        ];
                        if (!empty($package->_attributes->volume)) {
                            array_merge($dimensions, [
                                "volume" => intval($package->_attributes->volume),
                            ]);
                        }
                        $dimension_result = self::get_dimensions($dimensions);
                        $output["packages"][$key]->_attributes->length = $dimension_result["length"];
                        $output["packages"][$key]->_attributes->height = $dimension_result["height"];
                        $output["packages"][$key]->_attributes->width = $dimension_result["width"];
                        if (isset($dimension_result["volume"])) {
                            $output["packages"][$key]->_attributes->volume = $dimension_result["volume"];
                        } else {
                            unset($output["packages"][$key]->_attributes->volume);
                        }
                    }
                }
            }
        } else if ($args['orderId']) {
            $output['dimensions'] = self::get_dimensions_from_order($args['orderId']);
        }

        /* returnAddress */
        if ($args['returnAddress'] === null) {
            $output['returnAddress'] = self::get_return_address();
        }

        /* 
        1. Overkjørings printer
        2. Bruker printer
        3. Fraktmetoden printer blir så valgt
        4. Deretter går den på default printer */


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
        } else if ($args['printerInterval'] !== null) {
            if ($args['printerInterval'] === "time") {
                throw new Exception("Cannot set printerInterval time without a printTime");
            }
            $output['printTime'] = self::get_print_time($args['printerInterval'], null);
        } else if (!array_key_exists("printTime", $output)) {
            $printerInterval = get_option('logistra-robots-printer-interval', null);
            $printTime = get_option('logistra-robots-printer-interval-time', null);
            $output['printTime'] = self::get_print_time($printerInterval, $printTime);
        }

        /* transferTime */
        if ($args['transferInterval'] !== null && $args['transferTime'] !== null) {
            $output['transferTime'] = self::get_transfer_time($args['transferInterval'], $args['transferTime'], $output['printTime']);
        } else if ($args['transferInterval'] !== null) {
            if ($args['transferInterval'] === "time") {
                throw new Exception("Cannot set transferInterval time without a transferTime");
            }
            $output['transferTime'] = self::get_transfer_time($args['transferInterval'], null, null);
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
            // TODO CONVERT TO OBJECT
            $transportAgreement = Logistra_Robots_Options::get_transport_agreement_for_shipping_method($output["transportProductIdentifier"]);
            $carrier = $transportAgreement->ta_carrier->identifier;
            // Maybe get from order
            if ($args["orderId"] !== null) {
                $order_pickuppoint = get_post_meta($args["orderId"], '_shipping_service_partner', true);
                // Not allready set, has order pickuoint and not planned on overrid
                if (!array_key_exists("servicePartner", $output) && !empty($order_pickuppoint) && $args["pickuppoint"] === null) {
                    $output["pickuppoint"] = get_post_meta($args["orderId"], '_shipping_service_partner', true);
                    $output["servicePartner"] = self::get_pickupoint_for_order($output["pickuppoint"], $carrier, $args["orderId"], $output['transportProductIdentifier']);
                }
            }
            // Override
            if ($args["pickuppoint"] !== null) {
                $output["pickuppoint"] = $args['pickuppoint'];
                $postcode_pickuppoint = $args['postcode'] ? $args['postcode'] : $output["consignee"]["postcode"];
                $country_pickuppoint =  $args['country'] ? $args['country'] : $output["consignee"]["country"];
                $output["servicePartner"] = self::get_pickupoint($args['pickuppoint'], $carrier,  $country_pickuppoint, $postcode_pickuppoint, $output['transportProductIdentifier']);
            }
            // fallback
            if ($transportAgreement->requires_service_partner && !array_key_exists("servicePartner", $output)) {
                $postcode_pickuppoint = $args['postcode'] ? $args['postcode'] : $output["consignee"]["postcode"];
                $country_pickuppoint =  $args['country'] ? $args['country'] : $output["consignee"]["country"];
                $output["servicePartner"] = self::get_pickupoint($args['pickuppoint'], $carrier, $country_pickuppoint, $postcode_pickuppoint, $output['transportProductIdentifier']);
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

        // Handle spesific delivery cases
        // dhl_express_worldwide_nondoc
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
            // FIX for diff PHP versions
            $export_code = is_array($export_settings["termsOfDelivery"]) ? $export_settings["termsOfDelivery"]["code"] : $export_settings["termsOfDelivery"]->code;
            if (array_key_exists("termsOfDelivery", $export_settings)) {
                $output["termsOfDelivery"] =  array(
                    'code' => apply_filters("logistra-robots-consignment-terms-of-delivery", $export_code),
                    'country' => $output["consignee"]["country"],
                    'postcode' => $output['consignee']['postcode'],
                    'city' => $output['consignee']['city'],
                    'amount' => $amounts['amount'],
                    'currency' => $amounts['currency'],
                    "customerNumber" => $export_settings["customerNumber"],
                );
                if (empty($output["termsOfDelivery"]["code"]) || $output["termsOfDelivery"]["code"] === null) {
                    throw new Exception('Ikke gyldig leveringsbetingelse kode. Leveranser med DHL Express Worldwide (nondoc) krever at leveringsbetingelser er satt opp.');
                }
            } else {
                if ($args['verification'] === "yes") {
                    throw new Exception('Leveranser med DHL Express Worldwide (nondoc) krever at leveringsbetingelser er satt opp.');
                }
            }
        }
        if ($output["transportProductIdentifier"] === "dhl_express_worldwide_nondoc") {
            if ($output["services"] !== null) {
                foreach ($output["services"] as $service) {
                    if (!is_array($service)) {
                        $service = (array) $service;
                    }
                    if ($service["identifier"] === "dhl_express_electronic_invoice") {
                        if (empty($args["orderId"])) {
                            throw new Exception('Leveranser med DHL Express Worldwide (nondoc) og dhl_express_electronic_invoice må genereres fra en ordre');
                        }
                        if (empty($args['shippingMethod'])) {
                            throw new Exception('Leveranser med DHL Express Worldwide (nondoc) og dhl_express_electronic_invoice må genereres fra en fraktmetode');
                        }
                        require_once plugin_dir_path(dirname(__FILE__)) .
                            'includes/class-logistra-robots-options.php';
                        $electronicInvoiceDHL = Logistra_Robots_Options::get_shipping_method_electronic_invoice_settings($args['shippingMethod']);
                        $electronicInvoiceDHLData = get_dhl_electronic_invoice_data($args["orderId"]);
                        $warningLabelsString = implode(", ", $electronicInvoiceDHLData["warnings"]);
                        $electronicInvoiceDHL["data"] = $electronicInvoiceDHLData["data"];
                        $electronicInvoiceDHL["otherRemarks"] = $warningLabelsString;
                        $electronicInvoiceDHL["freight_cost"] = $electronicInvoiceDHLData["freight_cost"];
                        $electronicInvoiceDHL["terms_of_payment"] = $electronicInvoiceDHLData["terms_of_payment"];
                        $electronicInvoiceDHL["type_of_invoice"] = $electronicInvoiceDHLData["type_of_invoice"];
                        if (!empty($warningLabelsString)) {
                            $output['transportDescription'] = $warningLabelsString;
                        }
                        $output["electronicInvoiceDHL"] = $electronicInvoiceDHL;
                        continue;
                    }
                }
            }
        }
        if ($output["services"] !== null) {
            foreach ($output["services"] as $service) {
                if (!is_array($service)) {
                    $service = (array) $service;
                }
                if ($output["services"] === "bring_priority") {
                    if ($args['shippingMethod'] === null) {
                        throw new Exception('Leveranser med tjensten prioritet må angis med prioritetsnivå');
                    }
                    require_once plugin_dir_path(dirname(__FILE__)) .
                        'includes/class-logistra-robots-options.php';
                    $priority_settings = Logistra_Robots_Options::get_shipping_method_priority_settings($args['shippingMethod']);
                    $service["user_values"] = $priority_settings["priority"];
                }
            }
        }

        // Make sure test variables are set correctly
        require_once plugin_dir_path(dirname(__FILE__)) .
            'includes/class-logistra-robots-utils.php';
        // TODO - ADD THIS BACK INN
        if (Logistra_Robots_Utils::is_test()) {
            $output['transferNow'] = false;
            $output['transferTime'] = strtotime('+59 year');
        }

        $logger->info("Ordre: " . $args['orderId'] . " tilsvarer fraktprodukt (etter overkjørelse): " . $output['transportProductIdentifier'], $context);
        $logger->info("===========================================", $context);
        // $json = self::create_json_consignment();
        return $output;
    }

    public static function create_json_consignment($args)
    {
        $args = wp_parse_args($args, [
            "packages" => null,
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
            "termsOfDelivery" => null,
            "electronicInvoiceDHL" => null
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
            // if (empty($args['printerDefault'])) {
            //     throw new Exception('Fant ingen printer definert for oppdraget. Standard printer kan defineres i Woocommerce -> Innstillinger -> Logistra');
            // }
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
                        "item" => array() // will be added to below
                    ),
                    "messages" => array(),
                    "references" => array(),
                ),
            ),
        ); // END consignments array

        if ($args['carrierMessage'] !== null) {
            $consignmentArray["consignment"][0]->messages["carrier"] = self::trim_customer_messages($args['carrierMessage']);
        }
        if ($args['consigneeMessage'] !== null) {
            $consignmentArray["consignment"][0]->messages["consignee"] = self::trim_customer_messages($args['consigneeMessage']);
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
        if ($args["packages"] !== null && count($args["packages"]) > 0) {
            foreach ($args["packages"] as $package) {
                array_push($consignmentArray["consignment"][0]->items["item"], $package);
            }
        } else {
            // default package
            array_push($consignmentArray["consignment"][0]->items["item"],  (object) array(
                "_attributes" => array(
                    "amount"      => 1,
                    "description" => substr($args['transportDescription'], 0, 200),
                    "type"        => "PK",
                    "weight"      => $args['weight'],
                ),
            ));
            if ($args['dimensions'] !== null) {
                $consignmentArray["consignment"][0]->items["item"][0]->_attributes = array_merge($consignmentArray["consignment"][0]->items["item"][0]->_attributes, $args['dimensions']);
            }
        }

        if ($args['returnAddress'] !== null) {
            $consignmentArray["consignment"][0]->parts["return_address"] = $args['returnAddress'];
        }
        // Services
        $serviceArray = array();
        foreach ($args['services'] as $service) {
            if (!is_array($service)) {
                $service = (array) $service;
            }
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
            // dhl_express_pickup
            if ($service['identifier'] === "dhl_express_pickup") {
                array_push($serviceArray, (object) array(
                    '_attributes' => array(
                        'id' => $service['identifier'],
                        'pickup_time' =>  $service['pickup_time'],
                        'pickup_location' =>  $service['pickup_location'],
                        'pickup_location_close_time' =>  $service['pickup_location_close_time'],
                        'pickup_instruction' =>  $service['pickup_instruction'],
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
        }
        $consignmentArray["consignment"][0]->services["service"] =  $serviceArray;

        // Handle spesific rules
        if ($consignmentArray["consignment"][0]->product === "dhl_domestic_express") {
            unset($consignmentArray["consignment"][0]->references["consignee"]);
        }

        //  dhl_express_worldwide_nondoc termsOfDelivery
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

        // dhl_express_worldwide_nondoc electronicInvoiceDHL
        if ($args["electronicInvoiceDHL"] !== null) {
            foreach ($consignmentArray["consignment"][0]->services["service"] as $service) {
                if ($service->_attributes["id"] === "dhl_express_electronic_invoice") {
                    $service->reason_for_export = $args["electronicInvoiceDHL"]['reasonForExport'];
                    $service->type_of_export = $args["electronicInvoiceDHL"]['typeOfExport'];
                    $service->other_remarks = $args["electronicInvoiceDHL"]['otherRemarks'];
                    $service->freight_cost = $args["electronicInvoiceDHL"]['freight_cost'];
                    $service->terms_of_payment = $args["electronicInvoiceDHL"]['terms_of_payment'];
                    $service->type_of_invoice = $args["electronicInvoiceDHL"]['type_of_invoice'];
                    $data_object = (object) array(
                        "items" =>  $args["electronicInvoiceDHL"]['data']
                    );
                    $service->data = json_encode($data_object);
                    break;
                }
            }
            // If user has added a freight label with Lithium, we need to add it as a service so its properly labeled.
            $lower_case_warning_labels = strtolower($args["electronicInvoiceDHL"]['otherRemarks']);
            $labels = array("lithium", "ion", "pi967ii");
            foreach ($labels as $label) {
                if (strpos($lower_case_warning_labels, $label)  !== false) {
                    array_push($consignmentArray["consignment"][0]->services["service"], (object) array(
                        '_attributes' => array(
                            'id' => "dhl_express_lithium_ion_pi967ii",
                        )
                    ));
                    break;
                }
            }
        }

        return apply_filters('logistra-robots-consignment', $consignmentArray);
    }

    public static function create_json_goods_letter($args)
    {
        $args = wp_parse_args($args, [
            "booking_request" => false,
            "printTime" => strToTime(current_time('mysql')),
            "printerDefault" => get_option('logistra-robots-printer-default', null),
            "transferNow" => true,
            "transferTime" => strToTime(current_time('mysql')),
        ]);
        if (empty($args['transportAgreementId'])) {
            throw new Exception('Fant ingen transport avtale id for Varebrev split');
        }
        if (empty($args['printerDefault'])) {
            throw new Exception('Ingen standard skriver å skrive ut Varebrev på.');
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
                    ),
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
                    'product' => "varebrev_split",
                    "transfer" => true,
                    'booking_request' => $args["booking_request"] === "yes",
                    "parts"      => array(
                        "consignee" => array(
                            "freight_payer"     => true,
                            "customer-number" => 3552692,
                            "number"  => 0,
                            "name" => "Varebrev splittes Alfaset 105",
                            "address1"     => "Alfaset 3. Industrivei 25",
                            "postcode"    => "0668",
                            "city"   => "Oslo",
                            "country"    => "NO",
                        ),
                    ),
                    "items"      => array(
                        "item" => array(
                            (object) array(
                                "_attributes" => array(
                                    "amount"      => 1,
                                    "type"        => "package",
                                    "weight"      => 5,
                                ),
                            )
                        ) // will be added to below
                    ),
                ),
            )
        );
        return apply_filters('logistra-robots-consignment-goods-letter', $consignmentArray);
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
            $logger = new WC_Logger();
            $context = ['source' => 'logistra-robots-send-order-from-shipping-method'];
            $logger->info("Ordre: " . $args['orderId'] . " tilsvarer fraktmetode " . $shipping_method->get_method_title() . " (" . $shipping_method->get_method_id()  . ":" . $shipping_method->get_instance_id() . ")", $context);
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
        $address1 = esc_html(!empty($order->get_shipping_address_1()) ? $order->get_shipping_address_1() : $order->get_billing_address_1());
        return array(
            "name"     => apply_filters('logistra_robots_parts_cosignee_name', self::get_name_for_order($orderId)),
            "address1" => apply_filters('logistra_robots_parts_cosignee_address1', $address1, $orderId),
            "country"  => apply_filters('logistra_robots_parts_cosignee_country', $country, $orderId),
            "postcode" => !empty($order->get_shipping_postcode()) ? $order->get_shipping_postcode() : $order->get_billing_postcode(),
            "city"     => !empty($order->get_shipping_city()) ? $order->get_shipping_city() : $order->get_billing_city(),
            "phone"    => apply_filters('logistra_robots_parts_cosignee_phone', $order->get_billing_phone(), $orderId),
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

    private static function get_pickupoint_for_order($selected_pickuppoint, $carrier, $orderId, $product)
    {
        $order = wc_get_order($orderId);
        $country = !empty($order->get_shipping_country()) ? $order->get_shipping_country() : $order->get_billing_country();
        $postcode = !empty($order->get_shipping_postcode()) ? $order->get_shipping_postcode() : $order->get_billing_postcode();
        return self::get_pickupoint($selected_pickuppoint, $carrier, apply_filters('logistra_robots_parts_cosignee_country', "NO", $orderId, $country), $postcode, $product);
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

    private static function get_pickupoint($selected_pickuppoint, $carrier, $country, $postcode, $product)
    {
        $country = empty($country) ? apply_filters('logistra_robots_default_pickuppoint_country', "NO") : $country;
        require_once plugin_dir_path(dirname(__FILE__)) .
            'includes/class-logistra-robots-cargonizer.php';
        // TODO
        $servicePartnersObject = Logistra_Robots_Cargonizer::get_service_partners(
            $country,
            $postcode,
            $carrier,
            $product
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
        $nowLocal = self::toLocalTime(strtotime(current_time('mysql')));
        switch ($printerInterval) {
            case 'time':
                $printTimeDate = self::toLocalTime(strtotime($printTimeString));
                $printTimeInFuture = $printTimeDate - $nowLocal > 0 ? true : false;
                if ($printTimeInFuture) {
                    $printTime = $printTimeDate;
                } else {
                    $printTime = strtotime(' +1day', $printTimeDate);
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
        return $printTime;/* + $diffUTC, */
    }

    private static function get_transfer_time($transferInterval, $transferTimeString, $printTime)
    {
        $nowLocal = self::toLocalTime(strtotime(current_time('mysql')));
        switch ($transferInterval) {
            case 'time':
                $transferTimeDate = self::toLocalTime(strtotime($transferTimeString));
                $transferTimeAfterPrintTime = $transferTimeDate - $printTime > 0 ? true : false;
                if ($transferTimeAfterPrintTime) {
                    $transferTime = $transferTimeDate;
                } else {
                    $transferTime = strtotime(' +1day', $transferTimeDate);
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
        return $transferTime;
    }
    private static function toLocalTime($local)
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
            if (get_option('logistra-robots-calculate-dimensions') !== "yes") {
                unset($values["length"]);
                unset($values["width"]);
                unset($values["height"]);
            }
            if (get_option('logistra-robots-calculate-volume') !== "yes") {
                unset($values["volume"]);
            }
            // TODO Box / package volume calculator
            // $values["box_volume"] = $max_dimensions["length"] * $max_dimensions["width"] * $max_dimensions["height"];
            return self::get_dimensions($values);
        }
    }

    private static function get_dimensions($args)
    {
        $dimenson_unit = get_option('woocommerce_dimension_unit');
        if ($args['length'] && $args['height'] && $args['width']) {
            if (empty($args['volume'] && get_option('logistra-robots-calculate-volume') === "yes")) {
                $args['volume'] = $args['length'] * $args['height'] * $args['width'];
            }
            // ensures we have cm
            if ($dimenson_unit !== "cm") {
                $args["length"] = wc_get_dimension($args["length"], "cm", $dimenson_unit);
                $args["height"] = wc_get_dimension($args["height"], "cm", $dimenson_unit);
                $args["width"] = wc_get_dimension($args["width"], "cm", $dimenson_unit);
            }

            $args["length"] = strval($args["length"]);
            $args["height"] = strval($args["height"]);
            $args["width"] = strval($args["width"]);
        }
        if ($args["volume"]) {
            if (get_option('logistra-robots-calculate-volume') === "yes") {
                // Logistra volume must be dm3 so we need to convert it
                if ($dimenson_unit !== "cm") {
                    $args["volume"] = wc_get_dimension($args['volume'], "cm", $dimenson_unit);
                }
                $args["volume"] = $args["volume"] * 0.001;
                $args["volume"] = $args["volume"] > 0 ? round($args["volume"], 3, PHP_ROUND_HALF_DOWN) : 0;
                $args["volume"] = strval($args["volume"]);
            } else {
                unset($args["volume"]);
            }
        }
        return $args;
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
                    $_product = $order->get_product_from_item($item); // TODO 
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

    private static function trim_customer_messages($message)
    {
        return trim(preg_replace('/[\x00-\x1F\x80-\xFF]/', '', mb_convert_encoding($message, "UTF-8")));
    }
}
