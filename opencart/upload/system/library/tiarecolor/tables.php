<?php
/** Tiarecolor — таблиці онлайн-оплат і доставки. Створюються самі, якщо оновлення бази (update-17.sql) ще не виконано. */
class TiarecolorTables {
	private static $done = false;

	public static function orders($db) {
		if (self::$done) {
			return;
		}

		self::$done = true;

		if ($db->query("SHOW TABLES LIKE '" . $db->escape(DB_PREFIX) . "tiarecolor\\_delivery'")->num_rows) {
			return;
		}

		$db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "tiarecolor_payment` (
			`payment_id` int(11) NOT NULL AUTO_INCREMENT,
			`order_id` int(11) NOT NULL,
			`service` varchar(16) NOT NULL DEFAULT '',
			`invoice_id` varchar(64) NOT NULL DEFAULT '',
			`page_url` varchar(255) NOT NULL DEFAULT '',
			`amount` int(11) NOT NULL DEFAULT '0',
			`status` varchar(16) NOT NULL DEFAULT 'new',
			`state` varchar(32) NOT NULL DEFAULT '',
			`paid` int(11) NOT NULL DEFAULT '0',
			`refunded` int(11) NOT NULL DEFAULT '0',
			`method` varchar(64) NOT NULL DEFAULT '',
			`error` varchar(255) NOT NULL DEFAULT '',
			`test` tinyint(1) NOT NULL DEFAULT '0',
			`date_added` datetime NOT NULL,
			`date_modified` datetime NOT NULL,
			`date_checked` datetime DEFAULT NULL,
			`date_paid` datetime DEFAULT NULL,
			PRIMARY KEY (`payment_id`),
			KEY `order_id` (`order_id`),
			KEY `invoice` (`service`,`invoice_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");

		$db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "tiarecolor_delivery` (
			`order_id` int(11) NOT NULL,
			`kind` varchar(16) NOT NULL DEFAULT '',
			`city_ref` varchar(36) NOT NULL DEFAULT '',
			`settlement_ref` varchar(36) NOT NULL DEFAULT '',
			`point_ref` varchar(36) NOT NULL DEFAULT '',
			`street` varchar(120) NOT NULL DEFAULT '',
			`house` varchar(20) NOT NULL DEFAULT '',
			`flat` varchar(20) NOT NULL DEFAULT '',
			`label` varchar(255) NOT NULL DEFAULT '',
			`weight` decimal(8,2) NOT NULL DEFAULT '0.00',
			`doc_number` varchar(20) NOT NULL DEFAULT '',
			`doc_ref` varchar(36) NOT NULL DEFAULT '',
			`doc_cost` decimal(10,2) NOT NULL DEFAULT '0.00',
			`doc_date` varchar(20) NOT NULL DEFAULT '',
			`date_modified` datetime NOT NULL,
			PRIMARY KEY (`order_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
	}
}
