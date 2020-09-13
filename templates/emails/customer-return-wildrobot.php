<?php

/**
 * Cancelled Order sent to Customer.
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * @hooked WC_Emails::email_header() Output the email header
 */
do_action('woocommerce_email_header', $email_heading, $email); ?>

<p><?php printf(__('Du har bestilt retur på ordre #%d.', 'logistra-robots'), $order->get_order_number()); ?></p>
<p><?php printf(__('Fraktmetode: <b>%s </b>.', 'logistra-robots'), $return_method); ?></p>
<p><?php printf(__('Returettiketten vil du motta i egen epost fra noreply@cargonizer.no', 'logistra-robots'), $return_method); ?></p>

<table>
    <tr class="">
        <th class="td" scope="col" style="color: #636363; border: 1px solid #e5e5e5; vertical-align: middle; padding: 12px; text-align: left; font-family: 'Helvetica Neue', Helvetica, Roboto, Arial, sans-serif; word-wrap:break-word;">Vare</th>
        <th class="td" scope="col" style="color: #636363; border: 1px solid #e5e5e5; vertical-align: middle; padding: 12px; text-align: left; font-family: 'Helvetica Neue', Helvetica, Roboto, Arial, sans-serif; word-wrap:break-word;">Returner antall</th>
        <th class="td" scope="col" style="color: #636363; border: 1px solid #e5e5e5; vertical-align: middle; padding: 12px; text-align: left; font-family: 'Helvetica Neue', Helvetica, Roboto, Arial, sans-serif; word-wrap:break-word;">Årsak</th>
        <th class="td" scope="col" style="color: #636363; border: 1px solid #e5e5e5; vertical-align: middle; padding: 12px; text-align: left; font-family: 'Helvetica Neue', Helvetica, Roboto, Arial, sans-serif; word-wrap:break-word;">Melding</th>
    </tr>

    <?php
    foreach ($return_products as $_return_product) :

    ?>
        <tr class="">
            <td class="td" style="text-align: left; vertical-align: middle; font-family: 'Helvetica Neue', Helvetica, Roboto, Arial, sans-serif; word-wrap:break-word;">
                <?php echo wp_kses_post($_return_product['name']); ?>
            </td>
            <td class="td" style="text-align: left; vertical-align: middle; font-family: 'Helvetica Neue', Helvetica, Roboto, Arial, sans-serif; word-wrap:break-word;">
                <?php echo wp_kses_post($_return_product['quantity']); ?>
            </td>
            <td class="td" style="text-align: left; vertical-align: middle; font-family: 'Helvetica Neue', Helvetica, Roboto, Arial, sans-serif; word-wrap:break-word;">
                <?php echo wp_kses_post($_return_product['reason']); ?>
            </td>
            <td class="td" style="text-align: left; vertical-align: middle; font-family: 'Helvetica Neue', Helvetica, Roboto, Arial, sans-serif; word-wrap:break-word;">
                <?php echo wp_kses_post($_return_product['message']); ?>
            </td>
        </tr>

    <?php endforeach; ?>

</table>

</br></br>

<?php if ($additional_content) {
    echo wp_kses_post(wpautop(wptexturize($additional_content)));
} ?>

</br></br>

<?php foreach ($trackingLinks as $trackingURL) : ?>
    <p><?php printf(__('Sporing: <a href="%s" target="_blank">Klikk her</a> (ikke tilgjengelig før pakken er innlevert og registrert av transportør).', 'logistra-robots'), $trackingURL); ?></p>
<?php endforeach; ?>
</br></br>

<?php
// do_action('woocommerce_email_order_details', $order, $sent_to_admin, $plain_text, $email);

/**
 * @hooked WC_Emails::email_footer() Output the email footer
 */
do_action('woocommerce_email_footer', $email);
