=== Freight Integration for Woocommerce & Logistra Cargonizer by WildRobot  ===
Contributors: robertosnap
Donate link: https://wildrobot.app
Tags: Cargonizer, Logistra, WildRobot, Frakt, Fraktguide, Bring, Postnord, Posten, helthjem, DHL Express, Schenker, Nor Lines, Ramberg Transport, Toten Transport
Requires at least: 5.1
Tested up to: 5.8
Stable tag: 5.3
WC requires at least: 3.0.0
WC tested up to: 5.6.0
License: GPLv2 or later
License URI: http://www.gnu.org/licenses/gpl-2.0.html

Logistra Cargonizer integration for Woocommerce. Freigt administration and print shipping labels from Woocommerce. Requires API key from Logistra that you can get here: https://logistra.no/

[DOCUMENTATION](https://intercom.help/robots-will-take-over-the-world-as/nb)

== Description ==

Complete freight and transport management for Norwegian e-commerce.

Features

* Shipping tracking URL in customer emails.
* Simple setup.
* Pick from 85 transporters, among Bring, Postnord, HeltHjem, DHL etc.
* Direct from Woocommerce to Printer.
* Let customer choose pickup point.
* Custom shipping method with free delivery, weight control and freight estimation with price surcharge.
* Support delivery to organizations.
* Schedule label prints.
* Schedule data transfers to transporters.
* Set specific printers and print intervals for individual freight methods.
* Automatically create return labels.
* Create return freight from order management.
* Print picklist on printer with [WooCommerce PDF Invoices & Packing Slips](https://nb.wordpress.org/plugins/woocommerce-pdf-invoices-packing-slips/)
* Override orders that require special handling.
* Bulk send orders.
* Bulk print orders.
* +++


== Installation ==

1. Upload plugin zip file thorugh the Wordpress admin interface.
1. Activate the plugin through the 'Plugins' menu in WordPress
1. Go into Woocommerce -> Settings -> Logistra and input you Logistra API key.
1. Register billing information to receive a 14 day trail.
1. Start sending orders from Woocommerce to Logistra either from Orders list (rememver to show actions) or from within the edit-order screen.

== Changelog ==

= 4.9.10 =
* FIX Weight calculation for logistra robots shipping method to be more compatible with 3pt plugins.

= 4.9.9 =
* FIX Certain invalid response from transporter when estimating freight would set cost to 0. Should now not happen if shipping has required estimation cost.

= 4.9.8 =
* FIX Could not add new card.

= 4.9.7-beta =
* FIX Parsing error when etimating freight: operand types: string + string

= 4.9.6-beta =
* FIX Remove duplicate warning labels.

= 4.9.5-beta =
* FIX Stricter product description trim for DHL Electronic invoice

= 4.9.5 =
* FIX Static call on picklist print.

= 4.9.4 =
* NEW Toggle freight method availability if one product has that class.

= 4.9.3 =
* FIX Fix where override window would close when choosing certain freight product.

= 4.9.2 =
* FIX Add logging to how freight method is choosen.

= 4.9.1 =
* FIX Set test sites bug.

= 4.9.0 =
* NEW Book DHL pickups from override delivery.
* FIX Problem parsing services in some different PHP enviorments. 

= 4.8.1 =
* NEW Delivering(sending) when order changes status to completed will now check if it has been delivered(sent) before and dont resend the order (in-memory check).
* FIX Adjust tax text on shipping method

= 4.8.0 =
* NEW Delivering(sending) when order changes status to completed will now check if it has been delivered(sent) before and dont resend the order.

= 4.7.4 =
* NEW MAJOR Toggle freight method availability based on product shipping class.

= 4.7.3 =
* FIX DHL Electronic invoice handle freight with no warning labels correctly.
* FIX DHL Eletronic invoice strip html from description

= 4.7.2 =
* NEW Added services postnord_temp_control and postnord_id_check.
* FIX Removed delete account as it led to unintended deletion.
* NEW Added link to documentation. 

= 4.7.1 =
* CHANGE Changed text on buttons and bulk send orders.

= 4.7.0 = 
* FIX Better PHP8 support
* NEW Fallback servicepartner.
* NEW FreightMethod hide if order value is below.

= 4.6.0 = 
* NEW / FIX New logic to find correct time. Please check your transfer and print times after this update.
* NEW Helthjem now requires shopId and transportProduct in service partner request. 

= 4.5.0 = 
* NEW Send orders to transport will now NOT print allready printed orders. 

= 4.4.5 = 
* FIX dhl_express_lithium_ion_pi967ii indicator if warning label with "lithium", "ion", "pi967ii" is added.
* FIX spelling. 

= 4.4.4 = 
* ADD New properties to Electronic invoice with DHL.
* FIX Properly resolve unit value in Electronic invoice.

= 4.4.3 = 
* FIX Adjusted address1 in freight method.

= 4.4.2 = 
* FIX Export code not properly parsed for consignment

= 4.4.1 = 
* FIX DHL Electronic invoice properly resolves parent product description for variable products.
* NEW More services supported for freight estimation.
* FIX Better error messages

= 4.4.0 = 
* FIX DHL Electronic invoice now tries shipping descriptionm short description then long description to find product description for Eletronic invoice.

= 4.3.1 = 
* FIX DHL Electronic invoice for variants will now inherit parent product international shipping information.

= 4.3.0 = 
* FIX Properly strip emojis etc. from customer messages to orders.

= 4.2.5 = 
* ADD Possible to create "Hovedsending" (for Home small transport products) from override order.

= 4.2.4 =
* FIX php8 competability when parse_value from fronend.

= 4.2.3 =
* ADD new filter for consignee phone apply_filters('logistra_robots_parts_cosignee_phone', $order->get_billing_phone(), $orderId)

= 4.2.2 =
* FIX array_key_exist on object in class logistra options.

= 4.2.1 =
* FIX Added check for valid termsOfDelivery
* ADD New filter to override termsOfDelivery, apply_filters("logistra-robots-consignment-terms-of-delivery", $termsOfDelivery)

= 4.2.0 =
* ADD Can now also map up shipping methods not handled by other zones.

= 4.1.4 =
* FIX Disabled freight methods will not show in Logistra settings mapping.
* ADD Electronic invoice product warning labels is now a tag list. 
* FIX Electronic invoice countries properly displays all countries.

= 4.1.3 =
* FIX export settings json parse error

= 4.1.2 =
* FIX Cache problem customer number export settings.

= 4.1.1 =
* FIX Properly deletes all relations.
* NEW Added DHL Eletronic invoice support.

= 4.1.0 =
* BREAKING Freight method will now use your Woocommerce weight unit when calculating weight on Logistra Robots Freight method. If you use anything but KG for Woocommerce weight, you WILL NEED to change your values in the freight method.

= 4.0.6 =
* FIX Freight method now properly displays what units the weight or currency will be denomitated inn.
* NEW Possibility too sett free freight if weight is under certain value.

= 4.0.5-beta =
* FIX Resetting Wildrobot api key

= 4.0.4-beta =
* ADDED Not sending package dimensions by default. New setting in general settings to turn on/off sending dimesions (width, heigh, lengt) to Cargonizer.
* ADDED Shows Cargonizer NET estimate in order notes.


= 4.0.3-beta =
* FIX Not modifying packing slips when picklist not activated.

= 4.0.2-beta =

* FIX Printer settings errors
* FIX Error with override dimensions

= 4.0.1-beta =

* Fix apikey display.

= 4.0.0-beta =
* BREAKING changes in this update. Will require a migration script to run. Backup your data before upgrading.
* Added filter for email tracking URL apply_filters("logistra-robots-freight-track-email-field", $tracking_field, $fields, $sent_to_admin, $order)
* CHANGED Overide freight  now calculates from your woocommerce base dimesion unit and converts this to Logistra dimension unit.
* ADDED Overide freight possibility to add multiple collies, with their own measurements.
* CHANGED Billing interface.
* ADDED Billing possility to add custom montly limit.
* ADDED Billing possibility to change card.
* PERFORMANCE Multiple performance enhancements.
* ADDED New pickuppoint select in checkout. Better compatabilties with themes and can be customized with templates.

= 3.6.2 =
* Fix Return email label to customers.

= 3.6.1 =
* Fix so packing slip style does not interfer with default style when not used for freight print.

= 3.6.0 =
* NEW You can now print picklist on label printer. It will include both a picklist and a QRcode. The QRcode can be scanned with a mobile to fullfill the order 
and thereby create a freight label (Must be configured in settings). Requires the free plugin https://nb.wordpress.org/plugins/woocommerce-pdf-invoices-packing-slips/

= 3.5.9 =
* NEW Added possiblity to set custom order status after processing order delivery.
* FIX invoice list scroll

= 3.5.8 =
* Added service bring2_personal_delivery

= 3.5.7 =
* NEW Calculate dimensions based on multiple packages.

= 3.5.6 =
* FIX DHL order amount tax

= 3.5.5 =
* NEW Support for Bring priority service.

= 3.5.4 =
* FIX Admin check message, now properly displays only when user missing manage_options capability. 

= 3.5.3 =
* NEW Added paid by customer nr as setting on DHL international. 

= 3.5.2 =
* Fix for freight estimate caching.

= 3.5.1 =
* Fix payment page.

= 3.5.0 =
* NEW Logistra Robots freight method has setting for setting cost to 0 when users add free freight coupon.
* NEW Logistra Robots freight method has setting for debugging freight estimatation calculation.
* NEW Logistra Robots freight method has setting doing volume calculation in freight estimation.
* FIX Changed weight and volume normalization in freight estimation.
* NEW Added general option to calculate volume for all shipments connected to orders.

= 3.4.3 = 
* Added notification when user does not seem to have admin rights.
* Fixed style issues.

= 3.4.2 = 
* NEW Added consignment consignee filters
= 3.4.1 =
* FIX Possible case where freight estimation remove freight mehod would not actual remove the option on API request fail.

= 3.4.0
* FIX Freight estimation: Removed volume calculation because it will often give wrong results when there is no shipping box calulation. 
* CHANGE Add admin email for customer ordered customer returns.

= 3.3.6 =
* FIX Bug where deliveryTerm whould not show updated value in dropdown.

= 3.3.5 =
* FIX Bug when updating freight products

= 3.3.4 =
* FIX Freight estimation - Rouding when tax are applied. 
* FIX Freight estimation caching - New way to generate hash. 

= 3.3.3 =
* Fix fallback for orders without country.

= 3.3.2 =
* FIX bug where actual freight relation would not be used if fallback was set.
* FIX Bug in handle consignee country.
* NEW International shipping with DHL Express Worldwide. Add delivery terms on deliveries and will automatically add customs value and currency.

= 3.3.1 =
* FIX User defined printer now properly saves its value on the user, not requiering admin rights. Privious connected printers to user will need to be reconnected. 

= 3.3.0 =
* NEW Logistra Robots freight method now has feature to estimate freight cost based on API-call for cost estimation. 
* NEW Freight estimation: Add fixed sum to estimated freight cost.
* NEW Freight estimation: Add % sum to estimated freight cost.
* NEW Freight estimation: Hide freight methods which could not be estimated.
* NEW Freight estimation: Round freight cost estimation to nearest 9.

= 3.2.4 =
* FIX Not working fallback in some cases where freight method is set.

= 3.2.3 =
* FIX Better colors on button to see if an order has been shipped.

= 3.2.2 =
* NEW Added logistra-robots-send-order hook that accepts orderId to send orders.
* FIX Return on orders with services that was not applicable for the return consignment is now fixed. 

= 3.2.1 =
* Fix Bug after upgrade in override delivery.

= 3.2.0 =
* NEW Option on deliveries to print return shipping labels automatically when sending orders. Then put that label into package and use if needed.
* FIX Error for some transport products that required phone number on consignee object.
* FIX Text inn general settings.
* NEW Option in print settings to let user set a spesific printer connected to their user for all their deliveries.

= 3.0.14 =
* FIX Parsing of weight integer

= 3.0.13 =
* FIX Parsing of volume integer

= 3.0.12 =
* PERFORMANCE cached transportProducts and printers in client for better performance in concurrent components requst.

= 3.0.11 =
* FIX bug where transport products would not show when having many shipping methods.

= 3.0.10 =
* FIX standard override packages is now 1.
* PERFORMANCE Return order module.
* FEATURE If order has freight method, suggest it when overriding.

= 3.0.9 =
* ADD Possibility to use a fallback freight product for orders that dont have freight method etc. Turn it on in settings and congigure the fallback option in freightmethod and freightproduct relation. 

= 3.0.8 = 
* FIX removed console logging
* ADD Order defaults (and espcially weight) should now propegate to override order settings.
* ADD If weight order default found, will suggest it override.
* PERFORMANCE Optimized ajax request affecting freight method configuration.

= 3.0.7 = 
* Fix escape order input that made some order not sendable.

= 3.0.6 = 
* Fix error with override and possiblity to override from something without shipping method and service partner.

= 3.0.5 = 
* Fix error with error message on send order.

= 3.0.4 =
* Fix printers cache did not update

= 3.0.3 =
* CHANGE filter logistra_robots_parts_cosignee_country now also returns shipping (or billing if shipping does not exist)
* Removed Phone from consignee so numbers wont turn up twice on labels.

= 3.0.2 =
* FIX Parsing billing order data properly if shipping data is not present.
* FIX order number display.
* FIX logic error for overriding pickuppoint.

= 3.0.1 =
* FIX removed text in pickup selecter
* added translation file
* FIX where users would not be able to update apikey or sender.
* FIX incorret display of logistra packages.

= 3.0.0 =
* FIX select printer
* BREAKING CHANGE: Services connected to your transport settings must be reconfigured.
* BREAKING CHANGE: Removed support for Woocoomerce older than 2.5, which released in 2016. Shipping zones are here to stay.
* BREAKING CHANGE filter: logistra_robots_parts_cosignee_country now returns orderId, instead of Order object.
* Clearer saving in settings
* Override freight has been recreated with many new options for overriding av specific order.
* Pickup point selector for cart and checkout has been rewritten.
* Many improvements to setting page.
* Booking request now available to set as a service both on freight product relations and in override order.
* See your account information with Logistra and remaining consignments.
* Added agreementterms
* Add addon modules. 
* Addon module, customer return. Let customers create return on their own orders and print labels.
* Reduced size of js files
* Supports custom woocommerce weight units.

= 2.5.5 =
* FIX print select

= 2.5.4 =
* Fix texts

= 2.5.3 =
* Fix printer select 
* Fix order buttons

= 2.5.2 =
* Fix customer return

= 2.5.1 =
* FIX DHL format consignment without consignee

= 2.5.0 =
* Upgraded modules.
* ADD customer return addon.
* FIX Dont send customer number for guest to Cargonizer.

= 2.4.0 =
* FIX Text in readme.

= 2.3.1 =
* Fixed buttons to woopress admin style

= 2.3.0 =
* FIX volume calculation
* ADD option to turn on off email tracking. Default ON
* ADD Hide freight metode over certain treshhold value.
* ADD option to turn on free freight notice
* ADD option to set a almost free freight notice with shop link.
* FIX CAREFUL! Stores must check their calculation after applying update. Calculation of order value for Logistra Wildrobots free treshhold and max value. Should now be easier to set free treshhold and max value. 

= 2.2.2 =
* ADD Volume calculation
* ADJUST title and helt text shipping method.
* ADD possibility to manual printing (without direct print)
* ADJUST only show 5 latest deliveryPoints.

= 2.2.1 =
* Fix override service

= 2.2.0 =
* Fixed log messages
* Refacotred consignment generation
* Fixed bug where transfers setting would not be respected

= 2.1.6 =
* Support flatsome checkout and cart for delivery point picker.
* Delivery point picker will now not show when no delivery point is needed or required.
* Optimizations to querys done from cart and checkout for delivery point picker.
* Styled tracking url in emails.
* Added more functionality to override freight. Now you can set number of packages, a spesific weight and dimensions.
* Refactor for consignment generation
* Better error handling bulk.

= 2.1.5 =
* Fixed typings
* Fixed bug with one service on a transport agreement
* Changed hook order processing orders so tracking url is added.

= 2.1.4 =
* Fix for message when adding free freight.

= 2.1.3 =
* Dont show cancle when sub is cancled.
* Fix where services was not added
* Added shipping method for handling based on weight and order value.
* Notifications in cart and checkout for this shipping methods

= 2.1.2 =
* Removed transport description from
* Added more services

= 2.1.1 =
* Fixed bug where services would not display in relation when only one.

= 2.1.0 =
* Removed not used services and added bring2_parcel_pickup_point and pose_pa_doren.
* Comptability with new Bring changes
* Better loggging
* Changed some labels
* Render bug when relating shipping methods with transport products
* Now shows more info on which transport product that has been used for shipping method.
* Added possibility to zero out freight relations
* Added bulk send order functionality

= 2.0.8 =
* Fix logs display

= 2.0.7 =
* Added logging
* Added plausible fix to not require transport agreement for overriden orders.

= 2.0.6 =
* Added default country code to "NO" (NORWAY) when sending orders and nothign specsified.
* Added logging

= 2.0.5 =
* Added freight booking manual activation

= 2.0.4 =
* Fixed better handlign of tabel rate if useing if but not integrating it.
* Fixed order meta getters.

= 2.0.3 =
* Fix for table rates with empty label. Should not show up.
* Added setting to control table rates on each line or as a sum.

= 2.0.2 =
* Fixed smaller order list buttons

= 2.0.1 =
* Fix where UI bugs when no transport agreements.

= 2.0.0 =
* Backend rewritten
* Frontend rewritten with React hooks.
* Restarted changelog, many new features.
* Added general option to send freight on complete.
* Added return address
* Simple Shipping rate plugin from Woocommerce support
* Added advanced setting

= 1.1.8 =
* Fixed properly scoping css admin.

= 1.1.7 =
* Adjusted order action buttons.
* Scoped css

= 1.1.6 =
* Fix bug with printing.


= 1.1.5 =
* New service point picker frontend
* Changed labels for settings
* Added a recovery method for auth
* Change order buttons design
* Added cache for service partners.
* Encodeing

= 1.1.4 =
* Fix for printers, get all by multiple senders.

= 1.1.3 =
* Optimizations

= 1.1.2 =
* Optimizations

= 1.1.1 =
* Added log.
* Changed servicepicker to a popup.
* Many UX optmizations.

= 1.1.1 =
* Fixed some translations.

= 1.1.0 =
* Release - started changelog
