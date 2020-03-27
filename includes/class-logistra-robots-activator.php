<?php

/**
 * Fired during plugin activation
 *
 * @link       https://wildrobot.app/logistra
 * @since      1.0.0
 *
 * @package    Logistra_Robots
 * @subpackage Logistra_Robots/includes
 */

/**
 * Fired during plugin activation.
 *
 * This class defines all code necessary to run during the plugin's activation.
 *
 * @since      1.0.0
 * @package    Logistra_Robots
 * @subpackage Logistra_Robots/includes
 * @author     Robertosnap <robertosnap+spam@pm.me>
 */
class Logistra_Robots_Activator
{

	/**
	 * Short Description. (use period)
	 *
	 * Long Description.
	 *
	 * @since    1.0.0
	 */
	public static function activate()
	{
		// self::logistra_robots_install_db();
	}

	private static function logistra_robots_install_db()
	{
		// global $wpdb;

		// $db_version = "0.0.1";
		// $table_name = $wpdb->prefix . 'logistraRobots';

		// $charset_collate = $wpdb->get_charset_collate();

		// $sql = "CREATE TABLE $table_name (
		// 	id mediumint(9) NOT NULL AUTO_INCREMENT,
		// 	time datetime DEFAULT '0000-00-00 00:00:00' NOT NULL,
		// 	name tinytext NOT NULL,
		// 	text text NOT NULL,
		// 	url varchar(55) DEFAULT '' NOT NULL,
		// 	PRIMARY KEY  (id)
		// ) $charset_collate;";

		// require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
		// dbDelta($sql);

		// add_option('logistraRobots_db_version', $db_version);
	}
}
