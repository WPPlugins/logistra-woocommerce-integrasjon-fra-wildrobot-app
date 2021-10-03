<?php

class Logistra_Robots_Options
{

    public static function get_shipping_method_options($shipping_method)
    {
        $shipping  = self::get_method_and_instance_from_shipping_method($shipping_method);

        $shippingMethodValues = array(
            'productIdentifier' =>  self::get_transport_product_indetifier_for_shipping_method($shipping['method_id'], $shipping['instance_id']),
            'productCarrier' =>  self::get_transport_product_carrier_for_shipping_method($shipping['method_id'], $shipping['instance_id']),
            'transportAgreementId' =>  self::get_transport_agreement_id_for_shipping_method($shipping['method_id'], $shipping['instance_id']),
            'services' =>  self::get_transport_services_for_shipping_method($shipping['method_id'], $shipping['instance_id']),
            'carrier' => self::get_carrier_for_shipment_method($shipping['method_id'], $shipping['instance_id']),
            'printer' => self::get_printer_selected_for_shipping_method($shipping['method_id'], $shipping['instance_id']),
            'selectedPrintTime' => self::get_print_time_for_shipping_method($shipping['method_id'], $shipping['instance_id']),
            'selectedTransferTime' => self::get_transfer_time_for_shipping_method($shipping['method_id'], $shipping['instance_id']),
            'returnLabel' => get_option("logistra-robots-shipping-relation-return-label-" . $shipping['method_id'] . ':' . $shipping['instance_id'], null)
        );

        $shippingMethodValues['transportAgreement'] = self::get_transport_agreement_for_shipping_method($shippingMethodValues['productIdentifier']);

        return $shippingMethodValues;
    }

    public static function get_shipping_method_return_label($shipping_method)
    {
        $shipping  = self::get_method_and_instance_from_shipping_method($shipping_method);
        $shippingMethodValues = array(
            'weight' =>  get_option("logistra-robots-shipping-relation-return-label-weight-" . $shipping['method_id'] . ':' . $shipping['instance_id'], null),
            'transportProductIdentifier' =>  get_option('logistra-robots-shipping-relation-return-label-transport-product-' . $shipping['method_id'] . ':' . $shipping['instance_id'], null),
            'transportAgreementId' =>  get_option("logistra-robots-shipping-relation-return-label-transport-agreement-" . $shipping['method_id'] . ':' . $shipping['instance_id'], null),
            'services' => get_option("logistra-robots-shipping-relation-return-label-services-" . $shipping['method_id'] . ':' . $shipping['instance_id'], null),
            'printerDefault' => get_option("logistra-robots-shipping-relation-return-label-printer-default-" . $shipping['method_id'] . ':' . $shipping['instance_id'], null),
        );
        return $shippingMethodValues;
    }

    public static function get_shipping_method_export_settings($shipping_method)
    {
        $shipping  = self::get_method_and_instance_from_shipping_method($shipping_method);
        $shippingMethodValues = array(
            'termsOfDelivery' =>  get_option("logistra-robots-shipping-relation-export-setings-terms-of-delivery-" . $shipping['method_id'] . ':' . $shipping['instance_id'], null),
            'customerNumber' =>  get_option("logistra-robots-shipping-relation-export-setings-customer-number-" . $shipping['method_id'] . ':' . $shipping['instance_id'], null),
        );
        return $shippingMethodValues;
    }

    public static function get_shipping_method_priority_settings($shipping_method)
    {
        $shipping  = self::get_method_and_instance_from_shipping_method($shipping_method);
        $shippingMethodValues = array(
            'priority' =>  get_option("logistra-robots-shipping-relation-priority-" . $shipping['method_id'] . ':' . $shipping['instance_id'], null),
        );
        return $shippingMethodValues;
    }

    public static function get_shipping_method_electronic_invoice_settings($shipping_method)
    {
        $shipping  = self::get_method_and_instance_from_shipping_method($shipping_method);
        return [
            'reasonForExport' =>  get_option("logistra-robots-shipping-relation-dhl-eletronic-invoice-settings-reason-for-export-" . $shipping['method_id'] . ':' . $shipping['instance_id'], null),
            'typeOfExport' =>  get_option("logistra-robots-shipping-relation-dhl-eletronic-invoice-settings-type-of-export-" . $shipping['method_id'] . ':' . $shipping['instance_id'], null),
        ];
    }

    public static function get_method_and_instance_from_shipping_method($shipping_method)
    {
        // if $shipping_method is of type shipping method instance
        if ($shipping_method instanceof WC_Order_Item_Shipping) {
            $method_id = $shipping_method->get_method_id();
            if (get_option('logistra-robots-use-table-rate-integration') == "yes" && $method_id === "table_rate") {
                $instance_id = $shipping_method->get_instance_id() . "#" . $shipping_method->get_method_title();
            } else {
                $instance_id = $shipping_method->get_instance_id();
            }
        } else {
            $shipping_method_strings = explode(':', $shipping_method);
            $method_id = $shipping_method_strings[0];
            $instance_id = $shipping_method_strings[1];
        }
        return array(
            'method_id' => $method_id,
            'instance_id' => $instance_id,
        );
    }

    public static function get_transport_agreement_for_shipping_method($transportProduct)
    {
        // TODO Må sannsyngvvis kovertere dette til object $transport_agreement["identifier"]
        $transport_agreements = get_option('logistra-robots-transport-agreements', []);
        $currentTransportAgreement = null;
        foreach ($transport_agreements as $transport_agreement) {
            if ($transportProduct === $transport_agreement->identifier) {
                $currentTransportAgreement = $transport_agreement;
                break;
            }
        }
        if (!empty($currentTransportAgreement) && !property_exists($currentTransportAgreement, 'services')) {
            $currentTransportAgreement->services = array("service" => array());
        }
        return $currentTransportAgreement;
    }


    public static function get_carrier_for_shipment_method($shipping_method_id, $shipping_method_instance_id)
    {
        return self::get_transport_product_carrier_for_shipping_method($shipping_method_id, $shipping_method_instance_id);
    }

    public static function get_transport_agreement_id_for_shipping_method($shipping_method_id, $shipping_method_instance_id)
    {
        $option = get_option('logistra-robots-shipping-relation-transport-agreement-' . $shipping_method_id . ':' . $shipping_method_instance_id, null);
        return $option === "" ? null : $option;
    }

    public static function get_transport_product_id_for_shipping_method($shipping_method_id, $shipping_method_instance_id)
    {
        $option = get_option('logistra-robots-shipping-relation-product-id-' . $shipping_method_id . ':' . $shipping_method_instance_id, null);
        return $option === "" ? null : $option;
    }
    public static function get_transport_product_indetifier_for_shipping_method($shipping_method_id, $shipping_method_instance_id)
    {
        $option = get_option('logistra-robots-shipping-relation-identifier' . $shipping_method_id . ':' . $shipping_method_instance_id, null);
        return $option;
    }

    public static function get_transport_product_carrier_for_shipping_method($shipping_method_id, $shipping_method_instance_id)
    {
        $option = get_option('logistra-robots-shipping-relation-carrier' . $shipping_method_id . ':' . $shipping_method_instance_id, null);
        return $option;
    }

    public static function get_transport_services_for_shipping_method($shipping_method_id, $shipping_method_instance_id)
    {
        $option = get_option('logistra-robots-shipping-relation-services-' . $shipping_method_id . ':' . $shipping_method_instance_id, null);
        // REVIEW - Can one do this, performance and useage
        foreach ($option as $key => $value) {
            $option[$key] = is_array($value) ? $value : (array) $value;
        }
        return $option;
    }

    public static function get_printer_selected_for_shipping_method($shipping_method_id, $shipping_method_instance_id)
    {
        $option = get_option('logistra-robots-shipping-relation-selected-printer-' . $shipping_method_id . ':' . $shipping_method_instance_id, null);
        return $option === "" ? null : $option;
    }

    public static function get_print_time_for_shipping_method($shipping_method_id, $shipping_method_instance_id)
    {
        $option = get_option('logistra-robots-shipping-relation-selected-print-time-' . $shipping_method_id . ':' . $shipping_method_instance_id, null);
        return $option === "" ? null : $option;
    }

    public static function get_transfer_time_for_shipping_method($shipping_method_id, $shipping_method_instance_id)
    {
        $option = get_option('logistra-robots-shipping-relation-selected-transfer-time-' . $shipping_method_id . ':' . $shipping_method_instance_id, null);
        return $option === "" ? null : $option;
    }

    public static function clear_options_all()
    {
        delete_option('logistra-robots-senderid');
        delete_option('logistra-robots-senders');
        delete_option('logistra-robots-sender-name');
        delete_option('logistra-robots-printer-default');
        delete_option('logistra-robots-transport-agreements');
        self::clear_options_shipping_method_relations();
    }

    public static function clear_options_shipping_method_relations()
    {
        // Clear all options for shipping methods
        if (wc_shipping_enabled()) {
            // New version of woocommerce shipping methods
            $shpping_zones = new WC_Shipping_Zones;
            $zones = $shpping_zones::get_zones();
            if (!empty($zones)) {
                foreach ($zones as $zone) {
                    foreach ($zone['shipping_methods'] as $shipping_method) {
                        if ($shipping_method->id === "table_rate") {
                            $rates = $shipping_method->get_shipping_rates();
                            foreach ($rates as $rate) {
                                if ($rate->rate_label == "") {
                                    break;
                                }
                                $instance_id = $shipping_method->instance_id . '#' . $rate->rate_label;
                                delete_option('logistra-robots-shipping-relation-dhl-eletronic-invoice-settings-reason-for-export-' . $shipping_method->id . ':' . $instance_id);
                                delete_option('logistra-robots-shipping-relation-dhl-eletronic-invoice-settings-type-of-export-' . $shipping_method->id . ':' . $instance_id);
                                delete_option('logistra-robots-shipping-relation-priority-' . $shipping_method->id . ':' . $instance_id);
                                delete_option('logistra-robots-shipping-relation-export-setings-terms-of-delivery-' . $shipping_method->id . ':' . $instance_id);
                                delete_option('logistra-robots-shipping-relation-export-setings-customer-number-' . $shipping_method->id . ':' . $instance_id);
                                delete_option('logistra-robots-shipping-relation-return-label-weight-' . $shipping_method->id . ':' . $instance_id);
                                delete_option('logistra-robots-shipping-relation-return-label-transport-product-' . $shipping_method->id . ':' . $instance_id);
                                delete_option('logistra-robots-shipping-relation-return-label-transport-agreement-' . $shipping_method->id . ':' . $instance_id);
                                delete_option('logistra-robots-shipping-relation-return-label-services-' . $shipping_method->id . ':' . $instance_id);
                                delete_option('logistra-robots-shipping-relation-return-label-printer-default-' . $shipping_method->id . ':' . $instance_id);

                                delete_option('logistra-robots-shipping-relation-identifier' . $shipping_method->id . ':' . $instance_id);
                                delete_option('logistra-robots-shipping-relation-' . $shipping_method->id . ':' . $instance_id);
                                delete_option('logistra-robots-shipping-relation-transport-agreement-' . $shipping_method->id . ':' . $instance_id);
                                delete_option('logistra-robots-shipping-relation-services-' . $shipping_method->id . ':' . $instance_id);
                                delete_option('logistra-robots-shipping-relation-selected-printer-' . $shipping_method->id . ':' . $instance_id);
                                delete_option('logistra-robots-shipping-relation-selected-print-time-' . $shipping_method->id . ':' . $instance_id);
                                delete_option('logistra-robots-shipping-relation-selected-transfer-time-' . $shipping_method->id . ':' . $instance_id);
                                delete_option('logistra-robots-shipping-relation-return-label-' . $shipping_method->id . ':' . $instance_id);
                            }
                            continue;
                        }
                        $instance_id = $shipping_method->instance_id;
                        delete_option('logistra-robots-shipping-relation-dhl-eletronic-invoice-settings-reason-for-export-' . $shipping_method->id . ':' . $instance_id);
                        delete_option('logistra-robots-shipping-relation-dhl-eletronic-invoice-settings-type-of-export-' . $shipping_method->id . ':' . $instance_id);
                        delete_option('logistra-robots-shipping-relation-priority-' . $shipping_method->id . ':' . $instance_id);
                        delete_option('logistra-robots-shipping-relation-export-setings-terms-of-delivery-' . $shipping_method->id . ':' . $instance_id);
                        delete_option('logistra-robots-shipping-relation-export-setings-customer-number-' . $shipping_method->id . ':' . $instance_id);
                        delete_option('logistra-robots-shipping-relation-return-label-weight-' . $shipping_method->id . ':' . $instance_id);
                        delete_option('logistra-robots-shipping-relation-return-label-transport-product-' . $shipping_method->id . ':' . $instance_id);
                        delete_option('logistra-robots-shipping-relation-return-label-transport-agreement-' . $shipping_method->id . ':' . $instance_id);
                        delete_option('logistra-robots-shipping-relation-return-label-services-' . $shipping_method->id . ':' . $instance_id);
                        delete_option('logistra-robots-shipping-relation-return-label-printer-default-' . $shipping_method->id . ':' . $instance_id);

                        delete_option('logistra-robots-shipping-relation-identifier' . $shipping_method->id . ':' . $instance_id);
                        delete_option('logistra-robots-shipping-relation-' . $shipping_method->id . ':' . $instance_id);
                        delete_option('logistra-robots-shipping-relation-transport-agreement-' . $shipping_method->id . ':' . $instance_id);
                        delete_option('logistra-robots-shipping-relation-services-' . $shipping_method->id . ':' . $instance_id);
                        delete_option('logistra-robots-shipping-relation-selected-printer-' . $shipping_method->id . ':' . $instance_id);
                        delete_option('logistra-robots-shipping-relation-selected-print-time-' . $shipping_method->id . ':' . $instance_id);
                        delete_option('logistra-robots-shipping-relation-selected-transfer-time-' . $shipping_method->id . ':' . $instance_id);
                        delete_option('logistra-robots-shipping-relation-return-label-' . $shipping_method->id . ':' . $instance_id);
                    }
                }
            }
        }
    }

    public static function get_shipping_method_and_zone($relation_identifier)
    {
        $shipping_methods = array();
        $shipping_methodping_zones = new WC_Shipping_Zones;
        $zones = $shipping_methodping_zones::get_zones();
        if (!empty($zones)) {
            foreach ($zones as $zone) {
                foreach ($zone['shipping_methods'] as $shipping_method) {
                    if ($shipping_method->id . ":" . strval($shipping_method->instance_id) ===  $relation_identifier) {
                        return array(
                            "shipping_method" => $shipping_method,
                            "zone_name" => $zone['zone_name']
                        );
                    }
                }
            }
        }
        return count($shipping_methods) > 0 ? $shipping_methods[0] : false;
    }

    public static function get_shipping_method_data($shipping_method, $zone_name)
    {
        $shippingMethodDTO = array();
        // Only table-rate
        if (get_option('logistra-robots-use-table-rate-integration') == "yes" && $shipping_method->id === "table_rate") {
            $rates = $shipping_method->get_shipping_rates();
            foreach ($rates as $rate) {
                if ($rate->rate_label == "") {
                    break;
                }
                $instance_id = $shipping_method->instance_id . '#' . $rate->rate_label;
                array_push($shippingMethodDTO, array(
                    'zone' => $zone_name,
                    'name' => $zone_name . ' - ' . $shipping_method->title . ' # ' . $rate->rate_label,
                    'id' => $shipping_method->id . ':' . $instance_id,
                    'rel' => get_option('logistra-robots-shipping-relation-identifier' . $shipping_method->id . ':' . $instance_id, null),
                    'transportAgreementId' => get_option('logistra-robots-shipping-relation-transport-agreement-' . $shipping_method->id . ':' . $instance_id, null),
                    'services' => get_option('logistra-robots-shipping-relation-services-' . $shipping_method->id . ':' . $instance_id, array()),
                    'printer' => get_option('logistra-robots-shipping-relation-selected-printer-' . $shipping_method->id . ':' . $instance_id, null),
                    'printTime' => get_option('logistra-robots-shipping-relation-selected-print-time-' . $shipping_method->id . ':' . $instance_id, null),
                    'transferTime' => get_option('logistra-robots-shipping-relation-selected-transfer-time-' . $shipping_method->id . ':' . $instance_id, null),
                    'returnLabel' => get_option('logistra-robots-shipping-relation-return-label-' . $shipping_method->id . ':' . $shipping_method->instance_id, null),
                ));
            }
        } else {
            array_push($shippingMethodDTO, array(
                'zone' => $zone_name,
                'name' => $zone_name . ' - ' . $shipping_method->title,
                'id' => $shipping_method->id . ':' . $shipping_method->instance_id,
                'rel' => get_option('logistra-robots-shipping-relation-identifier' . $shipping_method->id . ':' . $shipping_method->instance_id, null),
                'transportAgreementId' => get_option('logistra-robots-shipping-relation-transport-agreement-' . $shipping_method->id . ':' . $shipping_method->instance_id, null),
                'services' => get_option('logistra-robots-shipping-relation-services-' . $shipping_method->id . ':' . $shipping_method->instance_id, null),
                'printer' => get_option('logistra-robots-shipping-relation-selected-printer-' . $shipping_method->id . ':' . $shipping_method->instance_id, null),
                'printTime' => get_option('logistra-robots-shipping-relation-selected-print-time-' . $shipping_method->id . ':' . $shipping_method->instance_id, null),
                'transferTime' => get_option('logistra-robots-shipping-relation-selected-transfer-time-' . $shipping_method->id . ':' . $shipping_method->instance_id, null),
                'returnLabel' => get_option('logistra-robots-shipping-relation-return-label-' . $shipping_method->id . ':' . $shipping_method->instance_id, null),
            ));
        }
        return $shippingMethodDTO;
    }
    public static function get_shipping_method_data_without_shipping_method($zone_name, $title, $id, $instance_id)
    {
        $shippingMethodDTO = array();
        // Only table-rate

        array_push($shippingMethodDTO, array(
            'zone' => $zone_name,
            'name' => $zone_name . ' - ' . $title,
            'id' => $id . ':' . $instance_id,
            'rel' => get_option('logistra-robots-shipping-relation-identifier' . $id . ':' . $instance_id, null),
            'transportAgreementId' => get_option('logistra-robots-shipping-relation-transport-agreement-' . $id . ':' . $instance_id, null),
            'services' => get_option('logistra-robots-shipping-relation-services-' . $id . ':' . $instance_id, null),
            'printer' => get_option('logistra-robots-shipping-relation-selected-printer-' . $id . ':' . $instance_id, null),
            'printTime' => get_option('logistra-robots-shipping-relation-selected-print-time-' . $id . ':' . $instance_id, null),
            'transferTime' => get_option('logistra-robots-shipping-relation-selected-transfer-time-' . $id . ':' . $instance_id, null),
            'returnLabel' => get_option('logistra-robots-shipping-relation-return-label-' . $id . ':' . $instance_id, null),
        ));

        return $shippingMethodDTO;
    }
}
