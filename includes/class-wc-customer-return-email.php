<?php

if (!defined('ABSPATH')) exit; // Exit if accessed directly

/**
 * A custom Email class
 *
 * @since 0.1
 * @extends \WC_Email
 */
class WC_Customer_Return_Email extends WC_Email
{
    /**
     * Email method title.
     *
     * @var string
     */
    public $return_method;

    /**
     * Email method title.
     *
     * @var array
     */
    public $return_products;
    public $trackingLinks;
    public $labelLinks;

    public function __construct()
    {

        // set ID, this simply needs to be a unique name
        $this->id = 'wc_customer_return_wildrobot';

        // this is the title in WooCommerce Email settings
        $this->title       = __('Kunde retur epost', 'logistra-robots');

        // this is the description in WooCommerce email settings
        $this->description = __('Kunde retur epost sendes når kunden selv bestiller det ifra nettbutikken.', 'logistra-robots');

        // these are the default heading and subject lines that can be overridden using the settings
        $this->heading = __('Retur informasjon', 'logistra-robots');
        $this->subject = __('Din retur informasjon', 'logistra-robots');

        // these define the locations of the templates that this email should use, we'll just use the new order template since this email is similar
        $this->template_html  = 'emails/customer-return-wildrobot.php';
        // $this->template_plain = 'emails/plain/customer-return-wildrobot.php';
        $this->template_base  =  plugin_dir_path(dirname(__FILE__)) . 'templates/';

        // Call parent constructor to load any other defaults not explicity defined here
        parent::__construct();
    }


    public function trigger($args)
    {
        $args = wp_parse_args($args, array(
            "orderId" => 0,
            "return_method" => "",
            "return_products" => array(),
            "trackingLinks" => array(),
        ));
        $order_id = $args['orderId'];
        $this->return_method = $args['return_method'];
        $this->return_products = $args['return_products'];
        $this->trackingLinks = $args['trackingLinks'];


        // bail if no order ID is present
        if (!$order_id)
            return;

        // setup order object
        $this->object = new WC_Order($order_id);

        // bail if shipping method is not expedited
        $customer_return_status = get_post_meta($order_id, 'logistra-robots-customer-return-status', true);
        if ($customer_return_status !== "created")
            return;

        if (version_compare('3.0.0', WC()->version, '>')) {
            $order_email = $this->object->billing_email;
        } else {
            $order_email = $this->object->get_billing_email();
        }

        $this->recipient = $order_email;
        if (!$this->recipient)
            $this->recipient = get_option('admin_email');

        if (!$this->is_enabled() || !$this->get_recipient())
            return;

        // woohoo, send the email!
        $this->send($this->get_recipient(), $this->get_subject(), $this->get_content(), $this->get_headers(), $this->get_attachments());
    }

    public function get_content_html()
    {
        return wc_get_template_html($this->template_html, array(
            'order'         => $this->object,
            'email_heading' => $this->get_heading(),
            'sent_to_admin' => false,
            'plain_text'    => false,
            'email'         => $this,
            'return_method'   => $this->return_method,
            'return_products'   => $this->return_products,
            'trackingLinks'   => $this->trackingLinks,
            'additional_content'   => $this->get_additional_content(),
        ), '', $this->template_base);
    }

    /**
     * Get content plain.
     *
     * @return string
     */
    // public function get_content_plain()
    // {
    //     return wc_get_template_html($this->template_plain, array(
    //         'order'         => $this->object,
    //         'email_heading' => $this->get_heading(),
    //         'sent_to_admin' => false,
    //         'plain_text'    => true,
    //         'email'         => $this,
    //         'return_info'   => $this->return_method,
    //         'return_products'   => $this->return_products,
    //     ), '', $this->template_base);
    // }
} // end \WC_Expedited_Order_Email class
