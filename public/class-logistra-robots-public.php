<?php

/**
 * The public-facing functionality of the plugin.
 *
 * @link       https://wildrobot.app/logistra
 * @since      1.0.0
 *
 * @package    Logistra_Robots
 * @subpackage Logistra_Robots/public
 */

/**
 * The public-facing functionality of the plugin.
 *
 * Defines the plugin name, version, and two examples hooks for how to
 * enqueue the public-facing stylesheet and JavaScript.
 *
 * @package    Logistra_Robots
 * @subpackage Logistra_Robots/public
 * @author     Robertosnap <robertosnap+spam@pm.me>
 */
class Logistra_Robots_Public
{

	/**
	 * The ID of this plugin.
	 *
	 * @since    1.0.0
	 * @access   private
	 * @var      string    $plugin_name    The ID of this plugin.
	 */
	private $plugin_name;

	/**
	 * The version of this plugin.
	 *
	 * @since    1.0.0
	 * @access   private
	 * @var      string    $version    The current version of this plugin.
	 */
	private $version;

	/**
	 * Initialize the class and set its properties.
	 *
	 * @since    1.0.0
	 * @param      string    $plugin_name       The name of the plugin.
	 * @param      string    $version    The version of this plugin.
	 */
	public function __construct($plugin_name, $version)
	{

		$this->plugin_name = $plugin_name;
		$this->version = $version;

		$this->securityNounce = 'randomTextForLogistraIntegration';

		add_filter('woocommerce_checkout_fields', array($this, 'add_service_partner_picker_field'));

		// my-account
		// TODO : Create a good looking return order page on my account
		// add_action('init', array($this, 'my_account_new_endpoints'));
		// add_filter('the_title', array($this, 'my_account_endpoint_title'));
		// add_action('woocommerce_account_return-order_endpoint', array($this, 'return_order_endpoint_content'));
		// add_filter('woocommerce_account_menu_items', array($this, 'menu_items_add_return_order'), 19, 2);

		// Return page
		add_shortcode('wildrobot-return-order', array($this, 'add_return_order_app'));
		// add_shortcode('wildrobot-picklist', array($this, 'add_picklist_complete_order'));
		add_filter('the_content', array($this, 'add_picklist_to_page'));

		// Shipping calculator pickup point
		add_filter('woocommerce_locate_template', array($this, 'logistra_robots_locate_template'), 1, 3);
		add_filter('logistra_robots_service_partner_select',  array($this, "logistra_robots_cart_shipping_template_args"), 1, 2);
		add_action('woocommerce_checkout_order_processed', array($this, 'logistra_robots_woocommerce_checkout_process'), 10, 3);
	}

	function logistra_robots_woocommerce_checkout_process($order_id, $posted_data, $order)
	{
		if (isset($_POST["logistra_robots_select_servicepartner"]) && !empty($_POST["logistra_robots_select_servicepartner"])) {
			$service_partner_number = $_POST["logistra_robots_select_servicepartner"];
		} else if (isset($_POST["shipping_service_partner"]) && !empty($_POST["shipping_service_partner"])) {
			$service_partner_number = $_POST["shipping_service_partner"];
		}
		if (!empty($service_partner_number)) {
			update_post_meta($order->get_id(), "_shipping_service_partner", $service_partner_number);
		}
	}


	function logistra_robots_cart_shipping_template_args($service_partner_object, $args)
	{
		try {
			require_once plugin_dir_path(dirname(__FILE__)) .
				'includes/class-logistra-robots-options.php';
			$shippingMethodOptions = Logistra_Robots_Options::get_shipping_method_options($args["chosen_method"]);
			$freightProductId = $shippingMethodOptions['productIdentifier'];
			$transportAgreement = Logistra_Robots_Options::get_transport_agreement_for_shipping_method($freightProductId);
			$service_partner_possible = false;
			if ($transportAgreement->service_partner_possible) {
				$service_partner_possible = true;
			}
			if (in_array($transportAgreement->identifier, ["bring_small_parcel_a_no_rfid", "bring_small_parcel_a", "bring2_small_parcel_a_no_rfid", "bring2_small_parcel_a", "postnord_mypack_home_small"])) {
				$service_partner_possible = false;
			}
			$carrier_identifier = $transportAgreement->ta_carrier->identifier;
			$carrier_name = $transportAgreement->ta_carrier->name;
			require_once plugin_dir_path(dirname(__FILE__)) .
				'includes/class-logistra-robots-cargonizer.php';
			$postcode = $args["package"]["destination"]["postcode"];
			$country = $args["package"]["destination"]["country"];
			$logistra_cargonizer = new Logistra_Robots_Cargonizer();
			$res = $logistra_cargonizer->get_service_partners(
				$country,
				$postcode,
				$carrier_identifier,
				$freightProductId
			);
			if (empty($res["servicePartners"])) {
				$service_partner_possible = false;
			}

			$service_partner_key_label = [
				null => "Velg nærmeste for meg",
			];
			foreach ($res["servicePartners"] as $service_partner) {
				$service_partner_key_label[$service_partner["number"]] = $service_partner["name"] . ", " . $service_partner["postcode"] . ", " . $service_partner["city"];
			}
			$service_partner_object = (object) [
				"carrier_name" => $carrier_name,
				"carrier_identifier" => $carrier_identifier,
				"service_partner_possible" => $service_partner_possible,
				"requires_service_partner" => $transportAgreement->requires_service_partner,
				"service_partners" => $res["servicePartners"],
				"service_partner_select_values" => $service_partner_key_label,
			];

			return apply_filters("logistra_robots_cart_shipping_service_partner_object", $service_partner_object);
		} catch (\Throwable $error) {
			return false;
		}
	}

	function logistra_robots_locate_template($template, $template_name, $template_path)
	{
		global $woocommerce;
		$_template = $template;
		if (!$template_path)
			$template_path = $woocommerce->template_url;

		// $plugin_path  = untrailingslashit(plugin_dir_path(__FILE__))  . '/template/woocommerce/';
		$plugin_path  = plugin_dir_path(dirname(__FILE__)) . 'templates/woocommerce/';
		// $plugin_path  = plugin_dir_path(dirname(__FILE__) . '/template/woocommerce/');

		// Look within passed path within the theme - this is priority
		$template = locate_template(
			array(
				$template_path . $template_name,
				$template_name
			)
		);

		if (!$template && file_exists($plugin_path . $template_name))
			$template = $plugin_path . $template_name;

		if (!$template)
			$template = $_template;

		return $template;
	}

	public function add_picklist_to_page($content = null)
	{
		$page_id = get_the_ID();
		if (is_page() && (get_option("logistra-robots-picklist-active") === "yes")  && !empty($page_id)) {
			if ($page_id == get_option('logistra-robots-picklist-page', null)) {
				$content = '<div id="wildrobot-complete-picklist-order">Laster plukkliste ordre fullføring...</div>';
			}
		}
		return $content;
	}

	// public function add_picklist_complete_order($atts, $content = null)
	// {
	// 	$a = shortcode_atts(array(
	// 		'url'		=> '#',
	// 	), $atts);
	// 	$content = '<div id="wildrobot-complete-picked-order">Laster plukkliste ordre fullføring...</div>';
	// 	return $content;
	// }

	public function add_return_order_app($atts, $content = null)
	{
		$modules = get_option('logistra-robots-modules', []);
		$a = shortcode_atts(array(
			'url'		=> '#',
		), $atts);
		if (is_array($modules) && in_array("customerReturn", $modules)) {
			$content = '<div id="customer-return-order-wildrobot-logistra-app">Laster retur...</div>';
		} else {
			$content = '<div id="">Kunde retur ikke aktivert.</div>';
		}
		return $content;
	}

	public function my_account_new_endpoints()
	{
		add_rewrite_endpoint('return-order', EP_ROOT | EP_PAGES);
	}

	public function return_order_endpoint_content()
	{
		wc_get_template('return-order.php', array(), '', plugin_dir_path(dirname(__FILE__)) . 'templates/woocommerce/myaccount');
	}

	public function menu_items_add_return_order($items, $endpoints)
	{
		$items['return-order'] = __('Retur', 'logistra-robots');
		return $items;
	}

	public function my_account_endpoint_title($title)
	{
		global $wp_query;
		if (isset($wp_query->query_vars["return-order"]) && !is_admin() && is_main_query() && in_the_loop() && is_account_page()) {
			$title = __('Retur', 'logistra-robots');
			remove_filter('the_title', 'my_custom_endpoint_title');
		}
		return $title;
	}


	public function add_service_partner_picker_field($fields)
	{
		$fields['billing']['shipping_service_partner'] = array(
			'label'     => __('Utleveringssted', 'logistra-robots'),
			'placeholder'   => _x('Velg utleveringssted', 'placeholder', 'logistra-robots'),
			'required'  => false,
			'class'     => array('form-row-wide hidden'),
			'clear'     => true,
			'type' => 'text',
		);

		return $fields;
	}


	/**
	 * Register the stylesheets for the public-facing side of the site.
	 *
	 * @since    1.0.0
	 */
	public function enqueue_styles()
	{

		/**
		 * This function is provided for demonstration purposes only.
		 *
		 * An instance of this class should be passed to the run() function
		 * defined in Logistra_Robots_Loader as all of the hooks are defined
		 * in that particular class.
		 *
		 * The Logistra_Robots_Loader will then create the relationship
		 * between the defined hooks and the functions defined in this
		 * class.
		 */

		// wp_enqueue_style($this->plugin_name, plugin_dir_url(__FILE__) . 'css/logistra-robots-public.css', array(), $this->version, 'all');
	}

	/**
	 * Register the JavaScript for the public-facing side of the site.
	 *
	 * @since    1.0.0
	 */
	public function enqueue_scripts()
	{

		/* 
            react public.js
        */
		$publicJs = $this->get_hashed_js_dir_url('partials/frontend', 'public');
		wp_enqueue_script($this->plugin_name . '-logistra-public-js', $publicJs, null, $this->version, true);
		wp_localize_script(
			$this->plugin_name . '-logistra-public-js',
			'logistraRobotsPublic',
			array(
				'wc_ajax_url' => WC()->ajax_url(),
				'security' => wp_create_nonce($this->securityNounce),
				'possiblePostcode' => WC()->countries->get_base_postcode(),
				'possibleCountry' => WC()->countries->get_base_country(),
				'pickupPointCart' => get_option('logistra-robots-pickuppoint-cart', 'yes'),
				'pickupPointCheckout' => get_option('logistra-robots-pickuppoint-checkout', 'yes'),
				'closestServicePartner' => __('Velg nærmeste for meg', 'logistra-robots'),
				'woocommercePageTitle' => site_url(),
				'customerReturnMethods' => get_option('logistra-robots-customer-return-methods', []),
				'modules' => get_option('logistra-robots-modules', []),
			)
		);
	}

	public function get_hashed_js_dir_url($folder, $file)
	{
		$files = glob(plugin_dir_path(__FILE__) . $folder . '/' . $file . '*.js');
		if (!empty($files)) {
			$full_path = $files[0];
			$app_pos = strpos($full_path, $file . ".");
			$file_name = substr($full_path, $app_pos);
			return plugin_dir_url(__FILE__) . $folder . '/' . $file_name;
		} else {
			// var_dump("Cannot get WildRobot JS files for => " . $folder . '/' . $file);
			return "http://localhost:3000/static/js/bundle.js";
		}
	}
}
