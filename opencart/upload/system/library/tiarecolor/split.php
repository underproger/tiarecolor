<?php
/**
 * Tiarecolor — відтінки окремими товарами (оновлення даних №20).
 *
 * Товар з опцією «Відтінок» стає кількома: у кожного відтінку своя сторінка, назва («Фарба X 7.4, 100 мл»), штрихкод, фото, ціна й залишок.
 * Один відтінок лишається в картці, що була (ID, адреса, відгуки), для решти створюються нові товари з тими самими розділами, описом і характеристиками.
 * Поєднує їх поле «Відтінок» (tiarecolor_product.shade): на сторінці кожного видно всі відтінки, і вибір відкриває потрібний товар.
 * Якщо відтінок уже є окремим вимкненим товаром (той самий штрихкод або назва) — вмикається він, а новий не створюється.
 */
require_once(DIR_SYSTEM . 'library/tiarecolor/units.php');
require_once(DIR_SYSTEM . 'library/tiarecolor/prose.php');

class TiarecolorSplit {
	// що змінюється: ці таблиці перед перенесенням копіює updates.php
	const TABLES = 'product product_description product_to_store product_to_category product_to_layout product_attribute product_discount product_special product_reward product_filter product_to_download product_recurring product_related product_option product_option_value coupon_product ocfilter_filter_value_to_product ocfilter_filter_range_to_product seo_url setting cart order_product article_related_product tiarecolor_product tiarecolor_unit';

	// рядки цих таблиць новий товар отримує такими самими, як у товару, з якого його виділено
	private $same = array('product_to_store', 'product_to_category', 'product_to_layout', 'product_attribute', 'product_discount', 'product_special', 'product_reward', 'product_filter', 'product_to_download', 'product_recurring', 'coupon_product', 'ocfilter_filter_value_to_product', 'ocfilter_filter_range_to_product');

	private $db;
	private $units;
	private $lang;
	private $used = array();   // вимкнені товари, які вже стали відтінками

	public function __construct($registry) {
		$this->db = $registry->get('db');
		$this->units = new TiarecolorUnits($registry);
		$this->lang = (int)$registry->get('config')->get('config_language_id');
	}

	/** Перенести всі товари з опцією «Відтінок»; повертає array(товар, що був => array(ID усіх його відтінків)) */
	public function run() {
		$option_id = $this->units->shadeOption(false);
		$products = array();
		$out = array();

		if (!$option_id) {
			return $out;
		}

		foreach ($this->db->query("SELECT pov.product_option_value_id, pov.product_id, pov.option_value_id, pov.quantity, pov.price, pov.price_prefix, ovd.name, ov.image AS tile, ov.sort_order, u.unit_id, u.ean, u.image AS photo FROM `" . DB_PREFIX . "product_option_value` pov JOIN `" . DB_PREFIX . "option_value` ov ON (ov.option_value_id = pov.option_value_id) JOIN `" . DB_PREFIX . "option_value_description` ovd ON (ovd.option_value_id = pov.option_value_id AND ovd.language_id = '" . $this->lang . "') LEFT JOIN `" . DB_PREFIX . "tiarecolor_unit` u ON (u.product_id = pov.product_id AND u.option_value_id = pov.option_value_id) WHERE pov.option_id = '" . $option_id . "' ORDER BY pov.product_id")->rows as $row) {
			$row['name'] = trim(preg_replace('/\s+/u', ' ', html_entity_decode($row['name'], ENT_QUOTES, 'UTF-8')));
			$products[(int)$row['product_id']][] = $row;
		}

		foreach ($products as $product_id => $shades) {
			// порядок, у якому відтінки стояли на сторінці товару
			usort($shades, function ($a, $b) {
				return TiarecolorUnits::shadeOrder($a['name']) - TiarecolorUnits::shadeOrder($b['name']) ?: ($a['sort_order'] - $b['sort_order'] ?: $a['option_value_id'] - $b['option_value_id']);
			});

			$out[$product_id] = $this->split($product_id, $shades, $option_id);
		}

		return $out;
	}

	private function split($product_id, $shades, $option_id) {
		$product = $this->db->query("SELECT p.*, pd.name FROM `" . DB_PREFIX . "product` p JOIN `" . DB_PREFIX . "product_description` pd ON (pd.product_id = p.product_id AND pd.language_id = '" . $this->lang . "') WHERE p.product_id = '" . $product_id . "'")->row;

		if (!$product) {
			return array();
		}

		$name = html_entity_decode($product['name'], ENT_QUOTES, 'UTF-8');
		$texts = $this->db->query("SELECT * FROM `" . DB_PREFIX . "product_description` WHERE product_id = '" . $product_id . "'")->rows;
		$extra = $this->db->query("SELECT * FROM `" . DB_PREFIX . "tiarecolor_product` WHERE product_id = '" . $product_id . "'")->row;
		$keep = 0;      // відтінок, який лишається в цій картці: чий штрихкод у «Моделі», інакше перший
		$ids = array();
		$new = array();

		foreach ($shades as $i => $shade) {
			if ((string)$shade['ean'] !== '' && $shade['ean'] === $product['model']) {
				$keep = $i;
			}
		}

		// спершу картка, що була: у нових товарів номери більші, тож серед відтінків без номера вона першою й лишається
		foreach (array_merge(array($keep), array_diff(array_keys($shades), array($keep))) as $i) {
			$shade = $shades[$i];
			$title = TiarecolorUnits::shadeName($name, $shade['name']);
			$ean = (string)$shade['ean'];
			$tile = (string)$shade['tile'];
			$photo = $shade['unit_id'] ? (string)$shade['photo'] : $tile;
			$tile = $tile === $photo ? '' : $tile;
			$sku = $ean;
			$model = $ean !== '' ? $ean : $this->code(TiarecolorProse::slug($title), $product_id);

			// штрихкоду немає, але артикул уписано вручну: «FAN-CC-100» → «FAN-CC-100», «FAN-CC-100-7-4»…
			if ($ean === '' && (string)$product['sku'] !== '') {
				$sku = $model = $i === $keep ? $product['model'] : $this->code($product['model'] . '-' . TiarecolorProse::slug(strtok($shade['name'], ' ')), $product_id);
			}

			$data = array(
				'model'         => $model,
				'sku'           => $sku,
				'ean'           => $ean,
				'quantity'      => (int)$shade['quantity'],
				'price'         => (float)$product['price'] + ($shade['price_prefix'] == '-' ? -1 : 1) * (float)$shade['price'],
				// спільне фото (коробка) лишається головним; фото самого засобу в цьому кольорі (є окрема плашка кольору) або єдине фото — головне
				'image'         => $photo !== '' && ($tile !== '' || (string)$product['image'] === '') ? $photo : (string)$product['image'],
				'date_modified' => date('Y-m-d H:i:s')
			);

			if ($i === $keep) {
				$id = $product_id;
				$this->update('product', $data, "product_id = '" . $id . "'");
				$this->db->query("DELETE FROM `" . DB_PREFIX . "product_description` WHERE product_id = '" . $id . "'");
				$this->describe($texts, $id, $name, $title);
			} else {
				$id = $this->hidden($ean, $title, $product_id);

				if ($id) {
					$this->update('product', array('status' => 1, 'quantity' => (int)$shade['quantity'], 'ean' => $ean, 'date_modified' => $data['date_modified']), "product_id = '" . $id . "'");
				} else {
					$row = array_diff_key(array_merge($product, $data), array('product_id' => 1, 'name' => 1));
					$row['viewed'] = 0;
					// на день раніше: у «Новинках» нові відтінки не витісняють товарів, що там уже є
					$row['date_added'] = date('Y-m-d H:i:s', strtotime($product['date_added'] . ' -1 day'));
					$this->insert('product', $row);
					$id = (int)$this->db->getLastId();
					$this->describe($texts, $id, $name, $title);
					$this->address($product_id, $id, TiarecolorUnits::shadeSlug($title, $shade['name']));
					$new[] = $id;
				}
			}

			$ids[] = $id;

			// поле «Відтінок», плашка кольору, штрихкод, закупівля й фото відтінку
			$fields = array('shade' => htmlspecialchars($shade['name'], ENT_COMPAT, 'UTF-8'), 'tile' => $tile);

			if (in_array($id, $new, true) && $extra) {
				$fields += array_intersect_key($extra, array('rrp' => 1, 'variant' => 1, 'price_calc' => 1, 'master_calc' => 1));
			}

			$this->insert('tiarecolor_product', array('product_id' => $id) + $fields, $fields);
			$this->db->query("DELETE FROM `" . DB_PREFIX . "tiarecolor_unit` WHERE product_id = '" . $id . "' AND option_value_id = '0'");

			if ($shade['unit_id']) {
				$this->update('tiarecolor_unit', array('product_id' => $id, 'option_value_id' => 0), "unit_id = '" . (int)$shade['unit_id'] . "'");
			} elseif ($photo !== '') {
				$this->insert('tiarecolor_unit', array('product_id' => $id, 'option_value_id' => 0, 'image' => $photo));
			}

			$this->remap($product_id, $id, (int)$shade['product_option_value_id']);
		}

		if ($new) {
			foreach ($this->same as $table) {
				$this->copyRows($table, $product_id, $new);
			}

			// «З цим товаром часто купують»: у нових товарів — те саме, але самі вони в чужі списки не додаються
			$this->copyRows('product_related', $product_id, $new);
		}

		$this->db->query("DELETE FROM `" . DB_PREFIX . "product_option_value` WHERE product_id = '" . $product_id . "' AND option_id = '" . (int)$option_id . "'");
		$this->db->query("DELETE FROM `" . DB_PREFIX . "product_option` WHERE product_id = '" . $product_id . "' AND option_id = '" . (int)$option_id . "'");

		return $ids;
	}

	/* Вимкнений товар, що і є цим відтінком: той самий штрихкод у «Моделі» або та сама назва */
	private function hidden($ean, $title, $product_id) {
		$row = $this->db->query("SELECT p.product_id FROM `" . DB_PREFIX . "product` p JOIN `" . DB_PREFIX . "product_description` pd ON (pd.product_id = p.product_id AND pd.language_id = '" . $this->lang . "') WHERE p.status = '0' AND p.product_id <> '" . (int)$product_id . "'" . ($this->used ? " AND p.product_id NOT IN (" . implode(',', $this->used) . ")" : '') . " AND (" . ($ean !== '' ? "p.model = '" . $this->db->escape($ean) . "' OR " : '') . "pd.name = '" . $this->db->escape(htmlspecialchars($title, ENT_COMPAT, 'UTF-8')) . "') ORDER BY p.product_id LIMIT 1")->row;

		return $row ? $this->used[] = (int)$row['product_id'] : 0;
	}

	/* Тексти товару: у назві й заголовках — назва з відтінком, решта така сама */
	private function describe($texts, $id, $old, $name) {
		$old = htmlspecialchars($old, ENT_COMPAT, 'UTF-8');
		$name = htmlspecialchars($name, ENT_COMPAT, 'UTF-8');

		foreach ($texts as $row) {
			$row['product_id'] = $id;
			$row['name'] = utf8_substr($name, 0, 255);

			foreach (array('meta_title', 'meta_description', 'meta_h1') as $key) {
				$row[$key] = utf8_substr(str_replace($old, $name, $row[$key]), 0, 255);
			}

			$this->insert('product_description', $row);
		}
	}

	/* Адреса сторінки — у тих самих магазинах і мовах; зайнята — з номером у кінці */
	private function address($from, $to, $keyword) {
		foreach ($this->db->query("SELECT DISTINCT store_id, language_id FROM `" . DB_PREFIX . "seo_url` WHERE query = 'product_id=" . (int)$from . "'")->rows as $row) {
			$free = $keyword;

			for ($n = 2; $this->db->query("SELECT 1 FROM `" . DB_PREFIX . "seo_url` WHERE keyword = '" . $this->db->escape($free) . "' LIMIT 1")->num_rows; $n++) {
				$free = $keyword . '-' . $n;
			}

			$this->insert('seo_url', array('store_id' => $row['store_id'], 'language_id' => $row['language_id'], 'query' => 'product_id=' . (int)$to, 'keyword' => $free));
		}
	}

	/* «Модель» без штрихкоду — з назви, як під час завантаження з Excel; зайнята — з номером у кінці */
	private function code($text, $product_id) {
		$base = strtoupper(trim(substr($text, 0, 56), '-'));
		$code = $base = $base !== '' ? $base : 'TC';

		for ($n = 2; $this->db->query("SELECT 1 FROM `" . DB_PREFIX . "product` WHERE model = '" . $this->db->escape($code) . "' AND product_id <> '" . (int)$product_id . "' LIMIT 1")->num_rows; $n++) {
			$code = $base . '-' . $n;
		}

		return $code;
	}

	/* Замовлення й кошики з цим відтінком: тепер це окремий товар (назва й відтінок у самих замовленнях лишаються, як були) */
	private function remap($product_id, $id, $value_id) {
		if ($id != $product_id) {
			$this->db->query("UPDATE `" . DB_PREFIX . "order_product` op JOIN `" . DB_PREFIX . "order_option` oo ON (oo.order_product_id = op.order_product_id) SET op.product_id = '" . (int)$id . "' WHERE op.product_id = '" . (int)$product_id . "' AND oo.product_option_value_id = '" . (int)$value_id . "'");
		}

		foreach ($this->db->query("SELECT cart_id, `option` FROM `" . DB_PREFIX . "cart` WHERE product_id = '" . (int)$product_id . "'")->rows as $row) {
			$options = json_decode($row['option'], true);
			$left = array_filter((array)$options, function ($value) use ($value_id) { return is_array($value) || (int)$value !== $value_id; });

			if (count($left) < count((array)$options)) {
				$this->update('cart', array('product_id' => $id, 'option' => json_encode($left ? $left : array())), "cart_id = '" . (int)$row['cart_id'] . "'");
			}
		}
	}

	/* ---------- Запис у базу ---------- */
	private function set($data) {
		$set = array();

		foreach ($data as $key => $value) {
			$set[] = "`" . $key . "` = '" . $this->db->escape((string)$value) . "'";
		}

		return implode(', ', $set);
	}

	private function insert($table, $data, $update = array()) {
		$this->db->query("INSERT INTO `" . DB_PREFIX . $table . "` SET " . $this->set($data) . ($update ? " ON DUPLICATE KEY UPDATE " . $this->set($update) : ''));
	}

	private function update($table, $data, $where) {
		$this->db->query("UPDATE `" . DB_PREFIX . $table . "` SET " . $this->set($data) . " WHERE " . $where);
	}

	/* Рядки таблиці одного товару — кожному з нових: усі колонки, крім власного номера рядка */
	private function copyRows($table, $from, $ids) {
		static $columns = array();

		if (!isset($columns[$table])) {
			$columns[$table] = array();

			if ($this->db->query("SHOW TABLES LIKE '" . $this->db->escape(str_replace('_', '\\_', DB_PREFIX . $table)) . "'")->num_rows) {
				foreach ($this->db->query("SHOW COLUMNS FROM `" . DB_PREFIX . $table . "`")->rows as $row) {
					if ($row['Field'] != 'product_id' && strpos($row['Extra'], 'auto_increment') === false) {
						$columns[$table][] = '`' . $row['Field'] . '`';
					}
				}
			}
		}

		if (!$columns[$table] || !$this->db->query("SELECT 1 FROM `" . DB_PREFIX . $table . "` WHERE product_id = '" . (int)$from . "' LIMIT 1")->num_rows) {
			return;
		}

		$list = implode(', ', $columns[$table]);

		foreach ($ids as $id) {
			$this->db->query("INSERT IGNORE INTO `" . DB_PREFIX . $table . "` (product_id, " . $list . ") SELECT '" . (int)$id . "', " . $list . " FROM `" . DB_PREFIX . $table . "` WHERE product_id = '" . (int)$from . "'");
		}
	}
}
