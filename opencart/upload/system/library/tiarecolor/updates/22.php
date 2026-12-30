<?php
// кабінет: ціни в давніх замовленнях не змінюються разом з каталогом, назви сторінок, захист стандартних форм OpenCart
return array(
	'title'  => '№22 від 30.12.2026: кабінет — ціни в давніх замовленнях, назви сторінок, захист форм, лист про новий відгук',
	'tables' => 'event setting',
	'run'    => function ($registry) {
		$db = $registry->get('db');

		// роздрібна ціна кожного товару на день замовлення; для вже оформлених замовлень — ціна на сьогодні
		$db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "tiarecolor_order_retail` (`order_id` int(11) NOT NULL, `product_id` int(11) NOT NULL, `price` decimal(15,4) NOT NULL DEFAULT '0.0000', PRIMARY KEY (`order_id`, `product_id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
		$db->query("INSERT IGNORE INTO `" . DB_PREFIX . "tiarecolor_order_retail` (order_id, product_id, price) SELECT op.order_id, op.product_id, p.price FROM `" . DB_PREFIX . "order_product` op JOIN `" . DB_PREFIX . "product` p ON (p.product_id = op.product_id)");

		$events = array(
			'catalog/model/checkout/order/addOrder/after'   => 'orderretail',
			'catalog/model/checkout/order/editOrder/after'  => 'orderretail',
			'catalog/controller/account/return/add/before'  => 'returnbefore',
			'catalog/model/account/customer/editPassword/after' => 'passwordchanged',
			'catalog/controller/account/login/before'       => 'formonly',
			'catalog/controller/account/register/before'    => 'formonly',
			'catalog/controller/account/forgotten/before'   => 'formonly',
			'catalog/controller/account/edit/before'        => 'formonly',
			'catalog/controller/information/contact/before' => 'formonly',
			'catalog/controller/checkout/register/save/before' => 'formonly'
		);

		foreach (array('login', 'register', 'reset', 'order', 'wishlist', 'edit', 'address', 'transaction') as $page) {
			$events['catalog/language/account/' . $page . '/after'] = 'langfix';
		}

		foreach ($events as $trigger => $method) {
			$action = 'extension/tiarecolor/event/' . $method;
			$db->query("DELETE FROM `" . DB_PREFIX . "event` WHERE code = 'tiarecolor' AND `trigger` = '" . $db->escape($trigger) . "' AND action = '" . $db->escape($action) . "'");
			$db->query("INSERT INTO `" . DB_PREFIX . "event` SET code = 'tiarecolor', `trigger` = '" . $db->escape($trigger) . "', action = '" . $db->escape($action) . "', status = '1', sort_order = '0'");
		}

		// новий відгук чекає перевірки — магазин отримує лист (Система → Налаштування → Пошта → «Сповіщення»)
		$row = $db->query("SELECT setting_id, value FROM `" . DB_PREFIX . "setting` WHERE store_id = '0' AND `key` = 'config_mail_alert' LIMIT 1")->row;
		$alert = $row ? json_decode($row['value'], true) : null;

		if (is_array($alert) && !in_array('review', $alert)) {
			$alert[] = 'review';
			$db->query("UPDATE `" . DB_PREFIX . "setting` SET value = '" . $db->escape(json_encode($alert)) . "' WHERE setting_id = '" . (int)$row['setting_id'] . "'");
		}
	}
);
