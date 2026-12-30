<?php
// друга перевірка кабінетів: бонуси не списуються двічі, знижки цілими гривнями, замовлення за цінами майстра, статуси «Оброблено» й «Повернено»
return array(
	'title'  => '№23 від 30.12.2026: бонуси не списуються двічі, замовлення за цінами майстра, статуси «Оброблено» й «Повернено»',
	'tables' => 'event setting tiarecolor_page',
	'run'    => function ($registry) {
		$db = $registry->get('db');

		// чи оформлено замовлення за цінами майстра (NULL — давні замовлення: тоді за групою покупця в замовленні)
		$db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "tiarecolor_order_retail` (`order_id` int(11) NOT NULL, `product_id` int(11) NOT NULL, `price` decimal(15,4) NOT NULL DEFAULT '0.0000', PRIMARY KEY (`order_id`, `product_id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");

		if (!$db->query("SHOW COLUMNS FROM `" . DB_PREFIX . "tiarecolor_order_retail` LIKE 'master'")->num_rows) {
			$db->query("ALTER TABLE `" . DB_PREFIX . "tiarecolor_order_retail` ADD `master` tinyint(1) DEFAULT NULL");
		}

		// bonuscheck — перед листами про замовлення: у них має бути вже правильна сума
		foreach (array(
			array('catalog/model/checkout/order/addOrderHistory/before', 'bonuscheck', -1),
			array('catalog/model/checkout/order/addOrderHistory/after', 'payclose', 1),
			array('catalog/controller/account/address/delete/before', 'accredirect', 0),
			array('catalog/model/extension/total/coupon/getTotal/after', 'couponround', 0)
		) as $event) {
			$action = 'extension/tiarecolor/event/' . $event[1];
			$db->query("DELETE FROM `" . DB_PREFIX . "event` WHERE code = 'tiarecolor' AND `trigger` = '" . $db->escape($event[0]) . "' AND action = '" . $db->escape($action) . "'");
			$db->query("INSERT INTO `" . DB_PREFIX . "event` SET code = 'tiarecolor', `trigger` = '" . $db->escape($event[0]) . "', action = '" . $db->escape($action) . "', status = '1', sort_order = '" . (int)$event[2] . "'");
		}

		// Система → Налаштування → «Обробка замовлення»: у цих статусах товар знято із залишків, а бонуси — з балансу. За замовчуванням
		// OpenCart «Повернено» тут є, а «Оброблено» немає: перше не повертало б залишки й бонуси, а друге повертало б їх в оплаченому замовленні.
		$row = $db->query("SELECT setting_id, value FROM `" . DB_PREFIX . "setting` WHERE store_id = '0' AND `key` = 'config_processing_status' LIMIT 1")->row;
		$statuses = $row ? json_decode($row['value'], true) : null;

		if (is_array($statuses)) {
			$ids = array_map('intval', $statuses);
			sort($ids);

			// лише якщо список ще ніхто не змінював
			if ($ids === array(1, 2, 3, 5, 12)) {
				$db->query("UPDATE `" . DB_PREFIX . "setting` SET value = '" . $db->escape(json_encode(array('5', '1', '2', '15', '3'))) . "' WHERE setting_id = '" . (int)$row['setting_id'] . "'");
			}
		}

		// «Часті питання»: умова для цін майстра — якщо відповідь збережено в адмінці й не змінено
		$page = $db->query("SELECT data FROM `" . DB_PREFIX . "tiarecolor_page` WHERE page_key = 'faq'")->row;
		$old = 'ціни майстра відкриються автоматично.&lt;/p&gt;';

		if ($page) {
			$data = json_decode($page['data'], true);

			if (is_array($data) && strpos($page['data'], 'мінімум_майстра') === false) {
				array_walk_recursive($data, function (&$text) use ($old) {
					if (is_string($text)) {
						$text = str_replace($old, 'ціни майстра відкриються автоматично. Вони діють у замовленнях від {мінімум_майстра} за цінами майстра.&lt;/p&gt;', $text);
					}
				});
				$db->query("UPDATE `" . DB_PREFIX . "tiarecolor_page` SET data = '" . $db->escape(json_encode($data, JSON_UNESCAPED_UNICODE)) . "' WHERE page_key = 'faq'");
			}
		}
	}
);
