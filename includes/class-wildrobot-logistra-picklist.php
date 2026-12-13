<?php

class Wildrobot_Logistra_Picklist
{

	private $plugin_name;
	private $version;

	public function __construct($plugin_name, $version)
	{

		$this->plugin_name = $plugin_name;
		$this->version = $version;
	}


	public function bulk_actions_picklist_order($actions)
	{
		if (get_option("wildrobot_logistra_picklist_active") === "yes") {
			$actions['picklist_order'] = __('Lag plukkliste ', 'wildrobot-logistra');
		}
		return $actions;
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
		$base_api_url = "https://api.qrserver.com/v1/create-qr-code/";
		$qr_code_url = add_query_arg([
			"size" => apply_filters("wildrobot_logistra_picklist_qr_code_size", "50x50"),
			"data" => self::picklist_fullfill_url($order_id),
			// "choe" => "Shift_JIS"
		], $base_api_url);

		return $qr_code_url;
	}

	public static function picklist_fullfill_url($order_id)
	{
		// https://docs.wpovernight.com/category/woocommerce-pdf-invoices-packing-slips/
		$picklist_page = get_option('wildrobot_logistra_picklist_page', null);
		$url = add_query_arg(array(
			"order_id" => $order_id
		), get_page_link($picklist_page));
		// return str_replace("&", "%26", $url);
		return urlencode(str_replace("&", "%26", $url));
		// return urlencode($url);
	}

	/**
	 * The size (in px) the QR code is shown at on the packing slip.
	 */
	public static function picklist_qr_code_size()
	{
		$size = absint(apply_filters("wildrobot_logistra_picklist_qr_code_size", "50x50"));
		return $size > 0 ? $size : 50;
	}

	/**
	 * Builds the QR code on this server and returns it as a PNG data URI, so the
	 * packing slip does not depend on the PDF renderer being able to download a
	 * remote image. Returns null if it cannot be generated here.
	 */
	public static function picklist_qr_code_data_uri($order_id)
	{
		if (!class_exists('TCPDF2DBarcode')) {
			return null;
		}
		try {
			$picklist_page = get_option('wildrobot_logistra_picklist_page', null);
			$url = add_query_arg(array(
				"order_id" => $order_id
			), get_page_link($picklist_page));

			$barcode = new TCPDF2DBarcode($url, 'QRCODE,M');
			$matrix = $barcode->getBarcodeArray();
			if (empty($matrix['num_rows']) || empty($matrix['num_cols']) || empty($matrix['bcode'])) {
				return null;
			}

			if (function_exists('imagecreate')) {
				$png = self::picklist_qr_code_png($matrix, self::picklist_qr_code_size());
			} else {
				// TCPDF falls back to Imagick when GD is missing.
				$png = $barcode->getBarcodePngData(6, 6, array(0, 0, 0));
				$png = is_object($png) ? $png->getImageBlob() : $png;
			}
			if (empty($png) || !is_string($png)) {
				return null;
			}
			return 'data:image/png;base64,' . base64_encode($png);
		} catch (\Throwable $e) {
			return null;
		}
	}

	/**
	 * Draws the QR matrix as an opaque black-on-white PNG with a quiet zone,
	 * at roughly 4x the displayed size so it stays sharp in print.
	 */
	private static function picklist_qr_code_png($matrix, $display_size)
	{
		$quiet_zone = 2;
		$modules = max($matrix['num_cols'], $matrix['num_rows']) + 2 * $quiet_zone;
		$scale = max(2, (int) ceil(($display_size * 4) / $modules));

		$image = imagecreate($modules * $scale, $modules * $scale);
		if (!$image) {
			return null;
		}
		imagecolorallocate($image, 255, 255, 255);
		$black = imagecolorallocate($image, 0, 0, 0);

		for ($row = 0; $row < $matrix['num_rows']; $row++) {
			for ($col = 0; $col < $matrix['num_cols']; $col++) {
				if ($matrix['bcode'][$row][$col] == 1) {
					$x = ($col + $quiet_zone) * $scale;
					$y = ($row + $quiet_zone) * $scale;
					imagefilledrectangle($image, $x, $y, $x + $scale - 1, $y + $scale - 1, $black);
				}
			}
		}

		ob_start();
		imagepng($image);
		$png = ob_get_clean();
		imagedestroy($image);

		return $png;
	}


	// ADD QR CODE to packing slip 
	function wildrobot_logistra_packing_slip_qr_code($template_type, $order)
	{
		if (get_option("wildrobot_logistra_picklist_active") === "yes") {
			// $document = wcpdf_get_document($template_type, $order);
			if ($template_type == 'packing-slip') {
				$order_id = $order->get_id();
				$size = self::picklist_qr_code_size();

				// Generated locally; the remote image is only a fallback.
				$qr_src = self::picklist_qr_code_data_uri($order_id);
				if ($qr_src === null) {
					$qr_src = esc_url(self::picklist_qr_code_url($order_id));
				}
				?>
				<div class="qr-code" style="display:inline;">
					<img src="<?php echo esc_attr($qr_src); ?>" width="<?php echo esc_attr($size); ?>" height="<?php echo esc_attr($size); ?>" alt="<?php esc_attr_e('QR Code', 'wildrobot-logistra'); ?>">
				</div>
			<?php }
		}
	}

	static function wpo_wcpdf_custom_styles($document_type, $document)
	{
		if (get_option("wildrobot_logistra_picklist_active") === "yes") {
			?>
			@page {
			margin-top: 2mm;
			margin-bottom: 2mm;
			margin-left: 4mm;
			margin-right: 2mm;
			}

			.document-type-label {
			float:left;
			}

			h1 {
			font-size: 8pt;
			margin: 5mm 0;
			}

			body {
			font-size: 6pt;
			}

			table.head {
			margin-bottom: 2mm;
			}
<?php
		}
	}

	static function wcpdf_custom_mm_page_size($paper_format, $template_type)
	{
		if (get_option("wildrobot_logistra_picklist_active") === "yes") {
			// change the values below
			$width = 102; //mm!
			$height = 192; //mm!

			//convert mm to points
			$paper_format = array(0, 0, ($width / 25.4) * 72, ($height / 25.4) * 72);
		}

		return $paper_format;
	}

	public static function create_picklist($order_id)
	{
		if (empty($order_id)) {
			throw new Exception(__('Må ha ordre id for å generere plukkliste.', 'logistra-robots'));
		}
		// change layout and style on packing-slip so it fits printer.
		add_filter('wpo_wcpdf_paper_format', [__CLASS__, 'wcpdf_custom_mm_page_size'], 10, 2);
		add_action('wpo_wcpdf_custom_styles', [__CLASS__, 'wpo_wcpdf_custom_styles'], 10, 2);
		// Create and send a ready PDF picklist for print
		$pdf = self::create_picklist_pdf($order_id);
		$printer_id = get_option("wildrobot_logistra_picklist_printer");
		if (empty($printer_id)) {
			throw new Exception("Vennligst velg en plukkliste printer i Wildrobot plukkliste innstillinger.");
		}
		$res = Wildrobot_Logistra_Backend::create_picklist($pdf, $printer_id);
		$order = new WC_Order($order_id);
		$order->update_meta_data('wildrobot-logistra-picklist-created', "yes");
		$order->save();
		return $res;
	}

	public function bulk_picklist_order($redirect_to, $action, $post_ids)
	{
		if ($action !== 'picklist_order') {
			return $redirect_to;
		} // Exit
		try {

			$logger = new WC_Logger();
			$context = ['source' => 'wildrobot-logistra-picklist'];
			$logger->info('_________Startet bulk plukkliste generering______________', $context);
			$logger->info(wc_print_r($post_ids, true), $context);

			$processed_ids = [];
			$error_ids = [];
			foreach ($post_ids as $order_id) {
				try {
					$picklist_res = self::create_picklist($order_id);
				} catch (\Throwable $error) {
					$logger->error("Feil med ordre " . $order_id . ". " . $error->getMessage(), $context);
					$error_ids[] = $order_id;
					continue;
				}
				$logger->info("Opprettet plukkliste for " . $order_id . " med bulk. " . wc_print_r($picklist_res, true), $context);
				$processed_ids[] = $order_id;
			}
			set_transient('wildrobot_picklist_notices_success', $processed_ids, 5);
			set_transient('wildrobot_picklist_notices_error', $error_ids, 5);
			return $redirect_to = add_query_arg(['picklist_order' => 1, 'processed_count' => count($processed_ids), 'errors_count' => count($error_ids), 'processed_ids' => implode(',', $processed_ids),], $redirect_to);
		} catch (\Throwable $error) {
			echo esc_html($error->getMessage());
		}
	}

	public function display_bulk_picklist_notices()
	{
		// Display processed_ids
		$bulk_processed_ids = get_transient('wildrobot_picklist_notices_success');
		if ($bulk_processed_ids) {
			echo '<div class="notice notice-success is-dismissible">
            <p>Opprettet plukkliste:</p>
            <ul>';
			foreach ($bulk_processed_ids as $orderId) {
				echo '<li>' . sprintf(esc_html__('Ordre: %s', 'wildrobot-logistra'), esc_html($orderId)) . '</li>';
			}
			echo '</ul></div>';

			// Don't forget to delete the transient
			delete_transient('wildrobot_picklist_notices_success');
		}

		// Display error_ids
		$bulk_error_ids = get_transient('wildrobot_picklist_notices_error');
		if ($bulk_error_ids) {
			echo '<div class="notice notice-error is-dismissible">
            <p>Feil ved plukkliste opprettelse:</p>
            <ul>';
			foreach ($bulk_error_ids as $orderId) {
				echo '<li>' . sprintf(esc_html__('Ordre: %s', 'wildrobot-logistra'), esc_html($orderId)) . '</li>';
			}
			echo '</ul></div>';

			// Don't forget to delete the transient
			delete_transient('wildrobot_picklist_notices_error');
		}
	}
}
// Wildrobot_Logistra_Order_Utils::init();
