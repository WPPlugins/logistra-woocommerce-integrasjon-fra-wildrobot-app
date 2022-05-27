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
        'label'       => __('Varekode', 'logistra-robots'),
        'placeholder' => 'F.eks. 39.24.1002',
        'desc_tip'    => 'true',
        'description' => __('Ofte refertert til som tolltariffer, se mer her: https://tolltariffen.toll.no/tolltariff', 'logistra-robots'),
        'value'       => get_post_meta($post->ID, '_logistra_robots_product_commodity_code', true),
    ));

    woocommerce_wp_text_input(array(
        'id'          => '_logistra_robots_product_freight_description',
        'label'       => __('Fraktbeskrivelse', 'logistra-robots'),
        'placeholder' => "Produkt beskrivelse for frakt",
        'desc_tip'    => 'true',
        'description' => __('Om ikke settes vil den hente beskrivelsen fra Woocommerce produktet.', 'logistra-robots'),
        'value'       => get_post_meta($post->ID, '_logistra_robots_product_freight_description', true),
    ));

    woocommerce_wp_select([
        'id'          => '_logistra_robots_product_country_of_origin',
        'label'         => __('Opprinnelsesland', 'logistra-robots'),
        'placeholder' => "Velg land",
        'desc_tip'    => 'true',
        'description' => __('Sett opprinnelsesland for produktet for elektronisk faktura informasjon.', 'logistra-robots'),
        'options' => WC()->countries->get_countries(),
        'value'       => get_post_meta($post->ID, '_logistra_robots_product_country_of_origin', true),
    ]);

    $tags = get_option("logistra-robots-warning-label-tags", null);
    if ($tags === null) {
        echo '<p class=" form-field _logistra_robots_product_country_of_origin_field">
		<label for="_logistra_robots_product_freight_warning_label_no_found">Etikette informasjon</label>
            <span>Ingen etiketter funnet, vennligst opprett en nedenfor</span>
			</p>';
        // echo '<p>Ingen etiketter funnet, vennligst opprett en nedenfor</p>';
    } else {
        logistra_robots_woocommerce_wp_select_multiple(
            array(
                'id' => '_logistra_robots_product_freight_warning_label',
                'name' => '_logistra_robots_product_freight_warning_label[]',
                'class' => 'logistra-robots-warning-label-tags',
                'label' => __('Etikette informasjon', 'woocommerce'),
                'description' => __('Velg flere etiketter ved å holde inne CTRL (Windows/Linux) / Command (MacOS). Lag ny etikette nedenfor.', 'logistra-robots'),
                // "default" => get_post_meta($post->ID, '_logistra_robots_product_freight_warning_label', true),
                'options' => get_option("logistra-robots-warning-label-tags", []),
            )
        );
    }

    woocommerce_wp_text_input(array(
        'id'          => '_logistra_robots_product_freight_warning_label_new',
        'label'       => __('Lag ny etikette', 'logistra-robots'),
        'placeholder' => '',
        'desc_tip'    => 'true',
        'description' => __('Finner du ingen eller ikke en passende tag i listen ovenfor, kan du lage en ny en her. Den vil automatisk bli lagt til som nåværende tag og andre kan begynne å bruke den også.', 'logistra-robots'),
    ));

    echo '</div><div class="options_group">';
}

function logistra_robots_woocommerce_wp_select_multiple($field)
{
    global $thepostid, $post, $woocommerce;
    $atest2 = get_post_meta($thepostid, $field['id'], true);
    $atest1 = $field["options"];

    $thepostid              = empty($thepostid) ? $post->ID : $thepostid;
    $field['class']         = isset($field['class']) ? $field['class'] : 'select short';
    $field['wrapper_class'] = isset($field['wrapper_class']) ? $field['wrapper_class'] : '';
    $field['name']          = isset($field['name']) ? $field['name'] : $field['id'];
    $field['value']         = isset($field['value']) ? $field['value'] : (get_post_meta($thepostid, $field['id'], true) ? get_post_meta($thepostid, $field['id'], true) : array());

    echo '<p class="form-field ' . esc_attr($field['id']) . '_field ' . esc_attr($field['wrapper_class']) . '"><label for="' . esc_attr($field['id']) . '">' . wp_kses_post($field['label']) . '</label><select id="' . esc_attr($field['id']) . '" name="' . esc_attr($field['name']) . '" class="' . esc_attr($field['class']) . '" multiple="multiple">';

    foreach ($field['options'] as $key => $value) {

        echo '<option value="' . esc_attr($key) . '" ' . (in_array($key, $field['value']) ? 'selected="selected"' : '') . '>' . esc_html($value) . '</option>';
    }

    echo '</select> ';

    if (!empty($field['description'])) {

        if (isset($field['desc_tip']) && false !== $field['desc_tip']) {
            echo '<img class="help_tip" data-tip="' . esc_attr($field['description']) . '" src="' . esc_url(WC()->plugin_url()) . '/assets/images/help.png" height="16" width="16" />';
        } else {
            echo '<span class="description">' . wp_kses_post($field['description']) . '</span>';
        }
    }
    echo '</p>';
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


    $_logistra_robots_product_freight_warning_label_new = $_POST['_logistra_robots_product_freight_warning_label_new'];
    if (isset($_logistra_robots_product_freight_warning_label_new) && !empty($_logistra_robots_product_freight_warning_label_new)) {
        $tags = get_option("logistra-robots-warning-label-tags", []);
        array_push($tags, $_logistra_robots_product_freight_warning_label_new);
        update_option("logistra-robots-warning-label-tags", $tags);
    }

    $_logistra_robots_product_freight_warning_label = isset($_POST['_logistra_robots_product_freight_warning_label']) ? (array) $_POST['_logistra_robots_product_freight_warning_label'] : array();
    if (isset($_logistra_robots_product_freight_warning_label)) {
        $_logistra_robots_product_freight_warning_label = array_map('esc_attr', $_logistra_robots_product_freight_warning_label);
        update_post_meta($post_id, '_logistra_robots_product_freight_warning_label', $_logistra_robots_product_freight_warning_label);
    }
}


function get_dhl_electronic_invoice_data($orderId)
{
    $order = wc_get_order($orderId);

    $items = $order->get_items();

    $weight_unit = get_option('woocommerce_weight_unit');
    $warning_label_tags = get_option("logistra-robots-warning-label-tags", []);

    $data = [];
    $errors = [];
    $warnings = [];
    foreach ($items as $key => $item) {
        $product = $item->get_product();
        $type = $product->get_type();
        if ($type == "variation") {
            $productId = $product->get_parent_id();
        } else {
            $productId = $product->get_id();
        }
        $productName = $product->get_name();
        $productIdentifier = $productName . "(" . $productId . ")";

        // commodity_code
        $commodity_code = get_post_meta($productId, '_logistra_robots_product_commodity_code', true);
        if (empty($commodity_code)) {
            array_push($errors, $productIdentifier . " mangler varekode");
        }
        // country_of_origin
        $country_of_origin = get_post_meta($productId, '_logistra_robots_product_country_of_origin', true);
        if (empty($country_of_origin)) {
            array_push($errors, $productIdentifier . " mangler opprinnelsesland");
        }
        // freight_description
        $freight_description = get_post_meta($productId, '_logistra_robots_product_freight_description', true);
        if ($type == "variation") {
            $parentProduct = wc_get_product($productId);
            $original_parent_product_description = $parentProduct->get_short_description() ? $parentProduct->get_short_description() : $parentProduct->get_description();
            $product_description_for_export = empty($freight_description) ? $original_parent_product_description  : $freight_description;
            if (empty($product_description_for_export)) {
                array_push($errors, $productIdentifier . " mangler varebeskrivelse");
            }
        } else {
            $original_product_description = $product->get_short_description() ? $product->get_short_description() : $product->get_description();
            $product_description_for_export = empty($freight_description) ? $original_product_description  : $freight_description;
            if (empty($product_description_for_export)) {
                array_push($errors, $productIdentifier . " mangler varebeskrivelse");
            }
        }

        // freight_warning_label
        $freight_warning_label = get_post_meta($productId, '_logistra_robots_product_freight_warning_label', true);
        if (!empty($freight_warning_label)) {
            foreach ($freight_warning_label as $key => $value) {
                $index = intval($value);
                if (isset($warning_label_tags[$index]) && !empty($warning_label_tags[$index])) {
                    array_push($warnings, $warning_label_tags[$index]);
                }
            }
        }
        $quantity = $item['qty'];
        $unit_value = intval($item->get_subtotal()) / intval($item['qty']);
        $weight =  $product->get_weight() * $item['qty'];
        if (empty($weight)) {
            array_push($errors, $productIdentifier . " mangler vekt");
        } else {
            if ($weight_unit !== "kg") {
                $weight = wc_get_weight($weight, "kg", $weight_unit);
            }
        }

        $trimmed_product_description = trim(preg_replace('/ +/', ' ', preg_replace('/[^A-Za-z0-9 ]/', ' ', urldecode(html_entity_decode(strip_tags($product_description_for_export))))));
        array_push($data, [
            "description" => apply_filters("logistra_robots_dhl_electronic_invoice_description", $trimmed_product_description, $orderId, $productId),
            "commodity_code" => apply_filters("logistra_robots_dhl_electronic_invoice_commodity_code", $commodity_code, $orderId, $productId),
            "quantity" => apply_filters("logistra_robots_dhl_electronic_invoice_quantity", $quantity, $orderId, $productId),
            "unit_value" => apply_filters("logistra_robots_dhl_electronic_invoice_unit_value", $unit_value, $orderId, $productId),
            "sub_total_value" => apply_filters("logistra_robots_dhl_electronic_invoice_sub_total_value", ($unit_value * $quantity), $orderId, $productId),
            "net_weight" => apply_filters("logistra_robots_dhl_electronic_invoice_net_weight", $weight, $orderId, $productId),
            "gross_weight" => apply_filters("logistra_robots_dhl_electronic_invoice_gross_weight", $weight, $orderId, $productId),
            "country_of_origin" => apply_filters("logistra_robots_dhl_electronic_invoice_country_of_origin", $country_of_origin, $orderId, $productId),
        ]);
    }

    $freight_cost = apply_filters("logistra_robots_dhl_electronic_invoice_freight_cost", $order->get_shipping_total(), $orderId);
    $terms_of_payment = apply_filters("logistra_robots_dhl_electronic_invoice_terms_of_payment", $order->get_payment_method_title(), $orderId);
    $type_of_invoice = apply_filters("logistra_robots_dhl_electronic_invoice_type_of_invoice", "commercial", $orderId);

    if (!empty($errors)) {
        throw new Exception("DHL Elektronisk faktura krever følgende innstillinger på produktet som skal leveres: " . implode(", ", $errors));
    }
    return [
        "data" => $data,
        "warnings" => array_unique($warnings),
        "freight_cost" => $freight_cost,
        "terms_of_payment" => $terms_of_payment,
        "type_of_invoice" => $type_of_invoice,
    ];
}
