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
class Logistra_Robots_Order
{

    public $order;
    public $error = false;
    public $messages = array();

    public function __construct($orderId)
    {
        $this->order = wc_get_order($orderId);
        // DO i need this
        require_once plugin_dir_path(dirname(__FILE__)) . 'includes/class-logistra-robots-helpers.php';
    }

    public function handle_created_consignments($consignment)
    {
        $orderNoteText = "";

        if ($consignment === null) {
            $this->error = true;
            $nullErrorMEssage = __('Mottok tom respons ved opprettelse av forsendelse. Mangler sannsynligvis kobling til WildRobot server.', 'logistra-robots');
            $orderNoteText .= $nullErrorMEssage . '</br>';
            array_push($this->messages, $nullErrorMEssage);
            return false;
        }

        if ($consignment->error) {
            $this->error = true;
            $orderNoteText .= __('Det oppsto en feil ved sending av denne ordren til Logistra.', 'logistra-robots') . '</br>';
            if (is_string($consignment->message)) {
                array_push($this->messages, $consignment->message);
                $orderNoteText .= $consignment->message . '</br>';
            } else {
                foreach ($consignment->message as $error) {
                    array_push($this->messages, $error);
                    $orderNoteText .= $error . '</br>';
                }
            }
            /* Add text to order notes */
            $this->order->add_order_note($orderNoteText);
            return false;
        }

        /* Log order created */
        if (property_exists($consignment, 'id') && property_exists($consignment, 'number')) {
            $consignmentConfirmationText = sprintf(__('Forsendelse opprettet. ' . '</br></br>' . ' Sendingsnummer: %s.', 'logistra-robots') . '</br></br>', $consignment->{'number'});
            $orderNoteText .= $consignmentConfirmationText;
            array_push($this->messages, sprintf(__("Transport %s opprettet"), $consignment->{'number'}));
        }

        /* Cost estimate */
        if (property_exists($consignment, 'cost-estimate-gross') &&  $consignment->{'cost-estimate-gross'} != 0) {
            $costEstimateText = sprintf(__('Estimert fraktkostnad:', 'logistra-robots') . '</br>' . __('Kr. %s eks. mva.', 'logistra-robots') . '</br></br>', $consignment->{'cost-estimate-gross'});
            $orderNoteText .= $costEstimateText;
            array_push($this->messages, sprintf(__("Estimert fraktkostnad: %s"), $consignment->{'cost-estimate-gross'}));
        }

        /* tracking-url */
        if (property_exists($consignment, 'tracking-url')) {
            $trackingUrlText   = sprintf('%1$s <a href="%2$s" target="_blank">%2$s</a> ', __('Sporingslink:', 'logistra-robots'), $consignment->{'tracking-url'});
            $orderNoteText .= $trackingUrlText . '</br></br>';
            if (!update_post_meta($this->order->id, 'logistra-robots-tracking-url', $consignment->{'tracking-url'})) {
                // Nothing needed to do if this is set again.
            }
        }

        /* consignment-pdf */
        if (property_exists($consignment, 'consignment-pdf')) {
            $notePdfUrl = sprintf('%1$s <a href="%2$s" target="_blank">%2$s</a> ', __('Etikett:', 'logistra-robots'), $consignment->{'consignment-pdf'});
            $orderNoteText .= $notePdfUrl . '</br></br>';
        }

        /* Log if we have sent this order before */
        if (!update_post_meta($this->order->id, 'logistra-robots-sent', 'yes')) {
            $orderNoteText .= __('Denne ordren har tidligere blitt sendt til Logistra Cargonizer.', 'logistra-robots') . '</br></br>';
        }

        /* Should we complete the order */
        if ((get_option('logistra-robots-setting-complete-order') == 'yes') ? true : false) {
            $status = 'completed';
            // Check if this order status exist
            if (wc_is_order_status('wc-completed')) {
                $this->order->update_status('completed');
                $orderNoteText .= __('Ordren ble fullført ved transportopprettelse.', 'logistra-robots') . '</br></br>';
            }
        }

        /* Add text to order notes */
        $this->order->add_order_note($orderNoteText);
    }

    public function order_to_consignments($productId = null, $transportAgreementId = null)
    {
        $consignments = array();

        if (get_option('logistra-robots-consignment-description-product-names', null) === "yes") {
            $all_products = $this->order->get_items();
            $name_array = array();
            foreach ($all_products as $key => $product) {
                array_push($name_array, $product->get_quantity() . "x" . $product->get_name() . ",");
            }
            array_push($name_array, sprintf(__('. Fra %s', 'logistra-robots'), get_bloginfo("name")));
            $transport_description = join(" ", $name_array);
        } else {
            $transport_description = sprintf(__('%s products fra %s', 'logistra-robots'), count($this->order->get_items()), get_bloginfo("name"));
        }



        // Start determining what Transport agreement to use
        foreach ($this->order->get_shipping_methods() as $shp) {
            $shippingMethodValues = Logistra_Robots_Helpers::get_shipping_method_values($shp);
            $autoTransfer = ($shippingMethodValues['selectedTransferTime'] === null) && (get_option('logistra-robots-selected-transfer-method', null) === "now") ? true : false;

            // build consigment array https://logistra.no/api-documentation/12-developers/16-api-consignments.html
            $consignments = array(
                "consignment" => array(
                    (object) array(
                        '_attributes' => array(
                            'transport_agreement' => $transportAgreementId != null ? $transportAgreementId : $shippingMethodValues["transportAgreementId"],
                            'print' => false,
                            'estimate' => true // todo: implement freight cost calculation
                        ),
                        // If no spesific transfer is set and we want to transfer consignments right away we use this 
                        'transfer' => $autoTransfer,
                        'values' => array(
                            'value' => array(
                                // Here we need to pass in multiple value elements. We can do it this way and backend will parse it correctly.
                                (object) array(
                                    '_attributes' => array(
                                        'name' => 'ordre_id',
                                        'value' => $this->order->id,
                                    )
                                ),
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
                                )
                            ),
                        ),
                        'product' => $productId != null ? $productId : $shippingMethodValues["productId"],
                        "parts"      => array(
                            "consignee" => array(
                                "number"   => apply_filters('logistra_robots_parts_cosignee_number', (string) $this->order->data['customer_id'], $this->order),
                                "name"     => apply_filters('logistra_robots_parts_cosignee_name', esc_html($this->get_name_of_order($this->order->get_formatted_shipping_full_name())), $this->order),
                                "address1" => esc_html($this->order->shipping_address_1),
                                "country"  => esc_html($this->order->shipping_country),
                                "postcode" => esc_html($this->order->shipping_postcode),
                                "city"     => esc_html($this->order->shipping_city),
                                "phone"    => esc_html($this->order->billing_phone),
                                "mobile"   => esc_html($this->order->billing_phone),
                                "email"    => esc_html($this->order->billing_email),
                                "contact-person"    => esc_html($this->order->get_formatted_shipping_full_name()),
                                "address2"    => esc_html($this->order->shipping_address_2),
                            ),
                            // "return_address" => array(
                            //     "name"   => apply_filters('logistra_robots_parts_cosignee_number', (string) $this->order->data['customer_id'], $this->order),
                            //     "address1"     => apply_filters('logistra_robots_parts_cosignee_name', esc_html($this->get_name_of_order($this->order->get_formatted_shipping_full_name())), $this->order),
                            //     "address2" => esc_html($this->order->shipping_address_1),
                            //     "postcode"  => esc_html($this->order->shipping_country),
                            //     "city" => esc_html($this->order->shipping_postcode),
                            //     "country"     => esc_html($this->order->shipping_city),
                            // ),
                        ),
                        "items"      => array(
                            array(
                                "item" => array(
                                    "_attributes" => array(
                                        "amount"      => "1", // todo: possiblity to create more labels https://logistra.no/api-documentation/12-developers/16-api-consignments.html
                                        "description" => isset($transport_description) ? esc_html($transport_description) : '',
                                        "type"        => "PK",
                                        "weight"      => $this->calculate_shipping_weight(), // todo: implement static volume
                                    ),
                                )
                            ),
                        ),
                        "references" => array(
                            "consignor" => $this->order->id,
                            "consignee" => "Ordre nr: " . $this->order->id,
                        ),
                        "messages"   => array(
                            "carrier"   => esc_html($this->order->customer_note),
                            "consignee" => 'Avsender: ' . esc_html(get_bloginfo("name")) . ', Mottaker: ' . esc_html($this->order->get_formatted_shipping_full_name()),
                        ),
                    ),
                ),
            ); // END consignments array

            /* Start adding required */


            // Check if there are any required services on the transport agreement

            // Add printing

            // Calculate local time
            $nowLocal = strToTime(current_time('mysql'));
            $nowUTC = strToTime('now UTC');
            $diffUTC = $nowUTC - $nowLocal;

            // Shipping method spesfic option on printer that overrides
            $hasSpesificPrinter = ($shippingMethodValues['printer'] !== null && $shippingMethodValues['printer'] !== "");
            $printer = $hasSpesificPrinter ? $shippingMethodValues['printer'] : get_option('logistra-robots-printer-default', null);
            // Shipping methods spsefic options that override
            $hasSpesificPrintTime = ($shippingMethodValues['selectedPrintTime'] !== null && $shippingMethodValues['selectedPrintTime'] !== "");
            $printerInterval = $hasSpesificPrintTime ? 'time' : get_option('logistra-robots-printer-interval', null);
            switch ($printerInterval) {
                case 'time':
                    // Either use shipping method spefic or options spesific time   
                    if ($shippingMethodValues['selectedPrintTime'] !== null && $shippingMethodValues['selectedPrintTime'] !== "") {
                        $printTimeString = $shippingMethodValues['selectedPrintTime'];
                    } else {
                        $printTimeString = get_option('logistra-robots-printer-interval-time', null);
                    }
                    $printTimeDate = strtotime($printTimeString);
                    $future = $nowLocal - $printTimeDate ? false : true;
                    if (!$future) {
                        $printTime = strtotime(' +1day', $printTimeDate);
                    } else {
                        $printTime = $printTimeDate;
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
            $consignments["print"] = array(
                'printerDefault' => $printer,
                'printTime' => $printTime + $diffUTC,
            );


            /* Handle transfer settings for order */
            $hasSpesificTransferInterval = $shippingMethodValues['selectedTransferTime'] !== null && $shippingMethodValues['selectedTransferTime'] !== "";
            $transferInterval = $hasSpesificTransferInterval ? 'time' : get_option('logistra-robots-selected-transfer-method', null);
            switch ($transferInterval) {
                case 'time':
                    // Either use shipping method spefic or options spesific time   
                    if ($shippingMethodValues['selectedTransferTime'] !== null && $shippingMethodValues['selectedTransferTime'] !== "") {
                        $transferTimeString = $shippingMethodValues['selectedTransferTime'];
                    } else {
                        $transferTimeString = get_option('logistra-robots-selected-transfer-time', null);
                    }
                    $transferTimeDate = strtotime($transferTimeString);
                    $future = $nowLocal - $transferTimeDate ? false : true;
                    if (!$future) {
                        $transferTime = strtotime(' +1day', $transferTimeDate);
                    } else {
                        $transferTime = $transferTimeDate;
                    }
                    break;
                case 'manual':
                    $transferTime = strtotime('+59 year');
                    break;
                case 'none':
                    $transferTime = strtotime('+59 year');
                    break;
                default:
                    $transferTime = $nowLocal;
                    break;
            }
            // Transfer time must be UTC 
            $consignments["transfer"] = array(
                'transferTime' => $transferTime + $diffUTC,
                'auto' => $autoTransfer,
            );


            // Go through every added services and add them to the consignment.
            $consignments["consignment"][0]->services["service"] = array();
            foreach ($shippingMethodValues["services"] as $key => $serviceName) {
                if ($serviceName != "") {
                    // Skip our own added services by checking the the transport agreeement has this service
                    if (property_exists($shippingMethodValues["transportAgreement"]->services, $serviceName)) {
                        array_push($consignments["consignment"][0]->services["service"], (object) array(
                            '_attributes' => array(
                                'id' => $shippingMethodValues["transportAgreement"]->services->$serviceName->identifier,
                            )
                        ));
                    }
                }
            }

            // service partners
            $selected_pickUpPoint = get_post_meta($this->order->id, '_shipping_service_partner', true);
            $servicePartner = Logistra_Robots_Helpers::get_spesific_or_closest_pickuppoint($shp, $this->order->shipping_country, $this->order->shipping_postcode, $selected_pickUpPoint);
            if ($servicePartner) {
                $consignments["consignment"][0]->parts["service_partner"] = array(
                    "number" => $servicePartner["number"],
                    "name" => $servicePartner["name"],
                    "address1" =>  array_key_exists('address1', $servicePartner) ? $servicePartner["address1"] : "",
                    "postcode" => $servicePartner["postcode"],
                    "city" => $servicePartner["city"],
                    "country" => $servicePartner["country"],
                );
            }
        }; // END foreach ($this->order->get_shipping_methods() as $shp) {


        return $consignments;
    }

    public function get_name_of_order($name)
    {
        // Should we add company information
        if (get_option('logistra-robots-add-org-name-to-order') == 'yes') {
            $org_name_from_order = $this->order->shipping_company ? $this->order->shipping_company : $this->order->billing_company;
            if ($org_name_from_order) {
                // removed Name
                $name = $org_name_from_order; /* . " v/" . $name; */
            } else {
                // try to get it from the user
                $org_name_from_customer = (get_user_meta($this->order->data['customer_id'], 'shipping_company', true))
                    ? get_user_meta($this->order->data['customer_id'], 'shipping_company', true)
                    : get_user_meta($this->order->data['customer_id'], 'billing_company', true);
                if ($org_name_from_customer) {
                    $name = $org_name_from_customer; /*  . " v/" . $name; */
                }
            }
            return $name;
        }
        return $name;
    }

    public function get_closest_pickuppoint($shp, $country, $postcode)
    {
        $shipping = Logistra_Robots_Helpers::get_method_and_instance_from_shipping_method($shp);
        $servicePartnersObject = Logistra_Robots_Backend::get_service_partners(
            $country,
            $postcode,
            Logistra_Robots_Helpers::get_carrier_for_shipment_method(
                $shipping['method_id'],
                $shipping['instance_id']
            )
        );
        return $servicePartnersObject->servicePartners[0];
    }

    public function calculate_shipping_weight()
    {
        $weight    = 0;
        if (sizeof($this->order->get_items(), false) > 0) {
            foreach ($this->order->get_items() as $item) {
                if ($item['product_id'] > 0) {
                    $_product = $this->order->get_product_from_item($item);
                    if (!is_object($_product)) continue; // skip virtual products
                    if (!$_product->is_virtual()) {
                        $product_weight = $_product->get_weight();

                        if ($product_weight) {
                            $weight += $_product->get_weight() * $item['qty'];
                        }
                    }
                }
            }
        }
        if ($weight > 0) $weight = $weight; // todo: implement weight packaging
        return apply_filters('logistra_robots_set_order_weight', round($weight, 3, PHP_ROUND_HALF_DOWN), $this->order->id);
    }

    public function calculate_shipping_volume()
    {
        if (sizeof($this->order->get_items(), false) > 0) {
            $volume = 0;
            foreach ($this->order->get_items() as $item) {
                $_product = $this->order->get_product_from_item($item);
                if (!is_object($_product)) continue; // Skip bugged products
                if (!$_product->is_virtual()) {
                    if ($_product->get_length() && $_product->get_width() && $_product->get_height()) {
                        $length = intval($_product->get_length());
                        $width = intval($_product->get_width());
                        $height = intval($_product->get_height());
                        $product_volume = $length * $width * $height * $item['qty'];
                        if ((intval($product_volume)) > 0) {
                            $volume = $volume + $product_volume;
                        }
                    }
                }
            }
        }
        return apply_filters('logistra_robots_set_order_volume', round($volume, 0, PHP_ROUND_HALF_DOWN), $this->order->id);
    }
}
