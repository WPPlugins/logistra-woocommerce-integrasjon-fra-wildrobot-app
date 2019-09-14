<?php

/**
 * Fired during plugin activation
 *
 * @link       https://wildrobot.app/logistra
 * @since      1.0.0
 *
 * @package    Logistra_Robots
 * @subpackage Logistra_Robots/includes
 */

/**
 * Fired during plugin activation.
 *
 * This class defines all code necessary to run during the plugin's activation.
 *
 * @since      1.0.0
 * @package    Logistra_Robots
 * @subpackage Logistra_Robots/includes
 * @author     Robertosnap <robertosnap+spam@pm.me>
 */
class Logistra_Robots_Helpers
{

    public $order;
    public $error = false;
    public $messages = array();

    public static function init()
    {
        require_once plugin_dir_path(dirname(__FILE__)) . 'includes/class-logistra-robots-backend.php';
        require_once plugin_dir_path(dirname(__FILE__)) . 'includes/class-logistra-robots-cargonizer.php';
    }

    public static function get_shipping_method_values($shp)
    {
        $shipping  = self::get_method_and_instance_from_shipping_method($shp);

        $shippingMethodValues = array(
            'product' =>  self::get_transport_product_for_shipping_method($shipping['method_id'], $shipping['instance_id']),
            'productId' =>  self::get_transport_product_id_for_shipping_method($shipping['method_id'], $shipping['instance_id']),
            'transportAgreementId' =>  self::get_transport_agreement_id_for_shipping_method($shipping['method_id'], $shipping['instance_id']),
            'services' =>  self::get_transport_services_for_shipping_method($shipping['method_id'], $shipping['instance_id']),
            'carrier' => self::get_carrier_for_shipment_method($shipping['method_id'], $shipping['instance_id']),
            'printer' => self::get_printer_selected_for_shipping_method($shipping['method_id'], $shipping['instance_id']),
            'selectedPrintTime' => self::get_print_time_for_shipping_method($shipping['method_id'], $shipping['instance_id']),
            'selectedTransferTime' => self::get_transfer_time_for_shipping_method($shipping['method_id'], $shipping['instance_id']),
        );

        $shippingMethodValues['transportAgreement'] = self::get_transport_agreement_for_shipping_method($shippingMethodValues['product']);

        return $shippingMethodValues;
    }

    public static function get_method_and_instance_from_shipping_method($shp)
    {
        // if $shp is of type shipping method instance
        if ($shp instanceof WC_Order_Item_Shipping) {
            $method_id = $shp->get_method_id();
            $instance_id = $shp->get_instance_id();
        } else {
            $shp_strings = explode(':', $shp);
            $method_id = $shp_strings[0];
            $instance_id = $shp_strings[1];
        }
        return array(
            'method_id' => $method_id,
            'instance_id' => $instance_id,
        );
    }


    public static function get_pickuppoints($shp, $country, $postcode)
    {
        $shipping = Logistra_Robots_Helpers::get_method_and_instance_from_shipping_method($shp);
        $servicePartnersObject = Logistra_Robots_Cargonizer::get_service_partners(
            $country,
            $postcode,
            self::get_carrier_for_shipment_method(
                $shipping['method_id'],
                $shipping['instance_id']
            )
        );
        return $servicePartnersObject["servicePartners"];
    }

    public static function get_spesific_or_closest_pickuppoint($shp, $country, $postcode, $number)
    {
        $servicePartners = self::get_pickuppoints($shp, $country, $postcode);
        $bestMatch = $servicePartners[0];
        foreach ($servicePartners as $key => $servicePartner) {
            if (intval($number) == intval($servicePartner['number'])) {
                $bestMatch = $servicePartner;
            }
        }
        return $bestMatch;
    }

    public static function get_closest_pickuppoint($shp, $country, $postcode)
    {
        return self::get_pickuppoints($shp, $country, $postcode)[0];
    }

    public static function get_transport_agreement_for_shipping_method($transportProduct)
    {
        $transport_agreements = json_decode(json_decode("\"" . get_option('logistra-robots-transport-agreements', json_encode(new stdClass())) . "\""));
        $currentTransportAgreement = $transport_agreements->$transportProduct;
        return $currentTransportAgreement;
    }

    public static function get_carrier_for_shipment_method($shipping_method_id, $shipping_method_instance_id)
    {
        $transportProduct = self::get_transport_product_for_shipping_method($shipping_method_id, $shipping_method_instance_id);
        $pos = strpos($transportProduct, '_');
        $carrier  = substr($transportProduct, 0, $pos);
        return $carrier;
    }

    public static function get_transport_agreement_id_for_shipping_method($shipping_method_id, $shipping_method_instance_id)
    {
        $option = get_option('logistra-robots-shipping-relation-transport-agreement-' . $shipping_method_id . ':' . $shipping_method_instance_id, null);
        return $option;
    }

    public static function get_transport_product_id_for_shipping_method($shipping_method_id, $shipping_method_instance_id)
    {
        $option = get_option('logistra-robots-shipping-relation-product-id-' . $shipping_method_id . ':' . $shipping_method_instance_id, null);
        return $option;
    }

    public static function get_transport_product_for_shipping_method($shipping_method_id, $shipping_method_instance_id)
    {
        $option = get_option('logistra-robots-shipping-relation-' . $shipping_method_id . ':' . $shipping_method_instance_id, null);
        return $option;
    }

    public static function get_transport_services_for_shipping_method($shipping_method_id, $shipping_method_instance_id)
    {
        $option = get_option('logistra-robots-shipping-relation-services-' . $shipping_method_id . ':' . $shipping_method_instance_id, null);
        return explode(',', $option);
    }

    public static function get_printer_selected_for_shipping_method($shipping_method_id, $shipping_method_instance_id)
    {
        $option = get_option('logistra-robots-shipping-relation-selected-printer-' . $shipping_method_id . ':' . $shipping_method_instance_id, null);
        return $option;
    }

    public static function get_print_time_for_shipping_method($shipping_method_id, $shipping_method_instance_id)
    {
        $option = get_option('logistra-robots-shipping-relation-selected-print-time-' . $shipping_method_id . ':' . $shipping_method_instance_id, null);
        return $option;
    }

    public static function get_transfer_time_for_shipping_method($shipping_method_id, $shipping_method_instance_id)
    {
        $option = get_option('logistra-robots-shipping-relation-selected-transfer-time-' . $shipping_method_id . ':' . $shipping_method_instance_id, null);
        return $option;
    }
}
Logistra_Robots_Helpers::init();
