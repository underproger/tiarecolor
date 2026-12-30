<?php
/**
 * Tiarecolor — торгові одиниці: товар зі своїм штрихкодом, ціною закупівлі й фото.
 *
 *   - кожен відтінок — окремий товар; відтінки одного товару поєднує поле «Відтінок» (tiarecolor_product.shade): решта назви в них однакова;
 *   - таблиця tiarecolor_unit: товар (option_value_id = 0) → штрихкод, закупівля в EUR, назва фото з таблиці, фото відтінку.
 *     Рядки з option_value_id > 0 — відтінки, які в адмінці додали опцією одного товару;
 *   - ціни в гривні: закупівля × курс × (1 + націнка). Ціна, яку змінили вручну, при перерахунку лишається;
 *   - фото з архіву впізнаються за штрихкодом, артикулом, назвою з колонки «Файл фото» або назвою товару;
 *   - фільтри каталогу (OCFilter) доповнюються характеристиками нових товарів.
 *
 * Використовують імпорт з Excel (адмінка) і вітрина (штрихкод і фото обраного відтінку).
 */
class TiarecolorUnits {
	const PHOTO_DIR = 'catalog/tiarecolor/products/';

	private $db;
	private $config;
	private $lang;
	private $values = array();    // option_id → назва в нижньому регістрі → option_value_id
	private $attributes = null;   // attribute_id → назва в нижньому регістрі
	private $index = null;        // за чим упізнавати фото

	public function __construct($registry) {
		$this->db = $registry->get('db');
		$this->config = $registry->get('config');
		$this->lang = (int)$this->config->get('config_language_id');
	}

	/* ====================================================================== Таблиця */
	public function table() {
		static $ready = false;

		if ($ready) {
			return;
		}

		$ready = true;
		$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "tiarecolor_unit` (`unit_id` int(11) NOT NULL AUTO_INCREMENT, `product_id` int(11) NOT NULL, `option_value_id` int(11) NOT NULL DEFAULT '0', `ean` varchar(32) NOT NULL DEFAULT '', `purchase` decimal(15,4) NOT NULL DEFAULT '0.0000', `photo` varchar(255) NOT NULL DEFAULT '', `image` varchar(255) NOT NULL DEFAULT '', PRIMARY KEY (`unit_id`), UNIQUE KEY `unit` (`product_id`,`option_value_id`), KEY `ean` (`ean`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
	}

	/** Одиниці товару: option_value_id → рядок таблиці */
	public function units($product_id) {
		$out = array();

		foreach ($this->db->query("SELECT * FROM `" . DB_PREFIX . "tiarecolor_unit` WHERE product_id = '" . (int)$product_id . "' ORDER BY unit_id")->rows as $row) {
			$out[(int)$row['option_value_id']] = $row;
		}

		return $out;
	}

	/** Записати лише передані поля (ean, purchase, photo, image); true — щось змінилось */
	public function save($product_id, $option_value_id, $data) {
		$now = $this->db->query("SELECT * FROM `" . DB_PREFIX . "tiarecolor_unit` WHERE product_id = '" . (int)$product_id . "' AND option_value_id = '" . (int)$option_value_id . "'")->row;
		$set = array();

		$now = $now ? $now : array('ean' => '', 'photo' => '', 'image' => '', 'purchase' => 0);

		foreach (array('ean' => 32, 'photo' => 255, 'image' => 255) as $field => $max) {
			if (isset($data[$field]) && $now[$field] !== utf8_substr((string)$data[$field], 0, $max)) {
				$set[] = $field . " = '" . $this->db->escape(utf8_substr((string)$data[$field], 0, $max)) . "'";
			}
		}

		if (isset($data['purchase']) && abs((float)$now['purchase'] - (float)$data['purchase']) > 0.00005) {
			$set[] = "purchase = '" . (float)$data['purchase'] . "'";
		}

		if (!$set) {
			return false;
		}

		$this->db->query("INSERT INTO `" . DB_PREFIX . "tiarecolor_unit` SET product_id = '" . (int)$product_id . "', option_value_id = '" . (int)$option_value_id . "', " . implode(', ', $set) . " ON DUPLICATE KEY UPDATE " . implode(', ', $set));

		return true;
	}

	public function delete($product_id) {
		$this->db->query("DELETE FROM `" . DB_PREFIX . "tiarecolor_unit` WHERE product_id = '" . (int)$product_id . "'");
	}

	/** Товар за штрихкодом: 0 — немає */
	public function byEan($ean) {
		if ($ean === '') {
			return 0;
		}

		$row = $this->db->query("SELECT u.product_id FROM `" . DB_PREFIX . "tiarecolor_unit` u JOIN `" . DB_PREFIX . "product` p ON (p.product_id = u.product_id) WHERE u.ean = '" . $this->db->escape($ean) . "' LIMIT 1")->row;

		if (!$row) {
			$row = $this->db->query("SELECT product_id FROM `" . DB_PREFIX . "product` WHERE ean = '" . $this->db->escape($ean) . "' OR model = '" . $this->db->escape($ean) . "' OR sku = '" . $this->db->escape($ean) . "' LIMIT 1")->row;
		}

		return $row ? (int)$row['product_id'] : 0;
	}

	/** Штрихкод відтінку → array(ID товару, назва відтінку); штрихкод товару без відтінків або невідомий — null */
	public function shadeOf($ean) {
		if ($ean === '') {
			return null;
		}

		$row = $this->db->query("SELECT u.product_id, ovd.name FROM `" . DB_PREFIX . "tiarecolor_unit` u JOIN `" . DB_PREFIX . "option_value_description` ovd ON (ovd.option_value_id = u.option_value_id AND ovd.language_id = '" . $this->lang . "') JOIN `" . DB_PREFIX . "product_option_value` pov ON (pov.product_id = u.product_id AND pov.option_value_id = u.option_value_id) WHERE u.ean = '" . $this->db->escape($ean) . "' LIMIT 1")->row;

		return $row ? array((int)$row['product_id'], html_entity_decode($row['name'], ENT_QUOTES, 'UTF-8')) : null;
	}

	/* ====================================================================== Відтінки */
	/** Опція «Відтінок»; немає — створюється */
	public function shadeOption($create = true) {
		static $id = null;

		if ($id) {
			return $id;
		}

		$row = $this->db->query("SELECT o.option_id FROM `" . DB_PREFIX . "option` o JOIN `" . DB_PREFIX . "option_description` od ON (od.option_id = o.option_id) WHERE od.name LIKE 'Відтінок%' ORDER BY o.option_id LIMIT 1")->row;

		if ($row) {
			return $id = (int)$row['option_id'];
		}

		if (!$create) {
			return 0;
		}

		$this->db->query("INSERT INTO `" . DB_PREFIX . "option` SET type = 'radio', sort_order = '1'");
		$id = (int)$this->db->getLastId();

		foreach ($this->languages() as $language_id) {
			$this->db->query("INSERT INTO `" . DB_PREFIX . "option_description` SET option_id = '" . $id . "', language_id = '" . $language_id . "', name = 'Відтінок'");
		}

		return $id;
	}

	private function shadeValue($option_id, $name, $create = true) {
		if (!isset($this->values[$option_id])) {
			$this->values[$option_id] = array();

			foreach ($this->db->query("SELECT ovd.option_value_id, ovd.name FROM `" . DB_PREFIX . "option_value_description` ovd WHERE ovd.option_id = '" . (int)$option_id . "' AND ovd.language_id = '" . $this->lang . "' ORDER BY ovd.option_value_id DESC")->rows as $row) {
				$this->values[$option_id][self::key($row['name'])] = (int)$row['option_value_id'];
			}
		}

		$key = self::key($name);

		if (isset($this->values[$option_id][$key])) {
			return $this->values[$option_id][$key];
		}

		if (!$create) {
			return 0;
		}

		$this->db->query("INSERT INTO `" . DB_PREFIX . "option_value` SET option_id = '" . (int)$option_id . "', image = '', sort_order = '" . (int)self::shadeOrder($name) . "'");
		$id = (int)$this->db->getLastId();

		foreach ($this->languages() as $language_id) {
			$this->db->query("INSERT INTO `" . DB_PREFIX . "option_value_description` SET option_value_id = '" . $id . "', language_id = '" . $language_id . "', option_id = '" . (int)$option_id . "', name = '" . $this->db->escape(htmlspecialchars(utf8_substr($name, 0, 128), ENT_COMPAT, 'UTF-8')) . "'");
		}

		return $this->values[$option_id][$key] = $id;
	}

	/** «Фарба X, 100 мл» → array('Фарба X', ', 100 мл'); об'єму в кінці назви немає — array(назва, '') */
	public static function splitVolume($name) {
		return preg_match('/^(.+?)(\s*,\s*\d+(?:[.,]\d+)?\s*(?:мл|л|гр|г|кг|шт|ml|l|g|kg)\.?)\s*$/iu', (string)$name, $m) ? array($m[1], $m[2]) : array(trim((string)$name), '');
	}

	/** Назва без відтінку, що стоїть у її кінці чи на початку: «Фарба X 7.4» і «7.4» → «Фарба X»; відтінку там немає — null */
	public static function withoutShade($name, $shade) {
		$shade = preg_quote(preg_replace('/\s+/u', ' ', trim((string)$shade)), '/');

		foreach ($shade === '' ? array() : array('/^(.*\S)\s+' . $shade . '$/iu', '/^' . $shade . '\s+(\S.*)$/iu') as $pattern) {
			if (preg_match($pattern, preg_replace('/\s+/u', ' ', trim((string)$name)), $m)) {
				return rtrim($m[1], ' ,');
			}
		}

		return null;
	}

	/** Назва товару-відтінку: «Фарба X, 100 мл» і «7.4» → «Фарба X 7.4, 100 мл»; відтінок уже в назві — без змін */
	public static function shadeName($name, $shade) {
		list($base, $volume) = self::splitVolume($name);
		$shade = preg_replace('/\s+/u', ' ', trim((string)$shade));

		return $shade === '' || self::withoutShade($base, $shade) !== null ? $base . $volume : $base . ' ' . $shade . $volume;
	}

	/** Адреса сторінки товару-відтінку: назву довгого товару скорочено, а відтінок і об'єм у кінці є завжди */
	public static function shadeSlug($name, $shade) {
		require_once(DIR_SYSTEM . 'library/tiarecolor/prose.php');
		list($base, $volume) = self::splitVolume($name);
		$family = self::withoutShade($base, $shade);

		return trim(TiarecolorProse::slug($family !== null ? $family : $base) . '-' . TiarecolorProse::slug(trim($shade) . ' ' . $volume), '-');
	}

	/** Порядок відтінків: спершу за рівнем (1, 2 … 12), потім за тоном (0, 00, 01, 1, 10 …); назви без номера — в кінці */
	public static function shadeOrder($name) {
		$name = trim(html_entity_decode((string)$name, ENT_QUOTES, 'UTF-8'));

		if (!preg_match('/^(\d{1,3})(?:[\/.,\-](\d{1,4}))?/u', $name, $m)) {
			return 9000000;
		}

		$tone = 0;

		for ($i = 0; $i < 4; $i++) {
			$tone = $tone * 11 + (isset($m[2][$i]) ? (int)$m[2][$i] + 1 : 0);
		}

		return min(999, (int)$m[1]) * 8000 + (int)($tone / 2);
	}

	/**
	 * Відтінки товару: $shades — список array(name, ean, purchase, photo, image, quantity|null, price|null); price — повна ціна відтінку.
	 * Відтінки, яких немає у списку, лишаються. true — щось змінилось.
	 */
	public function setShades($product_id, $shades, $quantity = null) {
		$product_id = (int)$product_id;
		$option_id = $this->shadeOption();
		$changed = false;
		$stock = false;   // залишок відтінків змінився — перерахувати й залишок товару
		$row = $this->db->query("SELECT product_option_id FROM `" . DB_PREFIX . "product_option` WHERE product_id = '" . $product_id . "' AND option_id = '" . $option_id . "' LIMIT 1")->row;

		if ($row) {
			$product_option_id = (int)$row['product_option_id'];
		} else {
			$this->db->query("INSERT INTO `" . DB_PREFIX . "product_option` SET product_id = '" . $product_id . "', option_id = '" . $option_id . "', value = '', required = '1'");
			$product_option_id = (int)$this->db->getLastId();
			$changed = true;
		}

		$now = $this->values_of($product_id, $option_id);

		foreach ($shades as $shade) {
			$value_id = $this->shadeValue($option_id, $shade['name']);
			$count = isset($shade['quantity']) ? (int)$shade['quantity'] : null;

			if (!isset($now[$value_id])) {
				$this->db->query("INSERT INTO `" . DB_PREFIX . "product_option_value` SET product_option_id = '" . $product_option_id . "', product_id = '" . $product_id . "', option_id = '" . $option_id . "', option_value_id = '" . $value_id . "', quantity = '" . (int)($count === null ? $quantity : $count) . "', subtract = '1', price = '0', price_prefix = '+', points = '0', points_prefix = '+', weight = '0', weight_prefix = '+'");
				$changed = $stock = true;
			} elseif ($count !== null && $count !== (int)$now[$value_id]['quantity']) {
				$this->db->query("UPDATE `" . DB_PREFIX . "product_option_value` SET quantity = '" . $count . "' WHERE product_option_value_id = '" . (int)$now[$value_id]['product_option_value_id'] . "'");
				$changed = $stock = true;
			}

			$changed = $this->save($product_id, $value_id, array_intersect_key($shade, array('ean' => 1, 'purchase' => 1, 'photo' => 1, 'image' => 1))) || $changed;
		}

		// повні ціни відтінків у файлі: база — найменша, решта — доплатою
		$prices = array();

		foreach ($shades as $shade) {
			if (isset($shade['price'])) {
				$prices[$this->shadeValue($option_id, $shade['name'])] = (float)$shade['price'];
			}
		}

		if ($prices) {
			$changed = $this->surcharges($product_id, $prices) || $changed;
		}

		if ($stock) {
			$this->db->query("UPDATE `" . DB_PREFIX . "product` SET quantity = (SELECT COALESCE(SUM(quantity), 0) FROM `" . DB_PREFIX . "product_option_value` WHERE product_id = '" . $product_id . "' AND option_id = '" . $option_id . "') WHERE product_id = '" . $product_id . "'");
		}

		return $changed;
	}

	private function values_of($product_id, $option_id) {
		$out = array();

		foreach ($this->db->query("SELECT * FROM `" . DB_PREFIX . "product_option_value` WHERE product_id = '" . (int)$product_id . "' AND option_id = '" . (int)$option_id . "'")->rows as $row) {
			$out[(int)$row['option_value_id']] = $row;
		}

		return $out;
	}

	/* Доплати відтінків до найменшої ціни: option_value_id → повна ціна */
	private function surcharges($product_id, $prices) {
		$changed = false;
		$base = min($prices);

		foreach ($this->values_of($product_id, $this->shadeOption()) as $value_id => $row) {
			$plus = isset($prices[$value_id]) ? $prices[$value_id] - $base : null;

			if ($plus !== null && (abs($plus - (float)$row['price']) > 0.0001 || $row['price_prefix'] != '+')) {
				$this->db->query("UPDATE `" . DB_PREFIX . "product_option_value` SET price = '" . (float)$plus . "', price_prefix = '+' WHERE product_option_value_id = '" . (int)$row['product_option_value_id'] . "'");
				$changed = true;
			}
		}

		return $changed;
	}

	/** Відтінки товару для Excel: list(назва, штрихкод, закупівля, доплата, кількість, фото) */
	public function shades($product_id = 0) {
		$out = array();
		$option_id = $this->shadeOption(false);

		if (!$option_id) {
			return $out;
		}

		foreach ($this->db->query("SELECT pov.product_id, pov.option_value_id, pov.quantity, pov.price, pov.price_prefix, ovd.name, u.ean, u.purchase, u.photo, u.image FROM `" . DB_PREFIX . "product_option_value` pov JOIN `" . DB_PREFIX . "option_value` ov ON (ov.option_value_id = pov.option_value_id) JOIN `" . DB_PREFIX . "option_value_description` ovd ON (ovd.option_value_id = pov.option_value_id AND ovd.language_id = '" . $this->lang . "') LEFT JOIN `" . DB_PREFIX . "tiarecolor_unit` u ON (u.product_id = pov.product_id AND u.option_value_id = pov.option_value_id) WHERE pov.option_id = '" . $option_id . "'" . ($product_id ? " AND pov.product_id = '" . (int)$product_id . "'" : '') . " ORDER BY pov.product_id, ov.sort_order, pov.product_option_value_id")->rows as $row) {
			$out[(int)$row['product_id']][] = $row;
		}

		return $product_id ? (isset($out[$product_id]) ? $out[$product_id] : array()) : $out;
	}

	/* ====================================================================== Ціни із закупівлі */
	/** Курс і націнки: rate, retail, master (null — не вказано), round */
	public function prices() {
		$out = array();

		foreach (array('rate', 'retail', 'master', 'round') as $key) {
			$value = $this->config->get('tiarecolor_prices_' . $key);
			$out[$key] = $value === null || $value === '' ? null : (float)$value;
		}

		$out['round'] = in_array((int)$out['round'], array(1, 5, 10), true) ? (int)$out['round'] : 1;

		return $out;
	}

	public function savePrices($values) {
		$this->db->query("DELETE FROM `" . DB_PREFIX . "setting` WHERE store_id = '0' AND code = 'tiarecolor_prices'");

		foreach (array('rate', 'retail', 'master', 'round') as $key) {
			$value = isset($values[$key]) && $values[$key] !== null ? (string)$values[$key] : '';
			$this->db->query("INSERT INTO `" . DB_PREFIX . "setting` SET store_id = '0', code = 'tiarecolor_prices', `key` = 'tiarecolor_prices_" . $key . "', value = '" . $this->db->escape($value) . "', serialized = '0'");
			$this->config->set('tiarecolor_prices_' . $key, $value);
		}
	}

	/** Чи вистачає даних, щоб рахувати ціни */
	public function ready() {
		$p = $this->prices();

		return $p['rate'] > 0 && $p['retail'] !== null;
	}

	/** Ціна в гривні; null — не вказано курсу чи націнки */
	public function price($purchase, $kind = 'retail') {
		$p = $this->prices();

		if ($purchase <= 0 || !($p['rate'] > 0) || $p[$kind] === null) {
			return null;
		}

		// 0,001 — щоб хвіст множення (351.0000001) не додав зайву гривню
		return ceil($purchase * $p['rate'] * (1 + $p[$kind] / 100) / $p['round'] - 0.001) * $p['round'];
	}

	/**
	 * Порахувати ціни товару із закупівлі. $force — і ті, що змінені вручну.
	 * 'changed' | 'same' | 'manual' (ціна змінена вручну — не чіпали) | 'none' (немає закупівлі, курсу чи націнки)
	 */
	public function reprice($product_id, $master_group_id, $force = false) {
		$product_id = (int)$product_id;
		$retail = array();
		$master = array();

		foreach ($this->units($product_id) as $value_id => $unit) {
			$price = $this->price((float)$unit['purchase']);

			if ($price !== null) {
				$retail[$value_id] = $price;
				$cost = $this->price((float)$unit['purchase'], 'master');

				if ($cost !== null) {
					$master[$value_id] = $cost;
				}
			}
		}

		if (!$retail) {
			return 'none';
		}

		$product = $this->db->query("SELECT p.price, tp.price_calc, tp.master_calc FROM `" . DB_PREFIX . "product` p LEFT JOIN `" . DB_PREFIX . "tiarecolor_product` tp ON (tp.product_id = p.product_id) WHERE p.product_id = '" . $product_id . "'")->row;

		if (!$product) {
			return 'none';
		}

		$current = (float)$product['price'];
		$base = min($retail);

		if (!$force && $current > 0 && abs($current - (float)$product['price_calc']) > 0.0001 && abs($current - $base) > 0.0001) {
			return 'manual';
		}

		$changed = false;

		if (abs($current - $base) > 0.0001) {
			$this->db->query("UPDATE `" . DB_PREFIX . "product` SET price = '" . (float)$base . "', date_modified = NOW() WHERE product_id = '" . $product_id . "'");
			$changed = true;
		}

		if (!isset($retail[0]) && $this->surcharges($product_id, $retail)) {
			$changed = true;
		}

		// ціна майстра: за власною націнкою; змінену вручну не чіпаємо
		$cost = $master ? min($master) : null;

		if ($cost !== null && $master_group_id) {
			$row = $this->db->query("SELECT price FROM `" . DB_PREFIX . "product_special` WHERE product_id = '" . $product_id . "' AND customer_group_id = '" . (int)$master_group_id . "' ORDER BY priority, price LIMIT 1")->row;
			$now = $row ? (float)$row['price'] : 0;

			if (!$force && $now > 0 && abs($now - (float)$product['master_calc']) > 0.0001 && abs($now - $cost) > 0.0001) {
				$cost = null;
			} elseif (abs($now - $cost) > 0.0001) {
				$this->db->query("DELETE FROM `" . DB_PREFIX . "product_special` WHERE product_id = '" . $product_id . "' AND customer_group_id = '" . (int)$master_group_id . "'");

				if ($cost < $base) {
					$this->db->query("INSERT INTO `" . DB_PREFIX . "product_special` SET product_id = '" . $product_id . "', customer_group_id = '" . (int)$master_group_id . "', priority = '1', price = '" . (float)$cost . "', date_start = '0000-00-00', date_end = '0000-00-00'");
				}

				$changed = true;
			}
		}

		$this->db->query("INSERT INTO `" . DB_PREFIX . "tiarecolor_product` SET product_id = '" . $product_id . "', price_calc = '" . (float)$base . "'" . ($cost !== null ? ", master_calc = '" . (float)$cost . "'" : '') . " ON DUPLICATE KEY UPDATE price_calc = '" . (float)$base . "'" . ($cost !== null ? ", master_calc = '" . (float)$cost . "'" : ''));

		return $changed ? 'changed' : 'same';
	}

	/** Перерахувати всі товари, у яких є закупівля: array(changed, same, manual, none) */
	public function repriceAll($master_group_id, $force = false) {
		$out = array('changed' => 0, 'same' => 0, 'manual' => 0, 'none' => 0);

		foreach ($this->db->query("SELECT DISTINCT product_id FROM `" . DB_PREFIX . "tiarecolor_unit` WHERE purchase > 0")->rows as $row) {
			$out[$this->reprice((int)$row['product_id'], $master_group_id, $force)]++;
		}

		return $out;
	}

	/* ====================================================================== Характеристики */
	/** Записати характеристику за початком назви («лінійка», «об'єм»…); немає такої — створюється з назвою $title */
	public function attribute($product_id, $start, $title, $text, $dry = false) {
		if ($this->attributes === null) {
			$this->attributes = array();

			foreach ($this->db->query("SELECT ad.attribute_id, ad.name FROM `" . DB_PREFIX . "attribute_description` ad JOIN `" . DB_PREFIX . "attribute` a ON (a.attribute_id = ad.attribute_id) WHERE ad.language_id = '" . $this->lang . "' ORDER BY a.sort_order DESC, ad.attribute_id DESC")->rows as $row) {
				$this->attributes[(int)$row['attribute_id']] = self::key($row['name']);
			}
		}

		$id = 0;

		foreach ($this->attributes as $attribute_id => $name) {
			if (strpos($name, $start) === 0) {
				$id = $attribute_id;
			}
		}

		$value = htmlspecialchars($text, ENT_COMPAT, 'UTF-8');

		if ($id) {
			$row = $this->db->query("SELECT text FROM `" . DB_PREFIX . "product_attribute` WHERE product_id = '" . (int)$product_id . "' AND attribute_id = '" . $id . "' AND language_id = '" . $this->lang . "'")->row;

			if ($row && $row['text'] === $value) {
				return false;
			}
		}

		if ($dry) {
			return true;
		}

		if (!$id) {
			$group = $this->db->query("SELECT attribute_group_id FROM `" . DB_PREFIX . "attribute_group_description` WHERE name = 'Характеристики' LIMIT 1")->row;

			if ($group) {
				$group_id = (int)$group['attribute_group_id'];
			} else {
				$this->db->query("INSERT INTO `" . DB_PREFIX . "attribute_group` SET sort_order = '1'");
				$group_id = (int)$this->db->getLastId();

				foreach ($this->languages() as $language_id) {
					$this->db->query("INSERT INTO `" . DB_PREFIX . "attribute_group_description` SET attribute_group_id = '" . $group_id . "', language_id = '" . $language_id . "', name = 'Характеристики'");
				}
			}

			$this->db->query("INSERT INTO `" . DB_PREFIX . "attribute` SET attribute_group_id = '" . $group_id . "', sort_order = '6'");
			$id = (int)$this->db->getLastId();

			foreach ($this->languages() as $language_id) {
				$this->db->query("INSERT INTO `" . DB_PREFIX . "attribute_description` SET attribute_id = '" . $id . "', language_id = '" . $language_id . "', name = '" . $this->db->escape($title) . "'");
			}

			$this->attributes[$id] = self::key($title);
		}

		$this->db->query("DELETE FROM `" . DB_PREFIX . "product_attribute` WHERE product_id = '" . (int)$product_id . "' AND attribute_id = '" . $id . "' AND language_id = '" . $this->lang . "'");
		$this->db->query("INSERT INTO `" . DB_PREFIX . "product_attribute` SET product_id = '" . (int)$product_id . "', attribute_id = '" . $id . "', language_id = '" . $this->lang . "', text = '" . $this->db->escape($value) . "'");

		return true;
	}

	/** Нова характеристика товару → новий увімкнений фільтр: «Копіювання фільтрів» в OCFilter не потрібне. Службові (група «Вкладки товару») — не фільтри */
	private function newFilters($product_ids) {
		$rows = $this->db->query("SELECT DISTINCT a.attribute_id, a.sort_order FROM `" . DB_PREFIX . "product_attribute` pa JOIN `" . DB_PREFIX . "attribute` a ON (a.attribute_id = pa.attribute_id) JOIN `" . DB_PREFIX . "attribute_description` ad ON (ad.attribute_id = a.attribute_id AND ad.language_id = '" . $this->lang . "') LEFT JOIN `" . DB_PREFIX . "attribute_group_description` gd ON (gd.attribute_group_id = a.attribute_group_id AND gd.language_id = '" . $this->lang . "') LEFT JOIN `" . DB_PREFIX . "ocfilter_filter` f ON (f.filter_id = a.attribute_id AND f.source = '2') WHERE f.filter_id IS NULL AND pa.text <> '' AND pa.product_id IN (" . implode(',', $product_ids) . ") AND COALESCE(gd.name, '') <> 'Вкладки товару' AND ad.name NOT LIKE 'Короткий опис%' AND ad.name NOT LIKE 'Спосіб застосування%' AND ad.name NOT LIKE 'Склад%' AND ad.name NOT LIKE 'Інструкція%'")->rows;

		foreach ($rows as $row) {
			$id = (int)$row['attribute_id'];
			$this->db->query("INSERT IGNORE INTO `" . DB_PREFIX . "ocfilter_filter` SET filter_id = '" . $id . "', source = '2', type = 'checkbox', status = '1', sort_order = '" . (int)$row['sort_order'] . "'");
			$this->db->query("INSERT IGNORE INTO `" . DB_PREFIX . "ocfilter_filter_description` (filter_id, source, language_id, name) SELECT attribute_id, 2, language_id, name FROM `" . DB_PREFIX . "attribute_description` WHERE attribute_id = '" . $id . "'");
			$this->db->query("INSERT IGNORE INTO `" . DB_PREFIX . "ocfilter_filter_to_store` SET filter_id = '" . $id . "', source = '2', store_id = '0'");
		}
	}

	/** Місце значення у фільтрі: об'єми й вага — від меншого до більшого (25, 75, 1000), набори «2 × 100» і «7 + 15» — після них; слова (0) — за абеткою */
	public static function valueOrder($text) {
		$text = str_replace(',', '.', trim(html_entity_decode((string)$text, ENT_QUOTES, 'UTF-8')));

		if (preg_match('/^\d+(\.\d+)?$/', $text)) {
			return (int)round((float)$text * 10);
		}

		if (preg_match('/^(\d+(?:\.\d+)?)\s*([×xх*+])\s*(\d+(?:\.\d+)?)$/iu', $text, $match)) {
			return 10000000 + (int)round(($match[2] === '+' ? (float)$match[1] + (float)$match[3] : (float)$match[1] * (float)$match[3]) * 10);
		}

		return 0;
	}

	/** Значення характеристик товарів → у фільтри каталогу (OCFilter: фільтри з атрибутів, source = 2) */
	public function filters($product_ids) {
		$product_ids = array_filter(array_unique(array_map('intval', $product_ids)));

		if (!$product_ids || !$this->db->query("SHOW TABLES LIKE '" . DB_PREFIX . "ocfilter_filter_value_to_product'")->num_rows) {
			return;
		}

		$this->newFilters($product_ids);

		$filters = array();

		foreach ($this->db->query("SELECT filter_id FROM `" . DB_PREFIX . "ocfilter_filter` WHERE source = '2' AND status = '1'")->rows as $row) {
			$filters[] = (int)$row['filter_id'];
		}

		if (!$filters) {
			return;
		}

		$values = array();

		foreach ($this->db->query("SELECT value_id, filter_id, name FROM `" . DB_PREFIX . "ocfilter_filter_value_description` WHERE source = '2' AND language_id = '" . $this->lang . "'")->rows as $row) {
			$values[(int)$row['filter_id']][self::key($row['name'])] = $row['value_id'];
		}

		foreach (array_chunk($product_ids, 200) as $ids) {
			$in = implode(',', $ids);
			$this->db->query("DELETE FROM `" . DB_PREFIX . "ocfilter_filter_value_to_product` WHERE source = '2' AND filter_id IN (" . implode(',', $filters) . ") AND product_id IN (" . $in . ")");

			foreach ($this->db->query("SELECT product_id, attribute_id, text FROM `" . DB_PREFIX . "product_attribute` WHERE language_id = '" . $this->lang . "' AND product_id IN (" . $in . ") AND attribute_id IN (" . implode(',', $filters) . ")")->rows as $row) {
				$filter_id = (int)$row['attribute_id'];

				foreach (explode(',', $row['text']) as $text) {
					$text = trim($text);

					if ($text === '') {
						continue;
					}

					$key = self::key($text);

					if (!isset($values[$filter_id][$key])) {
						$value_id = sprintf('%u', crc32($filter_id . '.' . utf8_strtolower(str_replace(' ', '', $text))));
						$this->db->query("INSERT IGNORE INTO `" . DB_PREFIX . "ocfilter_filter_value` SET value_id = '" . $value_id . "', source = '2', filter_id = '" . $filter_id . "', sort_order = '" . self::valueOrder($text) . "'");

						foreach ($this->languages() as $language_id) {
							$this->db->query("INSERT IGNORE INTO `" . DB_PREFIX . "ocfilter_filter_value_description` SET value_id = '" . $value_id . "', source = '2', language_id = '" . $language_id . "', filter_id = '" . $filter_id . "', name = '" . $this->db->escape(utf8_substr($text, 0, 255)) . "', attribute_text = ''");
						}

						$values[$filter_id][$key] = $value_id;
					}

					$this->db->query("INSERT IGNORE INTO `" . DB_PREFIX . "ocfilter_filter_value_to_product` SET filter_id = '" . $filter_id . "', value_id = '" . $values[$filter_id][$key] . "', source = '2', product_id = '" . (int)$row['product_id'] . "'");
				}
			}

			$this->db->query("INSERT IGNORE INTO `" . DB_PREFIX . "ocfilter_filter_to_category` (filter_id, source, category_id) SELECT DISTINCT v.filter_id, v.source, p2c.category_id FROM `" . DB_PREFIX . "ocfilter_filter_value_to_product` v JOIN `" . DB_PREFIX . "product_to_category` p2c ON (p2c.product_id = v.product_id) WHERE v.source = '2' AND p2c.category_id > 0 AND v.product_id IN (" . $in . ")");
		}

		// значення, з яких не лишилось жодного товару
		$this->db->query("DELETE v, d FROM `" . DB_PREFIX . "ocfilter_filter_value` v LEFT JOIN `" . DB_PREFIX . "ocfilter_filter_value_description` d ON (d.value_id = v.value_id AND d.source = v.source) LEFT JOIN `" . DB_PREFIX . "ocfilter_filter_value_to_product` p ON (p.value_id = v.value_id AND p.source = v.source) WHERE v.source = '2' AND v.filter_id IN (" . implode(',', $filters) . ") AND p.product_id IS NULL");
		$this->db->query("DELETE FROM `" . DB_PREFIX . "ocfilter_cache`");
	}

	/* ====================================================================== Фото */
	/** Назва фото для порівняння: без папки, розширення, розділових знаків і регістру */
	public static function photoKey($name) {
		// «\271» — так деякі програми зберігають у назві «№»
		$name = preg_replace_callback('/\\\\([23][0-7]{2})/', function ($m) { return (string)@iconv('CP1251', 'UTF-8//IGNORE', chr(octdec($m[1]))); }, trim((string)$name));
		$name = preg_replace('#^.*[/\\\\]#u', '', $name);
		$name = preg_replace('/\.(jpe?g|jfif|png|webp|gif|heic|tiff?|bmp)$/iu', '', $name);
		// архіви з Mac: «й» і «ї» двома символами
		$name = strtr($name, array("и\xcc\x86" => 'й', "И\xcc\x86" => 'й', "і\xcc\x88" => 'ї', "І\xcc\x88" => 'ї', "е\xcc\x88" => 'ё'));

		return trim(preg_replace('/[^\p{L}\p{N}]+/u', ' ', utf8_strtolower($name)));
	}

	/** Записати фото в image/: до 1600 px, WebP. $mark — кінець назви файлу (за ним те саме фото впізнається вдруге). Повертає шлях або '' (не фото) */
	public function store($binary, $name, $mark = '') {
		$size = @getimagesizefromstring($binary);

		if (!$size || $size[0] < 40 || $size[1] < 40 || $size[0] * $size[1] > 60000000) {
			return '';
		}

		$mark = $mark !== '' ? $mark : substr(md5($binary), 0, 8);
		$known = glob(DIR_IMAGE . self::PHOTO_DIR . '*-' . $mark . '.*');

		if ($known) {
			return self::PHOTO_DIR . basename($known[0]);
		}

		$source = @imagecreatefromstring($binary);

		if (!$source) {
			return '';
		}

		$scale = min(1, 1600 / max($size[0], $size[1]));
		$w = max(1, (int)round($size[0] * $scale));
		$h = max(1, (int)round($size[1] * $scale));
		$image = imagecreatetruecolor($w, $h);
		$webp = function_exists('imagewebp');

		if ($webp) {
			imagealphablending($image, false);
			imagesavealpha($image, true);
			imagefill($image, 0, 0, imagecolorallocatealpha($image, 255, 255, 255, 127));
		} else {
			imagefill($image, 0, 0, imagecolorallocate($image, 255, 255, 255));
		}

		imagecopyresampled($image, $source, 0, 0, 0, 0, $w, $h, $size[0], $size[1]);
		imagedestroy($source);

		if (!is_dir(DIR_IMAGE . self::PHOTO_DIR)) {
			@mkdir(DIR_IMAGE . self::PHOTO_DIR, 0755, true);
		}

		require_once(DIR_SYSTEM . 'library/tiarecolor/prose.php');
		$slug = trim(substr(TiarecolorProse::slug($name), 0, 70), '-');
		$path = self::PHOTO_DIR . ($slug !== '' ? $slug : 'photo') . '-' . $mark . ($webp ? '.webp' : '.jpg');
		$ok = $webp ? @imagewebp($image, DIR_IMAGE . $path, 88) : @imagejpeg($image, DIR_IMAGE . $path, 88);
		imagedestroy($image);

		return $ok ? $path : '';
	}

	private function photoIndex() {
		if ($this->index !== null) {
			return $this->index;
		}

		$index = array('photo' => array(), 'code' => array(), 'name' => array(), 'family' => array(), 'shade' => array());

		foreach ($this->db->query("SELECT product_id, option_value_id, ean, photo FROM `" . DB_PREFIX . "tiarecolor_unit`")->rows as $row) {
			$unit = array((int)$row['product_id'], (int)$row['option_value_id']);

			if ($row['photo'] !== '') {
				$index['photo'][self::photoKey($row['photo'])][] = $unit;
			}

			if ($row['ean'] !== '') {
				$index['code'][self::photoKey($row['ean'])] = $unit;
			}
		}

		foreach ($this->db->query("SELECT p.product_id, p.model, p.sku, p.ean, pd.name, tp.shade FROM `" . DB_PREFIX . "product` p JOIN `" . DB_PREFIX . "product_description` pd ON (pd.product_id = p.product_id AND pd.language_id = '" . $this->lang . "') LEFT JOIN `" . DB_PREFIX . "tiarecolor_product` tp ON (tp.product_id = p.product_id)")->rows as $row) {
			$unit = array((int)$row['product_id'], 0);

			foreach (array('model', 'sku', 'ean') as $field) {
				$key = self::photoKey(html_entity_decode($row[$field], ENT_QUOTES, 'UTF-8'));

				if ($key !== '' && !isset($index['code'][$key])) {
					$index['code'][$key] = $unit;
				}
			}

			$name = html_entity_decode($row['name'], ENT_QUOTES, 'UTF-8');
			$index['name'][self::photoKey($name)] = $unit;

			// назва без відтінку («Фарба X, 100 мл») — спільне фото всіх відтінків
			if ((string)$row['shade'] !== '') {
				$index['shade'][$unit[0]] = true;
				list($base, $volume) = self::splitVolume($name);
				$family = self::withoutShade($base, html_entity_decode($row['shade'], ENT_QUOTES, 'UTF-8'));

				if ($family !== null) {
					$index['family'][self::photoKey($family . $volume)][] = $unit;
				}
			}
		}

		return $this->index = $index;
	}

	/**
	 * Фото з архіву → до товару. Порядок упізнавання: колонка «Файл фото» → штрихкод чи артикул → назва товару.
	 * «…-2», «… (2)» в кінці назви — додаткове фото. Повертає array(ok, текст для звіту).
	 */
	public function attach($file, $binary) {
		$index = $this->photoIndex();
		$key = self::photoKey($file);
		$units = array();
		$extra = 0;

		foreach (array($key, preg_match('/^(.*\S)\s(\d{1,2})$/u', $key, $m) ? $m[1] : null) as $step => $try) {
			if ($try === null || $try === '') {
				continue;
			}

			if (isset($index['photo'][$try])) {
				$units = $index['photo'][$try];
			} elseif (isset($index['code'][$try])) {
				$units = array($index['code'][$try]);
			} elseif (isset($index['name'][$try])) {
				$units = array($index['name'][$try]);
			} elseif (isset($index['family'][$try])) {
				$units = $index['family'][$try];
			}

			if ($units) {
				$extra = $step ? (int)$m[2] : 0;

				break;
			}
		}

		if (!$units) {
			return array(false, 'товар не впізнано');
		}

		$first = $units[0][0];
		$name = $this->db->query("SELECT name FROM `" . DB_PREFIX . "product_description` WHERE product_id = '" . $first . "' AND language_id = '" . $this->lang . "'")->row;
		$title = $name ? html_entity_decode($name['name'], ENT_QUOTES, 'UTF-8') : 'photo';
		$path = $this->store($binary, $title);

		if ($path === '') {
			return array(false, 'це не фото JPG, PNG або WebP');
		}

		$products = array();

		foreach ($units as $unit) {
			$products[$unit[0]][] = $unit[1];
		}

		foreach ($products as $product_id => $values) {
			if (count($values) == 1 && $values[0] && $extra < 2) {
				// фото одного відтінку; якщо в товару ще немає головного — стає й головним
				$this->save($product_id, $values[0], array('image' => $path));
				$this->db->query("UPDATE `" . DB_PREFIX . "product` SET image = '" . $this->db->escape($path) . "' WHERE product_id = '" . (int)$product_id . "' AND image = ''");
			} elseif ($extra > 1) {
				$this->gallery($product_id, $path, $extra);
			} elseif (count($products) == 1 && isset($index['shade'][$product_id])) {
				// фото одного відтінку (пасмо, туба): на сторінці товару й у кружечку; спільне фото (коробка) лишається головним, якщо воно є
				$now = $this->units($product_id);
				$this->save($product_id, 0, array('image' => $path));
				$this->db->query("UPDATE `" . DB_PREFIX . "product` SET image = '" . $this->db->escape($path) . "', date_modified = NOW() WHERE product_id = '" . (int)$product_id . "' AND image IN (''" . (isset($now[0]) && $now[0]['image'] !== '' ? ", '" . $this->db->escape($now[0]['image']) . "'" : '') . ")");
			} else {
				$this->db->query("UPDATE `" . DB_PREFIX . "product` SET image = '" . $this->db->escape($path) . "', date_modified = NOW() WHERE product_id = '" . (int)$product_id . "'");
			}
		}

		return array(true, $title . (count($products) > 1 ? ' і ще ' . (count($products) - 1) : ''));
	}

	/* Додаткове фото товару; те саме вдруге не додається */
	private function gallery($product_id, $path, $order) {
		if (!$this->db->query("SELECT 1 FROM `" . DB_PREFIX . "product_image` WHERE product_id = '" . (int)$product_id . "' AND image = '" . $this->db->escape($path) . "' LIMIT 1")->num_rows) {
			$this->db->query("INSERT INTO `" . DB_PREFIX . "product_image` SET product_id = '" . (int)$product_id . "', image = '" . $this->db->escape($path) . "', sort_order = '" . (int)$order . "'");
		}
	}

	/** Скільки товарів без фото й без ціни — для сторінки «Товари в Excel» */
	public function totals() {
		$row = $this->db->query("SELECT COUNT(*) AS total, SUM(p.image = '') AS photo, SUM(p.price <= 0) AS price FROM `" . DB_PREFIX . "product` p")->row;
		$units = $this->db->query("SELECT COUNT(DISTINCT product_id) AS total FROM `" . DB_PREFIX . "tiarecolor_unit` WHERE purchase > 0")->row;

		return array('total' => (int)$row['total'], 'photo' => (int)$row['photo'], 'price' => (int)$row['price'], 'purchase' => (int)$units['total']);
	}

	/* ====================================================================== Допоміжне */
	private function languages() {
		static $ids = null;

		if ($ids === null) {
			$ids = array();

			foreach ($this->db->query("SELECT language_id FROM `" . DB_PREFIX . "language`")->rows as $row) {
				$ids[] = (int)$row['language_id'];
			}
		}

		return $ids;
	}

	/** Текст для порівняння: регістр, апострофи, зайві пробіли не важливі */
	public static function key($text) {
		$text = strtr(html_entity_decode((string)$text, ENT_QUOTES, 'UTF-8'), array('ʼ' => "'", '’' => "'", '‘' => "'", '`' => "'", "\xc2\xa0" => ' '));

		return trim(preg_replace('/\s+/u', ' ', utf8_strtolower($text)));
	}
}
