<?php

class Logistra_Robots_Utils
{

    public static function is_test()
    {
        $test_sites = apply_filters("logistra-robots-test-sites", array("192.168.99.100", "demo2.wildrobot.app", "localhost:8000"));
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
}
