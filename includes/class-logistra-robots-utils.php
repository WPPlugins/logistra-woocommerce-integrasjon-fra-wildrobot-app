<?php

class Logistra_Robots_Utils
{

    public static function is_test()
    {
        $test_sites = apply_filters("logistra-robots-test-sites", array("192.168.99.100", "demo2.wildrobot.app", "localhost:8000" . "localhost:8002"));
        $current_site = get_permalink(wc_get_page_id('shop'));
        $is_test = false;
        foreach ($test_sites as $site) {
            if (is_numeric(strpos($current_site, $site))) {
                $is_test = true;
                break;
            }
        }
        return  $is_test;
    }

    public static function customer_can_create_return($orderId, $email)
    {
        $order = wc_get_order($orderId);
        if (!$order)
            return array(
                'error' => true,
                'messages' => array("Fant ikke ordre med nummer " . $orderId)
            );

        $email_match = strcasecmp($order->get_billing_email(),  strtolower($email)) == 0;
        if (!$email_match)
            return array(
                'error' => true,
                'messages' => array("Epost " . $email . " matchet ikke ordren.")
            );

        $order_status = $order->get_status();
        if ($order_status !== "completed")
            return array(
                'error' => true,
                'messages' => array(__('Ordre må være fullført', 'logistra-robots'))
            );

        $dateCompletedObj = $order->get_date_completed();
        $dateCompleted = strtotime($dateCompletedObj->date(DATE_ATOM));
        // TODO : Make paramtert of this var
        $returnDaysDeadline = get_option(
            'logistra-robots-setting-customer-return-days-deadline',
            14
        );
        $validBeforeDate = strtotime("+" . $returnDaysDeadline . " day", $dateCompleted);
        $nowLocal = strToTime(current_time('mysql'));
        if ($nowLocal > $validBeforeDate) {
            return array(
                'error' => true,
                'messages' => array(__('Over 14 dager siden denne ordren ble fullført.', 'logistra-robots'))
            );
        }

        return array(
            'error' => false,
            'messages' => array()
        );
    }

    public static function create_picklist_pdf($order_id)
    {
        $document = wcpdf_get_packing_slip($order_id, true);
        $pdf = $document->get_pdf();
        return $pdf;
    }

    public static function picklist_qr_code_url($order_id)
    {
        // https://developers.google.com/chart/infographics/docs/qr_codes
        $base_api_url = "http://chart.googleapis.com/chart";
        $qr_code_url = add_query_arg([
            "cht" => "qr",
            "chs" => "100x100",
            "chl" => self::picklist_fullfill_url($order_id),
            // "choe" => "Shift_JIS"
        ], $base_api_url);

        return $qr_code_url;
    }

    public static function picklist_fullfill_url($order_id)
    {
        // https://docs.wpovernight.com/category/woocommerce-pdf-invoices-packing-slips/
        $picklist_page = get_option('logistra-robots-picklist-page', null);
        $url = add_query_arg(array(
            "order_id" => $order_id
        ), get_page_link($picklist_page));
        // return str_replace("&", "%26", $url);
        return urlencode(str_replace("&", "%26", $url));
        // return urlencode($url);
    }

    public static function create_picklist_json($order_id, $consignment = null)
    {
        $url = self::picklist_fullfill_url($order_id);
        // TODO : Use page id from setting
        $order = wc_get_order($order_id);
        $country = !empty($order->get_shipping_country()) ? $order->get_shipping_country() : $order->get_billing_country();
        $picklist_data = array(
            "items" => [],
            "url" => $url,
            "shop_name" => get_bloginfo("name"),
            "printer" => null,
            "order_id" => $order_id,
            "order_number" => $order->get_order_number(),
            "name" => !empty($order->get_formatted_shipping_full_name()) ? $order->get_formatted_shipping_full_name() : $order->get_formatted_billing_full_name(),
            "address" => !empty($order->get_shipping_address_1()) ? $order->get_shipping_address_1() : $order->get_billing_address_1(),
            "postcode" => !empty($order->get_shipping_postcode()) ? $order->get_shipping_postcode() : $order->get_billing_postcode(),
            "mobile"   => $order->get_billing_phone(),
            "email"    => $order->get_billing_email(),
            "country"  => apply_filters('logistra_robots_parts_cosignee_country', "NO", $order_id, $country),
            "order_number" => $order->get_order_number(),
            "showDescription" => get_option("logistra-robots-picklist-show-description") === "yes" ? true : false,
            "meta" => array(
                "weight" => null,
                "transferNow" => null,
                "transferTime" => null,
                "printerDefault" => null,
                "printTime" => null,
                "freightProduct" => null,
                "servicePartner" => null,
                "messageCarrier" => null,
                "messageConsignee" => null,
            )
        );
        $default_picklist_printer = get_option("logistra-robots-picklist-printer");
        if (empty($default_picklist_printer)) {
            if ($consignment == null) {
                throw new Exception(__('Ingen standard etiketteskriver for plukklister og bruker ikke informasjon fra fraktrelasjon. Gå igjennom innstillinger for plukklister. ', 'logistra-robots'));
            }
            $default_picklist_printer = $consignment["print"]["printerDefault"];
            $printers = json_decode(get_option('logistra-robots-printers', []));
            if (is_array($printers)) {
                foreach ($printers as $printer) {
                    if ($printer->id === "9999999") {
                        $default_picklist_printer = "Manuell printing";
                    }
                    if ($printer->id === $default_picklist_printer) {
                        $default_picklist_printer = $printer->name;
                    }
                }
            }
        }
        $picklist_data['printer'] = $default_picklist_printer;

        if ($consignment !== null && get_option("logistra-robots-picklist-freightinfo") === "yes") {
            $picklist_data['meta']['weight'] = $consignment["consignment"][0]->items[0]["item"]["_attributes"]["weight"];

            $picklist_data['meta']['transferNow'] = $consignment["transfer"]["auto"];
            $picklist_data['meta']['transferTime'] = $consignment["transfer"]["transferTime"];
            $picklist_data['meta']['printer'] = $consignment["print"]["printerDefault"];
            $picklist_data['meta']['printTime'] = $consignment["print"]["printTime"];
            $picklist_data['meta']['freightProduct'] = $consignment["consignment"][0]->product;
            if (array_key_exists("service_partner", $consignment["consignment"][0]->parts)) {
                $picklist_data['meta']['servicePartner'] = $consignment["consignment"][0]->parts["service_partner"]["name"];
            }
            if (array_key_exists("carrier", $consignment["consignment"][0]->messages)) {
                $picklist_data['meta']['messageCarrier'] = $consignment["consignment"][0]->messages["carrier"];
            }
            if (array_key_exists("consignee", $consignment["consignment"][0]->messages)) {
                $picklist_data['meta']['messageConsignee'] = $consignment["consignment"][0]->messages["consignee"];
            }
        }
        if (sizeof($order->get_items(), false) > 0) {
            foreach ($order->get_items() as $item) {
                if ($item['product_id'] > 0) {
                    $_product = $order->get_product_from_item($item);
                    if (!is_object($_product)) continue; // skip virtual products
                    if (!$_product->is_virtual()) {
                        $variations = [];
                        foreach ($item->get_formatted_meta_data('_', true) as $variationArray) {
                            array_push($variations, $variationArray);
                        }
                        $pick_item = [
                            "name" => $_product->get_name(),
                            "short_description" => $_product->get_short_description(),
                            "sku" => $_product->get_sku(),
                            "price" => $_product->get_price(),
                            "stock_status" => $_product->get_stock_status(),
                            "backorders" => $_product->get_backorders(),
                            "stock_quantity" => $_product->get_stock_quantity(),
                            "qty" => $item->get_quantity(),
                            "variations" => $variations
                        ];
                        array_push($picklist_data['items'], $pick_item);
                    }
                }
            }
        }
        return $picklist_data;
    }
}
