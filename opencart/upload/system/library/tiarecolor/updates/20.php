<?php
// кожен відтінок і кожен об'єм — окремий товар: своя сторінка й своя картка в каталозі; вибір відтінку чи об'єму на сторінці товару відкриває його товар
require_once(DIR_SYSTEM . 'library/tiarecolor/split.php');

return array(
	'title'  => '№20 від 29.12.2026: кожен відтінок і об\'єм — окремий товар',
	'tables' => TiarecolorSplit::TABLES,
	'run'    => function ($registry) {
		$db = $registry->get('db');
		$split = new TiarecolorSplit($registry);
		$ids = $split->run();

		// демо-фарба з макета: акція лише на 1.10 Blue Black, решта відтінків по 350 грн без акції
		$row = $db->query("SELECT product_id FROM `" . DB_PREFIX . "product` WHERE model = 'FAN-CC-100' LIMIT 1")->row;

		if ($row && isset($ids[(int)$row['product_id']])) {
			$retail = $db->query("SELECT value FROM `" . DB_PREFIX . "setting` WHERE store_id = '0' AND `key` = 'config_customer_group_id'")->row;
			$others = implode(',', array_diff($ids[(int)$row['product_id']], array((int)$row['product_id'])) ?: array(0));
			$db->query("UPDATE `" . DB_PREFIX . "product` p JOIN `" . DB_PREFIX . "product_special` s ON (s.product_id = p.product_id AND s.customer_group_id = '" . (int)$retail['value'] . "') SET p.price = s.price WHERE p.product_id IN (" . $others . ")");
			$db->query("DELETE FROM `" . DB_PREFIX . "product_special` WHERE customer_group_id = '" . (int)$retail['value'] . "' AND product_id IN (" . $others . ")");
		}

		// дві демо-маски Color Mask приховано ще в №18: у списках «часто купують» і в статтях — справжні маски тих самих кольорів
		foreach (array('FAN-COLOR-MASK-PINK' => '8008277760926', 'FAN-COLOR-MASK-COPPER' => '8008277760896') as $model => $ean) {
			$old = $db->query("SELECT product_id FROM `" . DB_PREFIX . "product` WHERE model = '" . $model . "' AND status = '0' LIMIT 1")->row;
			$new = $db->query("SELECT product_id FROM `" . DB_PREFIX . "product` WHERE model = '" . $ean . "' AND status = '1' LIMIT 1")->row;

			if ($old && $new) {
				$db->query("UPDATE IGNORE `" . DB_PREFIX . "product_related` SET related_id = '" . (int)$new['product_id'] . "' WHERE related_id = '" . (int)$old['product_id'] . "'");
				$db->query("UPDATE IGNORE `" . DB_PREFIX . "product_related` SET product_id = '" . (int)$new['product_id'] . "' WHERE product_id = '" . (int)$old['product_id'] . "'");
				$db->query("UPDATE IGNORE `" . DB_PREFIX . "article_related_product` SET product_id = '" . (int)$new['product_id'] . "' WHERE product_id = '" . (int)$old['product_id'] . "'");
			}
		}

		// у каталозі кожен об'єм — своєю карткою (Дизайн → «Тема Tiarecolor» → «Каталог і меню»)
		$row = $db->query("SELECT setting_id, value FROM `" . DB_PREFIX . "setting` WHERE store_id = '0' AND `key` = 'module_tiarecolor_settings' LIMIT 1")->row;
		$settings = $row ? json_decode($row['value'], true) : null;

		if (is_array($settings)) {
			$settings['volumes_one'] = 0;
			$db->query("UPDATE `" . DB_PREFIX . "setting` SET value = '" . $db->escape(json_encode($settings, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) . "' WHERE setting_id = '" . (int)$row['setting_id'] . "'");
		}

		if ($db->query("SHOW TABLES LIKE '" . $db->escape(str_replace('_', '\\_', DB_PREFIX . 'ocfilter_cache')) . "'")->num_rows) {
			$db->query("DELETE FROM `" . DB_PREFIX . "ocfilter_cache`");
		}
	}
);
