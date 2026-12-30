<?php
// ціни майстра є майже в кожного товару: «Акції» для майстра — лише товари, на які діє акція
return array(
	'title'  => '№24 від 30.12.2026: сторінка «Акції» для майстра — лише товари з акцією',
	'tables' => 'event',
	'run'    => function ($registry) {
		$db = $registry->get('db');

		foreach (array('getProductSpecials', 'getTotalProductSpecials') as $method) {
			$trigger = 'catalog/model/catalog/product/' . $method . '/after';
			$db->query("DELETE FROM `" . DB_PREFIX . "event` WHERE code = 'tiarecolor' AND `trigger` = '" . $db->escape($trigger) . "'");
			$db->query("INSERT INTO `" . DB_PREFIX . "event` SET code = 'tiarecolor', `trigger` = '" . $db->escape($trigger) . "', action = 'extension/tiarecolor/event/specials', status = '1', sort_order = '0'");
		}
	}
);
