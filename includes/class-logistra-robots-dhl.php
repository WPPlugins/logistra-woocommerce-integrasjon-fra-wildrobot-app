<?php
if (!defined('ABSPATH')) {
    exit;
}

// Add custom fields to product shipping tab
add_action('woocommerce_product_options_shipping', 'logistra_robots_add_shipping_option_commodity_code');
// Save the custom fields values as meta data
add_action('woocommerce_process_product_meta', 'logistra_robots_save_shipping_option_commodity_code');

function logistra_robots_add_shipping_option_commodity_code()
{
    global $post, $product;

    echo '</div><div class="options_group">';

    woocommerce_wp_text_input(array(
        'id'          => '_logistra_robots_product_commodity_code',
        'label'       => __('Varekode', 'woocommerce'),
        'placeholder' => 'F.eks. 39.24.1002',
        'desc_tip'    => 'true',
        'description' => __('Ofte refertert til som tolltariffer, se mer her: https://tolltariffen.toll.no/tolltariff', 'woocommerce'),
        'value'       => get_post_meta($post->ID, '_logistra_robots_product_commodity_code', true),
    ));

    woocommerce_wp_text_input(array(
        'id'          => '_logistra_robots_product_freight_description',
        'label'       => __('Product fraktbeskrivelse', 'woocommerce'),
        'placeholder' => "Produkt beskrivelse for frakt",
        'desc_tip'    => 'true',
        'description' => __('Om ikke settes vil den hente beskrivelsen fra Woocommerce produktet.', 'woocommerce'),
        'value'       => get_post_meta($post->ID, '_logistra_robots_product_freight_description', true),
    ));

    woocommerce_form_field("_logistra_robots_product_country_of_origin", [
        'type'          => 'country',
        // 'label_class' => 'form-field shipping_class_field',
        'class'         => array('form-field', 'shipping_class_field'),
        'label'         => __('Opprinnelsesland truncate', 'logistra-robots'),
        'required'    => false,
        'default'       => get_post_meta($post->ID, '_logistra_robots_product_country_of_origin', true),
    ]);

    woocommerce_wp_text_input(array(
        'id'          => '_logistra_robots_product_freight_warning_label',
        'label'       => __('Etikette informasjon', 'woocommerce'),
        'placeholder' => '',
        'desc_tip'    => 'true',
        'description' => __('Om du trenger at det kommer med spesifikk informasjon på etiketten når dette produktet legges til så skriv det her.', 'woocommerce'),
        'value'       => get_post_meta($post->ID, '_logistra_robots_product_freight_warning_label', true),
    ));

    echo '</div><div class="options_group">';
}

function logistra_robots_save_shipping_option_commodity_code($post_id)
{


    $_logistra_robots_product_commodity_code = $_POST['_logistra_robots_product_commodity_code'];
    if (isset($_logistra_robots_product_commodity_code))
        update_post_meta($post_id, '_logistra_robots_product_commodity_code', esc_attr($_logistra_robots_product_commodity_code));

    $_logistra_robots_product_freight_description = $_POST['_logistra_robots_product_freight_description'];
    if (isset($_logistra_robots_product_freight_description))
        update_post_meta($post_id, '_logistra_robots_product_freight_description', esc_attr($_logistra_robots_product_freight_description));

    $_logistra_robots_product_country_of_origin = $_POST['_logistra_robots_product_country_of_origin'];
    if (isset($_logistra_robots_product_country_of_origin))
        update_post_meta($post_id, '_logistra_robots_product_country_of_origin', esc_attr($_logistra_robots_product_country_of_origin));

    $_logistra_robots_product_freight_warning_label = $_POST['_logistra_robots_product_freight_warning_label'];
    if (isset($_logistra_robots_product_freight_warning_label))
        update_post_meta($post_id, '_logistra_robots_product_freight_warning_label', esc_attr($_logistra_robots_product_freight_warning_label));
}


function get_dhl_electronic_invoice_data($orderId)
{
    $order = wc_get_order($orderId);

    $items = $order->get_items();

    $weight_unit = get_option('woocommerce_weight_unit');

    $data = [];
    $errors = [];
    $warnings = [];
    foreach ($items as $key => $item) {
        $product = $item->get_product();
        $productId = $product->get_id();
        $productName = $product->get_name();
        $productIdentifier = $productName . "(" . $productId . ")";
        $commodity_code = get_post_meta($productId, '_logistra_robots_product_commodity_code', true);
        if (empty($commodity_code)) {
            array_push($errors, $productIdentifier . " mangler varekode");
        }
        $country_of_origin = get_post_meta($productId, '_logistra_robots_product_country_of_origin', true);
        if (empty($country_of_origin)) {
            array_push($errors, $productIdentifier . " mangler opprinnelsesland");
        }
        $freight_description = get_post_meta($productId, '_logistra_robots_product_freight_description', true);
        $freight_warning_label = get_post_meta($productId, '_logistra_robots_product_freight_warning_label', true);
        if (!empty($freight_warning_label)) {
            array_push($warnings, $freight_warning_label);
        }
        // TODO Add warning label to desc
        $quantity = $item['qty'];
        $unit_value = $item->get_subtotal();
        $weight =  $product->get_weight() * $item['qty'];
        if (empty($weight)) {
            array_push($errors, $productIdentifier . " mangler vekt");
        } else {
            if ($weight_unit !== "kg") {
                $weight = wc_get_weight($weight, "kg", $weight_unit);
            }
        }
        $product_description_for_export = empty($freight_description) ? $product->get_description()  : $freight_description;
        if (empty($product_description_for_export)) {
            array_push($errors, $productIdentifier . " mangler varebeskrivelse");
        }
        array_push($data, [
            "description" => apply_filters("logistra_robots_dhl_electronic_invoice_description", $product_description_for_export, $orderId, $productId),
            "commodity_code" => apply_filters("logistra_robots_dhl_electronic_invoice_commodity_code", $commodity_code, $orderId, $productId),
            "quantity" => apply_filters("logistra_robots_dhl_electronic_invoice_quantity", $quantity, $orderId, $productId),
            "unit_value" => apply_filters("logistra_robots_dhl_electronic_invoice_unit_value", $unit_value, $orderId, $productId),
            "sub_total_value" => apply_filters("logistra_robots_dhl_electronic_invoice_sub_total_value", ($unit_value * $quantity), $orderId, $productId),
            "net_weight" => apply_filters("logistra_robots_dhl_electronic_invoice_net_weight", $weight, $orderId, $productId),
            "gross_weight" => apply_filters("logistra_robots_dhl_electronic_invoice_gross_weight", $weight, $orderId, $productId),
            "country_of_origin" => apply_filters("logistra_robots_dhl_electronic_invoice_country_of_origin", $country_of_origin, $orderId, $productId),
        ]);
    }
    if (!empty($errors)) {
        throw new Exception("DHL Elektronisk faktura krever følgende innstillinger på produktet som skal leveres: " . implode(", ", $errors));
    }
    return [
        "data" => $data,
        "warnings" => $warnings
    ];
}
