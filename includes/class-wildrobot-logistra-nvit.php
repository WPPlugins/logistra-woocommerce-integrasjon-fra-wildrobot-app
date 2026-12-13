<?php

/**
 * NVIT - "Norske varer i transitt".
 *
 * Goods information Logistra requires on domestic Norwegian consignments routed
 * via Sweden/Finland. Sent as repeated <nvit> siblings directly under
 * <consignment>, every field an XML attribute. It is not package data:
 * <item amount> is the number of packages, <nvit quantity> the number of goods.
 *
 * Deliberately static and free of WordPress hooks, and it owns no property on
 * the consignment object - that keeps to_args()/$hash and the admin round trip
 * untouched, and means a client cannot inject nvit into a payload through the
 * override form.
 */
class Wildrobot_Logistra_NVIT
{
	/**
	 * Confirmed by Logistra 2026-09-10: 35 characters for NVIT line
	 * descriptions. This is independent of the consignment goods description,
	 * which is capped at 200 generally and 35 only for UPS, see
	 * Wildrobot_Logistra_Consignment::carrier_description().
	 */
	const DESCRIPTION_MAX_LENGTH = 35;

	/** HS commodity code, digits only. */
	const NUMBER_MIN_DIGITS = 6;
	const NUMBER_MAX_DIGITS = 10;

	/**
	 * Carriers that accept <nvit>. Confirmed by Logistra 2026-09-10: only Bring,
	 * PostNord and DSV (formerly Schenker) have a solution in place, and no
	 * other carrier is known to. Sending nvit to any of these three is safe even
	 * when the shipment does not transit through Sweden or Finland, so the
	 * allow list is the only carrier check we need - we do not have to know the
	 * route, which is the carrier's own choice.
	 *
	 * transport_agreements.json carries no nvit rules, so this cannot be looked
	 * up at runtime and has to live here.
	 *
	 * The identifiers are ta_carrier.identifier as Cargonizer reports them,
	 * and Logistra keeps legacy identifiers after a rebrand: PostNord is still
	 * tollpost_globe on old agreements (Wildrobot_Logistra_Cargonizer treats
	 * both as PostNord), and Bring agreements carry bring2 - that is what
	 * Wildrobot_Logistra_Generate::CARRIER_BRING matches against real
	 * agreements - with bring kept for older ones. Both schenker and dsv are
	 * listed because the rename may or may not have reached the identifier.
	 */
	const CARRIERS = [
		"bring",
		"bring2",
		"postnord",
		"tollpost_globe",
		"schenker",
		"dsv",
	];

	/**
	 * Outcome of the last build() per order id, read once by
	 * Wildrobot_Logistra_Consignment::send_backend() when the order note is
	 * written.
	 *
	 * @var array
	 */
	private static $order_notes = [];

	/**
	 * Build the <nvit> nodes for an order.
	 *
	 * @param int|string $order_id
	 * @param mixed $is_return_label
	 * @param string $carrier ta_carrier identifier; must be in self::CARRIERS
	 * @return array ["nodes" => [], "errors" => [], "warnings" => []]
	 */
	public static function build($order_id, $is_return_label = false, $carrier = "")
	{
		// Gate 1: the master switch. Off by default, and the option row does not
		// exist on any current installation, so the payload is provably
		// unchanged for everyone on upgrade.
		if (get_option("wildrobot_logistra_nvit_active", "no") !== "yes") {
			return self::result();
		}

		// Gate 2: the provider. Fails closed - the default is an empty string,
		// not "LOGISTRA". No PHP code in this plugin ever writes this option
		// (only WildrobotContext.tsx does, when an admin screen mounts), and
		// set_dev()/set_prod() swap every other provider bound credential but
		// not this one, so a missing or desynced row must mean "no nvit", never
		// "send it anyway". Positive allow list, never !== "PROFRAKT": the
		// option is stored lowercase in some places while all runtime logic
		// compares uppercase.
		$provider_option = get_option("wildrobot_logistra_cargonizer_provider", "");
		$provider = is_scalar($provider_option) ? strtoupper(trim((string) $provider_option)) : "";
		if ($provider !== "LOGISTRA") {
			return self::result();
		}

		// Gate 3: the carrier. Only Bring, PostNord and DSV accept <nvit>; what
		// the others do with it is undefined, so an unknown or missing carrier
		// means no nvit. Silent on purpose: for a carrier outside the list there
		// is simply nothing to declare, and warning on every Helthjem order
		// would be noise, not information.
		$carriers = apply_filters(
			"wildrobot_logistra_consignment_nvit_carriers",
			self::CARRIERS,
			$order_id,
		);
		$carrier_id = is_scalar($carrier) ? strtolower(trim((string) $carrier)) : "";
		if (!is_array($carriers) || !in_array($carrier_id, $carriers, true)) {
			return self::result();
		}

		// A return label carries the customer's goods back to us; we do not
		// declare those. To be confirmed with Logistra.
		if (wc_string_to_bool($is_return_label)) {
			return self::result();
		}

		self::forget_order_note($order_id);

		if (empty($order_id)) {
			return self::result();
		}
		$order = wc_get_order($order_id);
		if (!is_object($order)) {
			return self::result();
		}

		// get_consignment_args_from_order_id() creates one consignment per
		// shipping line, all carrying the same order id, so putting every order
		// line on each of them would declare the same goods more than once.
		if (count($order->get_shipping_methods()) > 1) {
			$warning = __("Vareinformasjon (NVIT) ble ikke lagt ved: ordren har flere fraktlinjer, og varene ville blitt deklarert på hver sending.", "wildrobot-logistra");
			self::remember_order_note($order_id, [], [$warning]);
			return self::result([], [], [$warning]);
		}

		$currency = self::currency($order);
		$weight_unit = get_option("woocommerce_weight_unit");

		$nodes = [];
		$errors = [];
		$warnings = [];
		$incomplete = [];

		foreach ($order->get_items() as $item) {
			// Always the ordered variation, never the parent: the package weight
			// is summed from the variation in
			// Wildrobot_Logistra_Order_Utils::get_weight_for_order(), so the
			// same source is what makes the two sums agree. (Note that
			// Wildrobot_Logistra_DHL::get_dhl_electronic_invoice_data() reads
			// wc_get_product($item['product_id']) instead, which always resolves
			// to the parent.)
			$product = $item->get_product();
			$identifier = self::identifier($item);

			if (!is_object($product)) {
				// Skipping the line silently would under declare the shipment.
				array_push($errors, sprintf(__("NVIT: fant ikke produktet for ordrelinjen %s. Vareinformasjon kan ikke bygges.", "wildrobot-logistra"), $identifier));
				continue;
			}
			if ($product->is_virtual()) {
				continue;
			}
			if ($product->get_type() === "bundle") {
				// A bundle container holds no goods of its own; its contents are
				// separate order lines. Declaring it too would double the count.
				array_push($errors, sprintf(__("NVIT: %s er et pakkeprodukt. Vareinformasjon (NVIT) må bygges manuelt for pakkeprodukter.", "wildrobot-logistra"), $identifier));
				continue;
			}

			$quantity = self::quantity($order, $item);
			if ($quantity < 1 && self::is_fully_refunded($order, $item)) {
				// Not part of the shipment at all.
				continue;
			}

			$missing = [];
			if ($quantity < 1) {
				// A fractional quantity - only reachable through a third party
				// woocommerce_stock_amount filter - cannot be expressed as
				// <nvit quantity>. Dropping only this line would leave half a
				// declaration, so let it block the whole one instead.
				array_push($missing, __("antall", "wildrobot-logistra"));
			}
			$number = self::number($product);
			if ($number === "") {
				array_push($missing, __("varekode (HS)", "wildrobot-logistra"));
			}
			$description = self::description($product, $item);
			if ($description === "") {
				array_push($missing, __("varebeskrivelse", "wildrobot-logistra"));
			}
			$gross_weight = self::gross_weight($product, $quantity, $weight_unit);
			if ($gross_weight === "") {
				array_push($missing, __("vekt", "wildrobot-logistra"));
			}
			if (!empty($missing)) {
				array_push($incomplete, $identifier . ": " . implode(", ", $missing));
				continue;
			}

			// Note the hyphen in gross-weight; <dangerous_goods> uses an
			// underscore - do not mix them up.
			// net-weight is left out: WooCommerce has no real net weight, and an
			// invented one in a customs declaration is worse than a missing
			// optional field.
			// origin-country is left out too. The country select on the product
			// shipping tab had no empty first option until now, so existing
			// products have most likely stored "AF" (Afghanistan) without anyone
			// picking it, and a stored "AF" cannot be told apart from genuine
			// Afghan origin. It cannot be migrated, so the field can only be
			// switched on after scripts/nvit-customs-data-report.php has been
			// run and the products it flags have been cleaned up.
			$attributes = [
				"quantity" => $quantity,
				"number" => $number,
				"description" => $description,
				"gross-weight" => $gross_weight,
			];
			// Both optional, and only sent together: a value without a currency
			// is meaningless in a customs declaration.
			$amount = self::amount($order, $item);
			if ($currency !== "" && $amount > 0) {
				$attributes["currency"] = $currency;
				$attributes["amount"] = $amount;
			}
			array_push($nodes, ["_attributes" => $attributes]);
		}

		// All or nothing: a partial declaration is a wrong declaration.
		if (!empty($errors) || !empty($incomplete)) {
			$nodes = [];
		}
		if (!empty($incomplete)) {
			array_push($warnings, sprintf(__("Vareinformasjon (NVIT) ble ikke lagt ved fordi noen varelinjer mangler data: %s", "wildrobot-logistra"), implode("; ", $incomplete)));
		}

		$nodes = apply_filters("wildrobot_logistra_consignment_nvit", $nodes, $order_id);
		if (!is_array($nodes)) {
			$nodes = [];
		}
		// array_values is mandatory: a sparse PHP array serialises as
		// <nvit><0 .../><2 .../></nvit>, which is broken XML.
		$nodes = array_values($nodes);

		self::remember_order_note($order_id, $nodes, $warnings);
		return self::result($nodes, $errors, $warnings);
	}

	/**
	 * Read and clear the note line for an order. Returns "" when the gates were
	 * closed.
	 *
	 * @param int|string $order_id
	 * @return string
	 */
	public static function consume_order_note($order_id)
	{
		$key = is_scalar($order_id) ? strval($order_id) : "";
		if (!isset(self::$order_notes[$key])) {
			return "";
		}
		$note = self::$order_notes[$key];
		unset(self::$order_notes[$key]);
		return $note;
	}

	// Fields

	private static function quantity($order, $item)
	{
		$quantity = intval($item->get_quantity());
		// get_qty_refunded_for_item() sums the refund lines, which WooCommerce
		// stores negative. abs() makes the netting correct either way.
		$refunded = abs(intval($order->get_qty_refunded_for_item($item->get_id())));
		return max(0, $quantity - $refunded);
	}

	private static function is_fully_refunded($order, $item)
	{
		$refunded = abs(floatval($order->get_qty_refunded_for_item($item->get_id())));
		return $refunded > 0 && $refunded >= floatval($item->get_quantity());
	}

	private static function number($product)
	{
		$meta = self::product_meta($product, '_logistra_robots_product_commodity_code');
		// Stored codes are often in dotted form (39.24.1002).
		$number = preg_replace("/\D/", "", (string) $meta);
		$length = strlen($number);
		if ($length < self::NUMBER_MIN_DIGITS || $length > self::NUMBER_MAX_DIGITS) {
			return "";
		}
		// Kept as a string so leading zeroes survive into the XML attribute.
		return $number;
	}

	private static function description($product, $item)
	{
		$description = (string) self::product_meta($product, '_logistra_robots_product_freight_description');
		if ($description === "") {
			$description = (string) $item->get_name();
		}
		return self::sanitize($description);
	}

	private static function gross_weight($product, $quantity, $weight_unit)
	{
		if (!$product->has_weight()) {
			return "";
		}
		$weight = floatval($product->get_weight()) * $quantity;
		if ($weight_unit !== "kg") {
			$weight = wc_get_weight($weight, "kg", $weight_unit);
		}
		// Format first, validate after: a 0.4 g item in a store that measures in
		// grams becomes "0.000" and must be dropped, not declared weightless.
		$gross_weight = number_format($weight, 3, ".", "");
		if (floatval($gross_weight) <= 0) {
			return "";
		}
		return $gross_weight;
	}

	private static function amount($order, $item)
	{
		// round(), never intval() - intval() truncates 349.50 to 349.
		$total = floatval($item->get_total());
		$refunded = abs(floatval($order->get_total_refunded_for_item($item->get_id())));
		return round(max(0, $total - $refunded), 2);
	}

	private static function currency($order)
	{
		// Not Wildrobot_Logistra_Consignment_Order::get_order_amounts(), which
		// lowercases the currency and breaks ISO 4217.
		$currency = strtoupper(trim((string) $order->get_currency()));
		return preg_match("/^[A-Z]{3}$/", $currency) === 1 ? $currency : "";
	}

	// Helpers

	/**
	 * The customs fields only exist on the parent product's shipping tab
	 * (woocommerce_product_options_shipping), so a variation has none of its
	 * own and has to fall back to the parent.
	 */
	private static function product_meta($product, $key)
	{
		$value = $product->get_meta($key, true);
		if (!empty($value) || $product->get_type() !== "variation") {
			return $value;
		}
		$parent = wc_get_product($product->get_parent_id());
		if (!is_object($parent)) {
			return $value;
		}
		return $parent->get_meta($key, true);
	}

	private static function sanitize($text)
	{
		$text = html_entity_decode((string) $text, ENT_QUOTES, "UTF-8");
		$text = sanitize_text_field($text);
		// sanitize_text_field() turns a bare "<" into the entity "&lt;"
		// (wp_pre_kses_less_than), so decode once more before stripping.
		$text = html_entity_decode($text, ENT_QUOTES, "UTF-8");
		// Every nvit field is an XML attribute, and the backend's jsonToXml()
		// (fast-xml-parser v3) writes attribute values verbatim - it does not
		// escape them. & " ' < > would break the document, so they are stripped.
		// Norwegian characters are safe and kept.
		$text = str_replace(["&", "\"", "'", "<", ">"], "", $text);
		$collapsed = preg_replace('/\s+/u', " ", $text);
		if ($collapsed !== null) {
			$text = $collapsed;
		}
		// mb_substr so we never split a multibyte character.
		return rtrim(mb_substr(trim($text), 0, self::DESCRIPTION_MAX_LENGTH, "UTF-8"), " ,");
	}

	private static function identifier($item)
	{
		return $item->get_name() . " (" . $item->get_product_id() . ")";
	}

	private static function result($nodes = [], $errors = [], $warnings = [])
	{
		return [
			"nodes" => $nodes,
			"errors" => $errors,
			"warnings" => $warnings,
		];
	}

	private static function remember_order_note($order_id, $nodes, $warnings)
	{
		$lines = [];
		if (count($nodes) > 0) {
			array_push($lines, sprintf(__("Vareinformasjon (NVIT) ble lagt ved for %d varelinjer.", "wildrobot-logistra"), count($nodes)));
		}
		foreach ($warnings as $warning) {
			array_push($lines, $warning);
		}
		if (empty($lines)) {
			return;
		}
		$note = "<b>NVIT</b>" . "</br>";
		foreach ($lines as $line) {
			$note .= "- " . $line . "</br>";
		}
		self::$order_notes[strval($order_id)] = $note . "</br>";
	}

	private static function forget_order_note($order_id)
	{
		unset(self::$order_notes[is_scalar($order_id) ? strval($order_id) : ""]);
	}
}
