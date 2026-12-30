<?php
/**
 * Аудит 30.12: перевірка залишку й ціни під час додавання в кошик (подія), тимчасові контакти й тестові тексти прибрано з сайту
 * (відгук і приклади відео вимкнено, а не видалено), дві розмиті обкладинки статей, об'єми у фільтрі — від меншого до більшого.
 * Повторний запуск нічого не псує.
 */
return array(
	'title'  => '№26 від 31.12.2026: залишки й ціни в кошику, порядок об’ємів у фільтрі, без тимчасових контактів і тестових текстів',
	'tables' => 'event setting review article tiarecolor_video ocfilter_filter_value',
	'run'    => function ($registry) {
		$db = $registry->get('db');

		// 1. «Купити»: товар без ціни або понад залишок у кошик не додається
		$trigger = 'catalog/controller/checkout/cart/add/before';
		$db->query("DELETE FROM `" . DB_PREFIX . "event` WHERE code = 'tiarecolor' AND `trigger` = '" . $trigger . "'");
		$db->query("INSERT INTO `" . DB_PREFIX . "event` SET code = 'tiarecolor', `trigger` = '" . $trigger . "', action = 'extension/tiarecolor/event/cartadd', status = '1', sort_order = '0'");

		// 2. тимчасові телефони й пошта (заглушки з макета) — прибрати; справжні, які вже внесли, лишаються
		foreach ($db->query("SELECT setting_id, value FROM `" . DB_PREFIX . "setting` WHERE `key` = 'module_tiarecolor_settings'")->rows as $row) {
			$settings = json_decode($row['value'], true);
			$text = is_string($settings);   // JSON у JSON — так його міг зберегти імпорт
			$settings = $text ? json_decode($settings, true) : $settings;

			if (!is_array($settings)) {
				continue;
			}

			$before = json_encode($settings);

			if (isset($settings['phones'])) {
				$settings['phones'] = array_values(array_filter((array)$settings['phones'], function ($phone) {
					return !preg_match('/^38(050|093)0000000$/', preg_replace('/\D/', '', (string)$phone));
				}));
			}

			if (isset($settings['email']) && in_array(strtolower(trim($settings['email'])), array('im.john.doe1996@gmail.com', 'hello@tiarecolor.ua'))) {
				$settings['email'] = '';
			}

			if (json_encode($settings) !== $before) {
				$value = json_encode($settings, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
				$db->query("UPDATE `" . DB_PREFIX . "setting` SET value = '" . $db->escape($text ? json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : $value) . "' WHERE setting_id = '" . (int)$row['setting_id'] . "'");
			}
		}

		// 3. тестові тексти: відгук, у якому лише слово «тест», і приклади відео — вимкнути
		foreach ($db->query("SELECT review_id, text FROM `" . DB_PREFIX . "review` WHERE status = '1'")->rows as $row) {
			if (preg_match('/^(?:тест|test)(?:[\s.,!]+(?:тест|test))*[\s.,!]*$/iu', trim(html_entity_decode($row['text'], ENT_QUOTES, 'UTF-8')))) {
				$db->query("UPDATE `" . DB_PREFIX . "review` SET status = '0' WHERE review_id = '" . (int)$row['review_id'] . "'");
			}
		}

		if ($db->query("SHOW TABLES LIKE '" . DB_PREFIX . "tiarecolor_video'")->num_rows) {
			$db->query("UPDATE `" . DB_PREFIX . "tiarecolor_video` SET status = '0' WHERE file LIKE 'catalog/tiarecolor/video/pryklad-%'");
		}

		// 4. дві обкладинки статей були дрібними й розмитими — ті самі сюжети у більшому розмірі
		if ($db->query("SHOW TABLES LIKE '" . DB_PREFIX . "article'")->num_rows) {
			foreach (array('termozakhyst-navishcho-pered-praskoiu' => 'termozakhysnyi-krem', 'masky-dlia-volossia-iak-chasto' => 'masky-dlia-volossia') as $old => $new) {
				if (is_file(DIR_IMAGE . 'catalog/tiarecolor/blog/' . $new . '.webp')) {
					$db->query("UPDATE `" . DB_PREFIX . "article` SET image = 'catalog/tiarecolor/blog/" . $new . ".webp' WHERE image = 'catalog/tiarecolor/blog/" . $old . ".webp'");
				}
			}
		}

		// 5. фільтр: об'єми й вага — від меншого до більшого (нові значення units.php уже ставить у цьому порядку)
		if ($db->query("SHOW TABLES LIKE '" . DB_PREFIX . "ocfilter_filter_value'")->num_rows) {
			require_once(DIR_SYSTEM . 'library/tiarecolor/units.php');

			foreach ($db->query("SELECT v.value_id, v.source, v.sort_order, MIN(d.name) AS name FROM `" . DB_PREFIX . "ocfilter_filter_value` v JOIN `" . DB_PREFIX . "ocfilter_filter_value_description` d ON (d.value_id = v.value_id AND d.source = v.source) WHERE v.source = '2' GROUP BY v.value_id, v.source, v.sort_order")->rows as $row) {
				$order = TiarecolorUnits::valueOrder($row['name']);

				if ($order && $order != (int)$row['sort_order']) {
					$db->query("UPDATE `" . DB_PREFIX . "ocfilter_filter_value` SET sort_order = '" . $order . "' WHERE value_id = '" . $db->escape($row['value_id']) . "' AND source = '2'");
				}
			}

			$db->query("DELETE FROM `" . DB_PREFIX . "ocfilter_cache`");
		}
	}
);
