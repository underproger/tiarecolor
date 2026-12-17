<?php
/**
 * Tiarecolor — товари в Excel: вивантаження всіх товарів у XLSX і завантаження назад (оновлення й нові товари).
 * Сторінка: Каталог → «Товари в Excel» (extension/module/tiarecolor/excel).
 *
 * Правила завантаження:
 *   - рядок шукається за ID; без ID — за «Моделлю»; не знайдено — створюється новий товар (потрібні назва й ціна);
 *   - порожня клітинка — значення не змінюється; «Ціна майстра» / «Акційна ціна» = 0 — ціну прибрано;
 *   - змінюється лише те, що відрізняється від поточного (акція з датами лишається, якщо ціну не міняли);
 *   - режим «лише перевірити» нічого не записує, а показує, що було б змінено.
 */
require_once(DIR_SYSTEM . 'library/tiarecolor/settings.php');
require_once(DIR_SYSTEM . 'library/tiarecolor/xlsx.php');
require_once(DIR_SYSTEM . 'library/tiarecolor/prose.php');

class ModelExtensionModuleTiarecolorExcel extends Model {
	/* колонки: ключ → заголовок у файлі; ширина колонки в Excel */
	public static $columns = array(
		'id'          => array('ID', 7),
		'model'       => array('Модель', 16),
		'sku'         => array('Артикул (SKU)', 14),
		'name'        => array('Назва', 48),
		'brand'       => array('Бренд', 16),
		'categories'  => array('Категорії', 36),
		'price'       => array('Ціна', 10),
		'master'      => array('Ціна майстра', 13),
		'special'     => array('Акційна ціна', 12),
		'rrp'         => array('Рекомендована ціна', 13),
		'quantity'    => array('Кількість', 10),
		'status'      => array('Статус', 8),
		'tags'        => array('Теги', 30),
		'image'       => array('Фото', 40),
		'seo'         => array('SEO-адреса', 30),
		'description' => array('Опис', 60)
	);

	// інші написи в заголовках, які теж розуміємо
	private static $aliases = array(
		'idтовару' => 'id', 'productid' => 'id', 'код' => 'id',
		'model' => 'model', 'модель' => 'model',
		'артикул' => 'sku', 'sku' => 'sku', 'артикулsku' => 'sku',
		'назва' => 'name', 'назватовару' => 'name', 'name' => 'name',
		'бренд' => 'brand', 'виробник' => 'brand', 'manufacturer' => 'brand',
		'категорії' => 'categories', 'категорія' => 'categories', 'category' => 'categories',
		'ціна' => 'price', 'роздрібнаціна' => 'price', 'price' => 'price',
		'цінамайстра' => 'master', 'спецціна' => 'master',
		'акційнаціна' => 'special', 'акція' => 'special', 'special' => 'special',
		'рекомендованаціна' => 'rrp', 'ррц' => 'rrp', 'рекомендованаціанапродажу' => 'rrp', 'рекомендованаціанапродаж' => 'rrp',
		'кількість' => 'quantity', 'залишок' => 'quantity', 'quantity' => 'quantity',
		'статус' => 'status', 'status' => 'status',
		'теги' => 'tags', 'tags' => 'tags',
		'фото' => 'image', 'зображення' => 'image', 'image' => 'image',
		'seoадреса' => 'seo', 'seo' => 'seo', 'seourl' => 'seo', 'чпу' => 'seo',
		'опис' => 'description', 'description' => 'description'
	);

	private $lang;
	private $paths = null;      // category_id → «Догляд > Шампуні»
	private $brands = null;     // назва в нижньому регістрі → manufacturer_id
	private $settings;

	public function __construct($registry) {
		parent::__construct($registry);
		$this->lang = (int)$this->config->get('config_language_id');
	}

	private function groups() {
		if ($this->settings === null) {
			$this->load->model('extension/module/tiarecolor');
			$raw = $this->model_extension_module_tiarecolor->getSettings();
			$this->settings = TiarecolorSettings::upgrade(is_array($raw) ? $raw : array());
		}

		return array('retail' => (int)$this->config->get('config_customer_group_id'), 'master' => (int)$this->settings['master_group_id']);
	}

	/* ====================================================================== Вивантаження */
	public function export($file) {
		$groups = $this->groups();
		$header = array();
		$widths = array();

		foreach (self::$columns as $column) {
			$header[] = $column[0];
			$widths[] = $column[1];
		}

		$rows = array($header);
		$rrp = $this->rrpTable() ? $this->column("SELECT product_id, rrp FROM `" . DB_PREFIX . "tiarecolor_product`") : array();
		$seo = $this->column("SELECT SUBSTRING(query, 12) AS id, keyword FROM `" . DB_PREFIX . "seo_url` WHERE query LIKE 'product_id=%' AND store_id = '0' AND language_id = '" . $this->lang . "'");
		$master = $this->specials($groups['master']);
		$special = $groups['retail'] != $groups['master'] ? $this->specials($groups['retail']) : array();
		$cats = array();

		foreach ($this->db->query("SELECT product_id, category_id, main_category FROM `" . DB_PREFIX . "product_to_category` ORDER BY main_category DESC, category_id")->rows as $row) {
			$path = $this->path($row['category_id']);

			if ($path !== '') {
				$cats[$row['product_id']][] = $path;
			}
		}

		$query = $this->db->query("SELECT p.product_id, p.model, p.sku, p.price, p.quantity, p.status, p.image, m.name AS brand, pd.name, pd.tag, pd.description FROM `" . DB_PREFIX . "product` p LEFT JOIN `" . DB_PREFIX . "product_description` pd ON (pd.product_id = p.product_id AND pd.language_id = '" . $this->lang . "') LEFT JOIN `" . DB_PREFIX . "manufacturer` m ON (m.manufacturer_id = p.manufacturer_id) ORDER BY p.product_id");

		foreach ($query->rows as $p) {
			$id = (int)$p['product_id'];
			$rows[] = array(
				$id,
				$this->plain($p['model']),
				$this->plain($p['sku']),
				$this->plain($p['name']),
				$this->plain($p['brand']),
				isset($cats[$id]) ? implode('; ', $cats[$id]) : '',
				$this->number($p['price']),
				isset($master[$id]) ? $this->number($master[$id]) : '',
				isset($special[$id]) ? $this->number($special[$id]) : '',
				isset($rrp[$id]) && (float)$rrp[$id] > 0 ? $this->number($rrp[$id]) : '',
				(int)$p['quantity'],
				(int)$p['status'],
				$this->plain($p['tag']),
				(string)$p['image'],
				isset($seo[$id]) ? $seo[$id] : '',
				$this->plain($p['description'])
			);
		}

		// числові колонки: ID, ціни, кількість, статус
		TiarecolorXlsx::write($file, 'Товари', $rows, $widths, array(0, 6, 7, 8, 9, 10, 11));

		return count($rows) - 1;
	}

	/* ====================================================================== Завантаження */
	public function import($rows, $dry = false) {
		$report = array('updated' => 0, 'created' => 0, 'unchanged' => 0, 'skipped' => 0, 'errors' => array(), 'warnings' => array(), 'dry' => (bool)$dry, 'rows' => 0);

		if (!$rows) {
			$report['errors'][] = array('row' => 0, 'text' => 'Файл порожній.');

			return $report;
		}

		reset($rows);
		$head_row = key($rows);
		$map = array();

		foreach (array_shift($rows) as $i => $title) {
			$key = $this->headerKey($title);

			if ($key && !in_array($key, $map, true)) {
				$map[$i] = $key;
			}
		}

		if (!array_intersect($map, array('id', 'model', 'name'))) {
			$report['errors'][] = array('row' => $head_row + 1, 'text' => 'У першому рядку немає заголовків колонок (потрібні хоча б «ID» або «Модель» і «Назва»). Візьміть за основу файл, вивантажений тут.');

			return $report;
		}

		$groups = $this->groups();

		foreach ($rows as $index => $row) {
			$line = $index + 1;
			$cells = array();

			foreach ($map as $i => $key) {
				$cells[$key] = isset($row[$i]) ? trim((string)$row[$i]) : '';
			}

			if (implode('', $cells) === '') {
				continue;
			}

			$report['rows']++;

			try {
				$result = $this->importRow($cells, $groups, $dry, $line, $report);
				$report[$result]++;
			} catch (Exception $e) {
				$report['skipped']++;
				$report['errors'][] = array('row' => $line, 'text' => $e->getMessage());
			}
		}

		if (!$dry && ($report['updated'] || $report['created'])) {
			foreach (array('product', 'seopro', 'manufacturer', 'category') as $cache) {
				$this->cache->delete($cache);
			}
		}

		return $report;
	}

	/** Один рядок: 'updated' | 'created' | 'unchanged'; помилка — виняток (рядок пропущено) */
	private function importRow($c, $groups, $dry, $line, &$report) {
		$get = function ($key) use ($c) {
			return isset($c[$key]) ? $c[$key] : '';
		};

		// числа: «1 234,50», «1234.5 грн»
		$num = function ($key, $label) use ($get) {
			$raw = $get($key);

			if ($raw === '') {
				return null;
			}

			$clean = str_replace(array(' ', "\xc2\xa0", 'грн', '₴', ','), array('', '', '', '', '.'), utf8_strtolower($raw));

			if (!is_numeric($clean) || (float)$clean < 0) {
				throw new Exception('«' . $label . '»: «' . $raw . '» — не число.');
			}

			return (float)$clean;
		};

		$price = $num('price', 'Ціна');
		$master = $num('master', 'Ціна майстра');
		$special = $num('special', 'Акційна ціна');
		$rrp = $num('rrp', 'Рекомендована ціна');
		$quantity = $num('quantity', 'Кількість');
		$status = null;

		if ($get('status') !== '') {
			$s = utf8_strtolower($get('status'));

			if (in_array($s, array('1', 'так', 'увімк', 'увімкнено', 'yes', 'on', 'активний'), true)) {
				$status = 1;
			} elseif (in_array($s, array('0', 'ні', 'вимк', 'вимкнено', 'no', 'off', 'неактивний'), true)) {
				$status = 0;
			} else {
				throw new Exception('«Статус»: «' . $get('status') . '» — вкажіть 1 (показувати) або 0 (приховати).');
			}
		}

		// який товар
		$product = null;

		if ($get('id') !== '') {
			if (!ctype_digit($get('id'))) {
				throw new Exception('«ID»: «' . $get('id') . '» — має бути числом. Для нового товару лишіть ID порожнім.');
			}

			$product = $this->product((int)$get('id'));

			if (!$product) {
				throw new Exception('Товару з ID ' . $get('id') . ' немає на сайті. Для нового товару лишіть ID порожнім.');
			}
		} elseif ($get('model') !== '') {
			$found = $this->db->query("SELECT product_id FROM `" . DB_PREFIX . "product` WHERE model = '" . $this->db->escape($this->enc($get('model'))) . "' LIMIT 2");

			if ($found->num_rows > 1) {
				throw new Exception('Модель «' . $get('model') . '» є в кількох товарах — вкажіть ID.');
			}

			if ($found->num_rows) {
				$product = $this->product((int)$found->row['product_id']);
			}
		}

		$categories = $get('categories') !== '' ? $this->categories($get('categories'), $line, $report) : null;
		$image = null;

		if ($get('image') !== '') {
			$path = ltrim(str_replace('\\', '/', $get('image')), '/');
			$path = preg_replace('#^image/#', '', $path);

			if (strpos($path, '..') !== false || !is_file(DIR_IMAGE . $path)) {
				$report['warnings'][] = array('row' => $line, 'text' => 'Фото «' . $get('image') . '» не знайдено в папці image/ — фото не змінено.');
			} else {
				$image = $path;
			}
		}

		$seo = null;

		if ($get('seo') !== '') {
			$seo = utf8_strtolower(trim($get('seo'), '/ '));

			if (!preg_match('/^[a-z0-9\-_]+$/', $seo)) {
				$report['warnings'][] = array('row' => $line, 'text' => 'SEO-адреса «' . $get('seo') . '»: лише латиниця, цифри й дефіс — не змінено.');
				$seo = null;
			}
		}

		/* ---------- новий товар ---------- */
		if (!$product) {
			if ($get('name') === '') {
				throw new Exception('Новий товар без назви. Щоб оновити наявний — вкажіть його ID.');
			}

			if ($price === null) {
				throw new Exception('Новий товар «' . $get('name') . '» без ціни.');
			}

			$model = $get('model') !== '' ? $get('model') : ($get('sku') !== '' ? $get('sku') : '');

			if ($model === '') {
				throw new Exception('Новий товар «' . $get('name') . '» без моделі (або артикула).');
			}

			if ($dry) {
				return 'created';
			}

			$this->db->query("INSERT INTO `" . DB_PREFIX . "product` SET model = '" . $this->db->escape($this->enc(utf8_substr($model, 0, 64))) . "', sku = '" . $this->db->escape($this->enc(utf8_substr($get('sku'), 0, 64))) . "', upc = '', ean = '', jan = '', isbn = '', mpn = '', location = '', quantity = '" . (int)$quantity . "', minimum = '1', subtract = '1', stock_status_id = '" . (int)$this->config->get('config_stock_status_id') . "', date_available = CURDATE(), manufacturer_id = '" . (int)($get('brand') !== '' ? $this->brand($get('brand')) : 0) . "', shipping = '1', price = '" . (float)$price . "', points = '0', weight = '0', weight_class_id = '" . (int)$this->config->get('config_weight_class_id') . "', length = '0', width = '0', height = '0', length_class_id = '" . (int)$this->config->get('config_length_class_id') . "', status = '" . ($status === null ? 1 : $status) . "', tax_class_id = '0', sort_order = '0', image = '" . $this->db->escape((string)$image) . "', noindex = '1', date_added = NOW(), date_modified = NOW()");
			$product_id = (int)$this->db->getLastId();

			$name = $this->enc($get('name'));

			foreach ($this->db->query("SELECT language_id FROM `" . DB_PREFIX . "language`")->rows as $language) {
				$this->db->query("INSERT INTO `" . DB_PREFIX . "product_description` SET product_id = '" . $product_id . "', language_id = '" . (int)$language['language_id'] . "', name = '" . $this->db->escape($name) . "', description = '" . $this->db->escape($this->enc($get('description'))) . "', tag = '" . $this->db->escape($this->enc($get('tags'))) . "', meta_title = '" . $this->db->escape($name) . "', meta_description = '', meta_keyword = '', meta_h1 = ''");
			}

			$this->db->query("INSERT INTO `" . DB_PREFIX . "product_to_store` SET product_id = '" . $product_id . "', store_id = '0'");

			if ($categories) {
				$this->setCategories($product_id, $categories);
			}

			$this->setSeo($product_id, $seo !== null ? $seo : TiarecolorProse::slug($get('name')), $line, $report, $seo === null);

			foreach (array(array($groups['master'], $master), array($groups['retail'], $special)) as $pair) {
				if ($pair[1] > 0 && $pair[0]) {
					$this->setSpecial($product_id, $pair[0], $pair[1]);
				}
			}

			if ($rrp !== null && $this->rrpTable()) {
				$this->db->query("REPLACE INTO `" . DB_PREFIX . "tiarecolor_product` SET product_id = '" . $product_id . "', rrp = '" . (float)$rrp . "'");
			}

			$report['warnings'][] = array('row' => $line, 'text' => 'Створено товар ID ' . $product_id . ' «' . $get('name') . '».' . ($categories ? '' : ' Без категорії — додайте її, інакше товар видно лише в пошуку.'));

			return 'created';
		}

		/* ---------- наявний товар: лише те, що змінилось ---------- */
		$id = (int)$product['product_id'];
		$set = array();
		$changes = 0;

		foreach (array('model' => 64, 'sku' => 64) as $field => $max) {
			if ($get($field) !== '' && $this->plain($product[$field]) !== $get($field)) {
				$set[] = $field . " = '" . $this->db->escape($this->enc(utf8_substr($get($field), 0, $max))) . "'";
			}
		}

		if ($price !== null && abs($price - (float)$product['price']) > 0.0001) {
			$set[] = "price = '" . (float)$price . "'";
		}

		if ($quantity !== null && (int)$quantity !== (int)$product['quantity']) {
			$set[] = "quantity = '" . (int)$quantity . "'";
		}

		if ($status !== null && $status !== (int)$product['status']) {
			$set[] = "status = '" . $status . "'";
		}

		if ($image !== null && $image !== (string)$product['image']) {
			$set[] = "image = '" . $this->db->escape($image) . "'";
		}

		if ($get('brand') !== '' && utf8_strtolower($this->plain($product['brand'])) !== utf8_strtolower($get('brand'))) {
			$set[] = "manufacturer_id = '" . (int)($dry ? 0 : $this->brand($get('brand'))) . "'";
		}

		if ($set) {
			$changes++;

			if (!$dry) {
				$this->db->query("UPDATE `" . DB_PREFIX . "product` SET " . implode(', ', $set) . ", date_modified = NOW() WHERE product_id = '" . $id . "'");
			}
		}

		$desc = array();

		foreach (array('name' => 'name', 'tags' => 'tag', 'description' => 'description') as $key => $field) {
			if ($get($key) !== '' && $this->plain($product[$field]) !== $get($key)) {
				$desc[] = $field . " = '" . $this->db->escape($this->enc($get($key))) . "'";
			}
		}

		if ($desc) {
			$changes++;

			if (!$dry) {
				$this->db->query("UPDATE `" . DB_PREFIX . "product_description` SET " . implode(', ', $desc) . " WHERE product_id = '" . $id . "' AND language_id = '" . $this->lang . "'");
			}
		}

		if ($categories !== null && $categories) {
			$current = array_map('intval', $this->column("SELECT category_id, category_id AS c FROM `" . DB_PREFIX . "product_to_category` WHERE product_id = '" . $id . "'"));
			$wanted = array_map('intval', $categories);
			sort($current);
			$sorted = $wanted;
			sort($sorted);

			if ($current !== $sorted) {
				$changes++;

				if (!$dry) {
					$this->setCategories($id, $wanted);
				}
			}
		}

		foreach (array(array($groups['master'], $master, 'Ціна майстра'), array($groups['retail'], $special, 'Акційна ціна')) as $pair) {
			if ($pair[1] === null || !$pair[0] || ($pair[0] == $groups['master'] && $pair[2] == 'Акційна ціна')) {
				continue;
			}

			$now = $this->specials($pair[0], $id);
			$now = isset($now[$id]) ? (float)$now[$id] : 0;

			if (abs($now - $pair[1]) > 0.0001) {
				$changes++;

				if (!$dry) {
					$this->setSpecial($id, $pair[0], $pair[1]);
				}
			}
		}

		if ($rrp !== null && $this->rrpTable()) {
			$now = $this->db->query("SELECT rrp FROM `" . DB_PREFIX . "tiarecolor_product` WHERE product_id = '" . $id . "'");

			if (abs(($now->num_rows ? (float)$now->row['rrp'] : 0) - $rrp) > 0.0001) {
				$changes++;

				if (!$dry) {
					$this->db->query("REPLACE INTO `" . DB_PREFIX . "tiarecolor_product` SET product_id = '" . $id . "', rrp = '" . (float)$rrp . "'");
				}
			}
		}

		if ($seo !== null) {
			$now = $this->db->query("SELECT keyword FROM `" . DB_PREFIX . "seo_url` WHERE query = 'product_id=" . $id . "' AND store_id = '0' AND language_id = '" . $this->lang . "'");

			if (!$now->num_rows || $now->row['keyword'] !== $seo) {
				if ($this->seoTaken($seo, $id)) {
					$report['warnings'][] = array('row' => $line, 'text' => 'SEO-адреса «' . $seo . '» уже зайнята іншою сторінкою — не змінено.');
				} else {
					$changes++;

					if (!$dry) {
						$this->setSeo($id, $seo, $line, $report, false);
					}
				}
			}
		}

		return $changes ? 'updated' : 'unchanged';
	}

	/* ====================================================================== Допоміжне */
	private function product($product_id) {
		$query = $this->db->query("SELECT p.product_id, p.model, p.sku, p.price, p.quantity, p.status, p.image, m.name AS brand, pd.name, pd.tag, pd.description FROM `" . DB_PREFIX . "product` p LEFT JOIN `" . DB_PREFIX . "product_description` pd ON (pd.product_id = p.product_id AND pd.language_id = '" . $this->lang . "') LEFT JOIN `" . DB_PREFIX . "manufacturer` m ON (m.manufacturer_id = p.manufacturer_id) WHERE p.product_id = '" . (int)$product_id . "'");

		return $query->num_rows ? $query->row : null;
	}

	// діюча спецціна групи (як у кошику: без дат або в межах дат, за пріоритетом)
	private function specials($group_id, $product_id = 0) {
		$out = array();
		$query = $this->db->query("SELECT product_id, price FROM `" . DB_PREFIX . "product_special` WHERE customer_group_id = '" . (int)$group_id . "'" . ($product_id ? " AND product_id = '" . (int)$product_id . "'" : '') . " AND (date_start = '0000-00-00' OR date_start <= CURDATE()) AND (date_end = '0000-00-00' OR date_end > CURDATE()) ORDER BY priority DESC, price DESC");

		foreach ($query->rows as $row) {
			$out[(int)$row['product_id']] = $row['price'];   // останній = найвищий пріоритет (1) і найнижча ціна
		}

		return $out;
	}

	// ціна групи: усі старі спецціни групи прибираються, нова — без дат (0 — лише прибрати)
	private function setSpecial($product_id, $group_id, $price) {
		$this->db->query("DELETE FROM `" . DB_PREFIX . "product_special` WHERE product_id = '" . (int)$product_id . "' AND customer_group_id = '" . (int)$group_id . "'");

		if ($price > 0) {
			$this->db->query("INSERT INTO `" . DB_PREFIX . "product_special` SET product_id = '" . (int)$product_id . "', customer_group_id = '" . (int)$group_id . "', priority = '1', price = '" . (float)$price . "', date_start = '0000-00-00', date_end = '0000-00-00'");
		}
	}

	private function setCategories($product_id, $ids) {
		$this->db->query("DELETE FROM `" . DB_PREFIX . "product_to_category` WHERE product_id = '" . (int)$product_id . "'");

		foreach (array_values(array_unique($ids)) as $i => $category_id) {
			$this->db->query("INSERT INTO `" . DB_PREFIX . "product_to_category` SET product_id = '" . (int)$product_id . "', category_id = '" . (int)$category_id . "', main_category = '" . ($i ? 0 : 1) . "'");
		}
	}

	private function setSeo($product_id, $keyword, $line, &$report, $auto) {
		$keyword = trim($keyword, '-');

		if ($keyword === '') {
			return;
		}

		if ($auto) {
			$base = $keyword;

			for ($n = 2; $this->seoTaken($keyword, $product_id); $n++) {
				$keyword = $base . '-' . $n;
			}
		} elseif ($this->seoTaken($keyword, $product_id)) {
			$report['warnings'][] = array('row' => $line, 'text' => 'SEO-адреса «' . $keyword . '» уже зайнята — не змінено.');

			return;
		}

		$this->db->query("DELETE FROM `" . DB_PREFIX . "seo_url` WHERE query = 'product_id=" . (int)$product_id . "' AND store_id = '0' AND language_id = '" . $this->lang . "'");
		$this->db->query("INSERT INTO `" . DB_PREFIX . "seo_url` SET store_id = '0', language_id = '" . $this->lang . "', query = 'product_id=" . (int)$product_id . "', keyword = '" . $this->db->escape($keyword) . "'");
	}

	private function seoTaken($keyword, $product_id) {
		return (bool)$this->db->query("SELECT 1 FROM `" . DB_PREFIX . "seo_url` WHERE keyword = '" . $this->db->escape($keyword) . "' AND store_id = '0' AND query <> 'product_id=" . (int)$product_id . "' LIMIT 1")->num_rows;
	}

	// бренд за назвою; немає — створюється
	private function brand($name) {
		if ($this->brands === null) {
			$this->brands = array();

			foreach ($this->db->query("SELECT manufacturer_id, name FROM `" . DB_PREFIX . "manufacturer`")->rows as $row) {
				$this->brands[utf8_strtolower($this->plain($row['name']))] = (int)$row['manufacturer_id'];
			}
		}

		$key = utf8_strtolower($name);

		if (!isset($this->brands[$key])) {
			$this->db->query("INSERT INTO `" . DB_PREFIX . "manufacturer` SET name = '" . $this->db->escape($this->enc(utf8_substr($name, 0, 64))) . "', sort_order = '0'");
			$id = (int)$this->db->getLastId();
			$this->db->query("INSERT INTO `" . DB_PREFIX . "manufacturer_to_store` SET manufacturer_id = '" . $id . "', store_id = '0'");
			$slug = TiarecolorProse::slug($name);

			if ($slug !== '' && !$this->seoTaken($slug, 0)) {
				$this->db->query("INSERT INTO `" . DB_PREFIX . "seo_url` SET store_id = '0', language_id = '" . $this->lang . "', query = 'manufacturer_id=" . $id . "', keyword = '" . $this->db->escape($slug) . "'");
			}

			$this->brands[$key] = $id;
		}

		return $this->brands[$key];
	}

	// «Догляд > Шампуні; Фарбування» → id; невідомі — попередження
	private function categories($cell, $line, &$report) {
		$this->path(0);
		$byPath = array();
		$byName = array();

		foreach ($this->paths as $id => $path) {
			$byPath[$this->norm($path)] = $id;
			$parts = explode(' > ', $path);
			$byName[$this->norm(end($parts))][] = $id;
		}

		$ids = array();

		foreach (preg_split('/[;\n]+/u', $cell) as $item) {
			$item = trim($item);

			if ($item === '') {
				continue;
			}

			$key = $this->norm(preg_replace('#\s*[>/]\s*#u', ' > ', $item));

			if (isset($byPath[$key])) {
				$ids[] = $byPath[$key];
			} elseif (isset($byName[$key]) && count($byName[$key]) == 1) {
				$ids[] = $byName[$key][0];
			} elseif (isset($byName[$key])) {
				$report['warnings'][] = array('row' => $line, 'text' => 'Категорій «' . $item . '» кілька — вкажіть шлях, наприклад «Фарбування > Окисники». Пропущено.');
			} else {
				$report['warnings'][] = array('row' => $line, 'text' => 'Категорію «' . $item . '» не знайдено — пропущено (нові категорії створюються в адмінці).');
			}
		}

		return array_values(array_unique($ids));
	}

	private function path($category_id) {
		if ($this->paths === null) {
			$this->paths = array();
			$query = $this->db->query("SELECT cp.category_id, GROUP_CONCAT(cd.name ORDER BY cp.level SEPARATOR ' > ') AS path FROM `" . DB_PREFIX . "category_path` cp JOIN `" . DB_PREFIX . "category_description` cd ON (cd.category_id = cp.path_id AND cd.language_id = '" . $this->lang . "') GROUP BY cp.category_id");

			foreach ($query->rows as $row) {
				$this->paths[(int)$row['category_id']] = $this->plain($row['path']);
			}
		}

		return isset($this->paths[$category_id]) ? $this->paths[$category_id] : '';
	}

	private function headerKey($title) {
		$norm = function ($text) {
			return preg_replace('/[^\p{L}\p{N}]+/u', '', utf8_strtolower((string)$text));
		};
		$key = $norm($title);

		// заголовки з вивантаження + інші поширені написи
		foreach (self::$columns as $column => $info) {
			if ($norm($info[0]) === $key) {
				return $column;
			}
		}

		return isset(self::$aliases[$key]) ? self::$aliases[$key] : null;
	}

	private function norm($text) {
		return preg_replace('/\s+/u', ' ', utf8_strtolower(trim($text)));
	}

	private function column($sql) {
		$out = array();

		foreach ($this->db->query($sql)->rows as $row) {
			$values = array_values($row);
			$out[$values[0]] = $values[1];
		}

		return $out;
	}

	private function rrpTable() {
		static $exists = null;

		if ($exists === null) {
			$exists = (bool)$this->db->query("SHOW TABLES LIKE '" . DB_PREFIX . "tiarecolor_product'")->num_rows;
		}

		return $exists;
	}

	// у базі тексти OpenCart зберігаються з HTML-сутностями (як після форми адмінки)
	private function plain($value) {
		return html_entity_decode((string)$value, ENT_QUOTES, 'UTF-8');
	}

	private function enc($value) {
		return htmlspecialchars((string)$value, ENT_COMPAT, 'UTF-8');
	}

	private function number($value) {
		return rtrim(rtrim(number_format((float)$value, 2, '.', ''), '0'), '.');
	}
}
