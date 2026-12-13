<?php

defined("ABSPATH") || exit();

/**
 * Profrakt's JSON API (https://api.profrakt.no).
 *
 * The plugin talks to the freight provider directly for four things: pickup
 * points, cost estimates, the printer list and reprinting a label. For
 * Profrakt these used to go through its XML "compat" mount, which mimics
 * Cargonizer's API; they now use the JSON API instead.
 *
 * The rest of the plugin was written against Cargonizer's XML and reads its
 * field names ("customer-number", "net-amount", ...). Each method here
 * therefore returns its answer in that same shape, so nothing outside this
 * class needs to know which API produced it.
 */
class Wildrobot_Logistra_Profrakt
{
    /**
     * Services that steer this plugin rather than the carrier
     * (wildrobot_only_manned_service_partner, wildrobot_booking_request, ...).
     * Profrakt does not know them.
     */
    const PSEUDO_SERVICE_PREFIX = "wildrobot_";

    /**
     * Products Profrakt's XML API offered that its JSON API has retired, and
     * what each is priced as instead. Shipping methods set up before the move
     * to JSON still carry the old identifiers.
     *
     * The Wildrobot backend has the same table for creating consignments
     * (src/shipment/profrakt.retired-products.ts in wildrobot-shipment-backend).
     */
    const RETIRED_PRODUCTS = [
        "postnord_32_home_attended" => [
            "product" => "postnord_17_home",
            "services" => ["postnord_V5_attended"],
        ],
        "postnord_17_home_unattended" => [
            "product" => "postnord_17_home",
            "services" => [],
        ],
    ];

    public static function is_active()
    {
        return get_option("wildrobot_logistra_cargonizer_provider", "LOGISTRA") ===
            "PROFRAKT";
    }

    /**
     * Base URL of the JSON API.
     *
     * The stored URL has always pointed at the XML mount
     * (https://edi.no/compat). The JSON API lives at the root of the same
     * host, so the suffix is dropped here instead of rewriting the option on
     * every installed shop.
     */
    public static function get_url()
    {
        $url = trim(
            (string) get_option(
                "wildrobot_logistra_cargonizer_backend_url_profrakt",
                "",
            ),
        );
        $url = rtrim($url, "/");
        if (substr($url, -7) === "/compat") {
            $url = substr($url, 0, -7);
        }
        return $url;
    }

    private static function headers($api_key, $sender_id, $has_body = false)
    {
        $headers = [
            "Accept" => "application/json",
            "X-Profrakt-Key" => $api_key,
        ];
        if ($sender_id !== null && $sender_id !== "" && $sender_id !== false) {
            $headers["X-Profrakt-Sender"] = (string) $sender_id;
        }
        if ($has_body) {
            $headers["Content-Type"] = "application/json";
        }
        return $headers;
    }

    /**
     * The readable part of a Profrakt error body:
     * {"statusCode": 400, "message": "Requires service partner", "error": "Bad Request"}.
     * `message` says what is wrong; `error` is only the HTTP reason phrase.
     *
     * @return string Empty when the body carries no message.
     */
    public static function error_message($response_body)
    {
        $data = json_decode((string) $response_body, true);
        if (!is_array($data)) {
            return "";
        }
        if (isset($data["message"])) {
            if (is_array($data["message"])) {
                return implode(
                    ", ",
                    array_filter($data["message"], "is_scalar"),
                );
            }
            if (is_scalar($data["message"]) && $data["message"] !== "") {
                return (string) $data["message"];
            }
        }
        if (isset($data["error"]) && is_string($data["error"])) {
            return $data["error"];
        }
        return "";
    }

    /**
     * @param string     $method GET or POST.
     * @param string     $path   Path below the base URL, e.g. "/partners".
     * @param array      $query  Query string parameters.
     * @param array|null $body   JSON body for POST requests.
     * @return array {code: int, body: string, data: mixed} `data` is the decoded JSON, or null.
     * @throws Exception When Profrakt cannot be reached.
     */
    private static function request(
        $method,
        $path,
        $api_key,
        $sender_id,
        $query = [],
        $body = null
    ) {
        $url = self::get_url() . $path;
        if (!empty($query)) {
            // rawurlencode: a street address must arrive as "Storgata%201", not "Storgata+1".
            $url .=
                "?" .
                http_build_query($query, "", "&", PHP_QUERY_RFC3986);
        }
        $args = [
            "method" => $method,
            "headers" => self::headers($api_key, $sender_id, $body !== null),
        ];
        if ($body !== null) {
            $args["body"] = wp_json_encode($body);
        }
        $response = wp_remote_request($url, $args);
        if (is_wp_error($response)) {
            throw new Exception($response->get_error_message());
        }
        $response_body = wp_remote_retrieve_body($response);
        return [
            "code" => (int) wp_remote_retrieve_response_code($response),
            "body" => $response_body,
            "data" => json_decode($response_body, true),
        ];
    }

    private static function is_success($response)
    {
        return $response["code"] >= 200 && $response["code"] < 300;
    }

    private static function text($value)
    {
        return is_scalar($value) ? trim((string) $value) : "";
    }

    // ------------------------------------------------------------- printers

    /**
     * Cloud printers on the account, as [["id" => "1172", "name" => "Lager"], ...].
     *
     * @throws Exception When Profrakt cannot be reached or refuses the request.
     */
    public static function get_printers($api_key, $sender_id)
    {
        $response = self::request("GET", "/printers", $api_key, $sender_id);
        if (!self::is_success($response) || !is_array($response["data"])) {
            throw new Exception(
                self::error_message($response["body"]) ?:
                "Kunne ikke hente skrivere fra Profrakt (kode " .
                    $response["code"] .
                    ")",
            );
        }
        $printers = [];
        foreach ($response["data"] as $printer) {
            if (!is_array($printer) || !isset($printer["id"])) {
                continue;
            }
            $id = self::text($printer["id"]);
            $name = self::text($printer["alias"] ?? "");
            if ($name === "") {
                $name = self::text($printer["serial"] ?? "");
            }
            $printers[] = [
                // A string, like every other printer id in the plugin's settings.
                "id" => $id,
                "name" => $name !== "" ? $name : "Skriver " . $id,
            ];
        }
        return $printers;
    }

    // -------------------------------------------------------- pickup points

    /**
     * One pickup point from GET /partners with the keys the plugin reads.
     */
    public static function to_service_partner($partner)
    {
        $distance_meters = null;
        if (
            isset($partner["distanceInKm"]) &&
            is_numeric($partner["distanceInKm"])
        ) {
            // Bring answers with a string ("0.8"), PostNord with a number (0.28).
            $distance_meters = (float) $partner["distanceInKm"] * 1000;
        }
        return [
            "number" => self::text($partner["number"] ?? ""),
            "customer-number" => self::text($partner["customerNumber"] ?? ""),
            "name" => self::text($partner["name"] ?? ""),
            "address1" => self::text($partner["address1"] ?? ""),
            "address2" => self::text($partner["address2"] ?? ""),
            "postcode" => self::text($partner["postcode"] ?? ""),
            "city" => self::text($partner["city"] ?? ""),
            "country" => self::text($partner["country"] ?? ""),
            "distance_meters" => $distance_meters,
        ];
    }

    /**
     * Pickup points for an address.
     *
     * Never throws for a refusal by Profrakt ("Incorrect postal code",
     * "Please specify product"): like the XML answer it then returns the
     * message under "errors" and no pickup points, and the caller decides
     * between its fallback pickup point and an error.
     *
     * @param array $params country, postcode, carrier and optionally city, address, type, product, shop_id.
     * @return array {service_partners?: array[], errors?: array}
     */
    public static function get_service_partners($params, $api_key, $sender_id)
    {
        foreach ($params as $key => $value) {
            if (is_string($value)) {
                // The caller HTML-escapes every value; an address must reach
                // Profrakt as "Kaffe & Te gate 1", not "Kaffe &amp; Te gate 1".
                $params[$key] = html_entity_decode(
                    $value,
                    ENT_QUOTES,
                    "UTF-8",
                );
            }
        }
        try {
            $response = self::request(
                "GET",
                "/partners",
                $api_key,
                $sender_id,
                $params,
            );
        } catch (\Throwable $error) {
            return ["errors" => ["error" => $error->getMessage()]];
        }
        if (!self::is_success($response)) {
            return [
                "errors" => [
                    "error" =>
                        self::error_message($response["body"]) ?:
                        "Profrakt svarte med kode " . $response["code"],
                ],
            ];
        }
        $partners = $response["data"]["results"]["partners"] ?? null;
        if (!is_array($partners) || empty($partners)) {
            return [];
        }
        $service_partners = [];
        foreach ($partners as $partner) {
            if (is_array($partner) && isset($partner["number"])) {
                $service_partners[] = self::to_service_partner($partner);
            }
        }
        $data = ["service_partners" => $service_partners];
        if (isset($response["data"]["results"]["location"])) {
            $data["location"] = $response["data"]["results"]["location"];
        }
        return $data;
    }

    // -------------------------------------------------------- cost estimate

    private static function number($value)
    {
        if (is_string($value)) {
            $value = str_replace(",", ".", trim($value));
        }
        return is_numeric($value) ? $value + 0 : null;
    }

    /**
     * Body for POST /costs/v2: what one consignment of this product would cost.
     *
     * @param array $consignee Consignee as built by the consignment (name, address1, postcode, ...).
     * @param array $packages  Packages after unit normalisation: kg, cm and dm3, each as ["_attributes" => [...]] or flat.
     * @param array $services  Service identifiers chosen for the shipping method.
     */
    public static function build_cost_request(
        $transport_agreement_id,
        $product,
        $consignee,
        $packages,
        $services = []
    ) {
        $consignee_part = [
            // The two fields Profrakt needs to price a consignment.
            "postcode" => self::text($consignee["postcode"] ?? ""),
            "country" => self::text($consignee["country"] ?? ""),
        ];
        foreach (["name", "address1", "address2", "city"] as $key) {
            $value = self::text($consignee[$key] ?? "");
            if ($value !== "") {
                $consignee_part[$key] = $value;
            }
        }

        $items = [];
        foreach ((array) $packages as $package) {
            $attributes =
                isset($package["_attributes"]) && is_array($package["_attributes"])
                    ? $package["_attributes"]
                    : (array) $package;
            $type = self::text($attributes["type"] ?? "");
            $amount = self::number($attributes["amount"] ?? null);
            $item = [
                "itemType" => $type !== "" ? $type : "package",
                "amount" => $amount !== null && $amount > 0 ? $amount : 1,
            ];
            $weight = self::number($attributes["weight"] ?? null);
            if ($weight !== null) {
                $item["weight"] = $weight;
            }
            // Profrakt rejects numbers sent as strings, and 0 means "not measured".
            foreach (["length", "width", "height", "volume"] as $key) {
                $value = self::number($attributes[$key] ?? null);
                if ($value !== null && $value > 0) {
                    $item[$key] = $value;
                }
            }
            $items[] = $item;
        }

        $consignment = [
            "agreements" => [(int) $transport_agreement_id],
            "products" => [(string) $product],
            "parts" => ["consignee" => $consignee_part],
            "items" => $items,
        ];

        $service_ids = [];
        foreach ((array) $services as $service) {
            if (
                is_string($service) &&
                $service !== "" &&
                strpos($service, self::PSEUDO_SERVICE_PREFIX) !== 0
            ) {
                $service_ids[] = ["id" => $service];
            }
        }
        if (!empty($service_ids)) {
            $consignment["services"] = $service_ids;
        }

        return ["consignments" => [$consignment]];
    }

    /**
     * Picks the estimate for the requested product out of a /costs/v2 answer
     * and names the prices the way Cargonizer's cost estimate does.
     *
     * @param array $data    Decoded /costs/v2 answer: {estimations: [...], errors: [...]}.
     * @param array $request The body that was sent, as built by build_cost_request().
     * @return array {net-amount, gross-amount, estimated-cost, ...}
     * @throws Exception With Profrakt's reason when the product could not be priced.
     */
    public static function to_estimate($data, $request)
    {
        $consignment = $request["consignments"][0] ?? [];
        $product = (string) ($consignment["products"][0] ?? "");
        $agreement = (string) ($consignment["agreements"][0] ?? "");
        $matches = function ($entry) use ($product, $agreement) {
            return is_array($entry) &&
                (string) ($entry["product"] ?? "") === $product &&
                (!isset($entry["agreement"]) ||
                    (string) $entry["agreement"] === $agreement);
        };

        foreach ((array) ($data["estimations"] ?? []) as $estimation) {
            if (!$matches($estimation)) {
                continue;
            }
            $estimate = [
                // "Din avtalepris (netto)": the agreed freight price, before surcharges.
                "net-amount" => $estimation["freightCostNet"] ?? null,
                // "Transportørens listepris (brutto)".
                "gross-amount" => $estimation["freightCostGross"] ?? null,
                // "Din avtalepris inkludert transportørenes faste tillegg":
                // fuel surcharge, road toll and other fees added, VAT not.
                "estimated-cost" =>
                    $estimation["freightCostNetIncSurcharges"] ?? null,
            ];
            foreach (
                [
                    "fuelCharge" => "fuel-charge",
                    "roadToll" => "road-toll",
                    "freightCostNetIncSurchargesIncVAT" =>
                        "estimated-cost-inc-vat",
                    "expectedDelivery" => "expected-delivery",
                    "workingDays" => "working-days",
                ]
                as $from => $to
            ) {
                if (isset($estimation[$from])) {
                    $estimate[$to] = $estimation[$from];
                }
            }
            // A missing price must be absent, not null: the shipping method
            // checks which keys exist.
            return array_filter($estimate, function ($value) {
                return $value !== null;
            });
        }

        foreach ((array) ($data["errors"] ?? []) as $error) {
            if ($matches($error) && !empty($error["message"])) {
                throw new Exception(self::text($error["message"]));
            }
        }
        throw new Exception(
            "Profrakt ga ingen pris for " . $product . ".",
        );
    }

    /**
     * Estimated freight cost for one consignment.
     *
     * @param array $request Body from build_cost_request().
     * @throws Exception When Profrakt cannot be reached or cannot price the consignment.
     */
    public static function estimate($request, $api_key, $sender_id)
    {
        // A retired product is priced as the product that replaced it, so the
        // old identifier does not reach Profrakt.
        $replaced = self::with_replacement_product($request);
        if ($replaced !== null) {
            try {
                return self::request_estimate($replaced, $api_key, $sender_id);
            } catch (\Throwable $error) {
                // An account that has the old product and not its replacement
                // (Profrakt's test environment) is priced as it was asked for.
                if (!self::is_unknown_product_refusal($error->getMessage())) {
                    throw $error;
                }
            }
        }
        return self::request_estimate($request, $api_key, $sender_id);
    }

    /**
     * The same cost request for the product that replaced a retired one, or
     * null when the request is not for a retired product.
     */
    public static function with_replacement_product($request)
    {
        $product = is_array($request)
            ? (string) ($request["consignments"][0]["products"][0] ?? "")
            : "";
        if (!isset(self::RETIRED_PRODUCTS[$product])) {
            return null;
        }
        $retired = self::RETIRED_PRODUCTS[$product];
        $request["consignments"][0]["products"] = [$retired["product"]];
        $services = (array) ($request["consignments"][0]["services"] ?? []);
        $service_ids = array_column($services, "id");
        foreach ($retired["services"] as $service_id) {
            if (!in_array($service_id, $service_ids, true)) {
                $services[] = ["id" => $service_id];
            }
        }
        if (!empty($services)) {
            $request["consignments"][0]["services"] = $services;
        }
        return $request;
    }

    /** Profrakt's answer for a product its JSON API does not have on the agreement. */
    public static function is_unknown_product_refusal($message)
    {
        return (bool) preg_match(
            "/invalid product id|is not available for agreement/i",
            (string) $message,
        );
    }

    private static function request_estimate($request, $api_key, $sender_id)
    {
        $response = self::request(
            "POST",
            "/costs/v2",
            $api_key,
            $sender_id,
            [],
            $request,
        );
        if (!self::is_success($response) || !is_array($response["data"])) {
            throw new Exception(
                self::error_message($response["body"]) ?:
                "Ugyldig svar fra Profrakt ved prisestimat (kode " .
                    $response["code"] .
                    ")",
            );
        }
        return self::to_estimate($response["data"], $request);
    }

    // ---------------------------------------------------------- label print

    /**
     * Sends the label of an existing consignment to a cloud printer.
     *
     * @return array {code: int, body: string}
     * @throws Exception When Profrakt cannot be reached.
     */
    public static function print_consignment(
        $printer_id,
        $consignment_id,
        $api_key,
        $sender_id
    ) {
        $response = self::request(
            "POST",
            "/label-direct",
            $api_key,
            $sender_id,
            [],
            [
                "printerId" => (int) $printer_id,
                "consignments" => [(int) $consignment_id],
            ],
        );
        return ["code" => $response["code"], "body" => $response["body"]];
    }
}
