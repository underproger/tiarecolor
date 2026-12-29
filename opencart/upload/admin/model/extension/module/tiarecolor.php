<?php
/**
 * Tiarecolor — налаштування теми й заявки майстрів (адмінка).
 * Налаштування — один рядок oc_setting: key = module_tiarecolor_settings, code = tiarecolor_theme, JSON.
 * Код tiarecolor_theme (а не module_tiarecolor) — щоб «Видалити» модуль у списку розширень не стерло налаштування теми.
 * Заявки майстрів — таблиця oc_tiarecolor_verify (одна заявка на покупця).
 */
class ModelExtensionModuleTiarecolor extends Model {
	const KEY = 'module_tiarecolor_settings';
	const CODE = 'tiarecolor_theme';

	/* ---------- Налаштування ---------- */
	public function getSettings() {
		$query = $this->db->query("SELECT value FROM " . DB_PREFIX . "setting WHERE store_id = '0' AND `key` = '" . self::KEY . "' LIMIT 1");

		$settings = $query->num_rows ? json_decode($query->row['value'], true) : array();

		return is_array($settings) ? $settings : array();
	}

	public function saveSettings($settings) {
		$this->db->query("DELETE FROM " . DB_PREFIX . "setting WHERE store_id = '0' AND `key` = '" . self::KEY . "'");
		$this->db->query("INSERT INTO " . DB_PREFIX . "setting SET store_id = '0', code = '" . self::CODE . "', `key` = '" . self::KEY . "', value = '" . $this->db->escape(json_encode($settings, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) . "', serialized = '1'");
		$this->clearLists();
	}

	/* Кеш списків товарів і лічильників фільтра: змінились товари, об'єми або налаштування карток */
	public function clearLists() {
		$this->cache->delete('product');

		if ($this->db->query("SHOW TABLES LIKE '" . DB_PREFIX . "ocfilter_cache'")->num_rows) {
			$this->db->query("DELETE FROM `" . DB_PREFIX . "ocfilter_cache`");
		}
	}

	// новий відсоток реферального кешбеку — і для вже зареєстрованих учасників
	public function updateCommission($commission) {
		$this->db->query("UPDATE " . DB_PREFIX . "customer_affiliate SET commission = '" . (float)$commission . "'");
	}

	/* ---------- Заявки майстрів ---------- */
	// товар: рекомендована ціна продажу (для майстрів), група об'ємів і відтінків, відтінок і колір для кружечка
	public function productTable() {
		static $ready = false;

		if ($ready) {
			return;
		}

		$ready = true;
		$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "tiarecolor_product` (`product_id` int(11) NOT NULL, `rrp` decimal(15,4) NOT NULL DEFAULT '0.0000', `variant` varchar(64) NOT NULL DEFAULT '', PRIMARY KEY (`product_id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");

		if (!$this->db->query("SHOW COLUMNS FROM `" . DB_PREFIX . "tiarecolor_product` LIKE 'variant'")->num_rows) {
			$this->db->query("ALTER TABLE `" . DB_PREFIX . "tiarecolor_product` ADD COLUMN `variant` varchar(64) NOT NULL DEFAULT ''");
		}

		// остання ціна, порахована із закупівлі: за нею видно, чи змінювали ціну вручну
		if (!$this->db->query("SHOW COLUMNS FROM `" . DB_PREFIX . "tiarecolor_product` LIKE 'price_calc'")->num_rows) {
			$this->db->query("ALTER TABLE `" . DB_PREFIX . "tiarecolor_product` ADD COLUMN `price_calc` decimal(15,4) NOT NULL DEFAULT '0.0000', ADD COLUMN `master_calc` decimal(15,4) NOT NULL DEFAULT '0.0000'");
		}

		// кожен відтінок — окремий товар; tile — картинка кольору для кружечка, якщо фото товару для нього не годиться
		if (!$this->db->query("SHOW COLUMNS FROM `" . DB_PREFIX . "tiarecolor_product` LIKE 'shade'")->num_rows) {
			$this->db->query("ALTER TABLE `" . DB_PREFIX . "tiarecolor_product` ADD COLUMN `shade` varchar(128) NOT NULL DEFAULT '', ADD COLUMN `tile` varchar(255) NOT NULL DEFAULT ''");
		}

		require_once(DIR_SYSTEM . 'library/tiarecolor/units.php');
		$units = new TiarecolorUnits($this->registry);
		$units->table();
	}

	public function videoTable() {
		$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "tiarecolor_video` (
			`video_id` int(11) NOT NULL AUTO_INCREMENT,
			`type` varchar(16) NOT NULL DEFAULT 'learn',
			`title` varchar(255) NOT NULL,
			`author` varchar(160) NOT NULL DEFAULT '',
			`text` text NOT NULL,
			`link` varchar(500) NOT NULL DEFAULT '',
			`file` varchar(255) NOT NULL DEFAULT '',
			`poster` varchar(255) NOT NULL DEFAULT '',
			`duration` int(11) NOT NULL DEFAULT '0',
			`sort_order` int(11) NOT NULL DEFAULT '0',
			`status` tinyint(1) NOT NULL DEFAULT '1',
			`date_added` datetime NOT NULL,
			PRIMARY KEY (`video_id`),
			KEY `type` (`type`,`status`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
	}

	public function subscriberTable() {
		$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "tiarecolor_subscriber` (`subscriber_id` int(11) NOT NULL AUTO_INCREMENT, `email` varchar(96) NOT NULL, `status` tinyint(1) NOT NULL DEFAULT '1', `ip` varchar(45) NOT NULL DEFAULT '', `date_added` datetime NOT NULL, PRIMARY KEY (`subscriber_id`), UNIQUE KEY `email` (`email`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
	}

	public function createTable() {
		$this->productTable();
		$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "tiarecolor_verify` (
			`customer_id` int(11) NOT NULL,
			`status` varchar(16) NOT NULL DEFAULT 'wait',
			`data` mediumtext NOT NULL,
			`reason` text NOT NULL,
			`date_added` datetime NOT NULL,
			`date_modified` datetime NOT NULL,
			PRIMARY KEY (`customer_id`),
			KEY `status` (`status`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");

		$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "tiarecolor_article` (`article_id` int(11) NOT NULL, `language_id` int(11) NOT NULL, `lead` text NOT NULL, `tags` varchar(500) NOT NULL DEFAULT '', `cta_text` varchar(255) NOT NULL DEFAULT '', `cta_link` varchar(500) NOT NULL DEFAULT '', PRIMARY KEY (`article_id`,`language_id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");

		$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "tiarecolor_page` (
			`page_key` varchar(32) NOT NULL,
			`data` mediumtext NOT NULL,
			`date_modified` datetime NOT NULL,
			PRIMARY KEY (`page_key`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");

		$this->orderTables();
	}

	/* ---------- Онлайн-оплати й доставка «Новою Поштою» (накладні) ---------- */
	public function orderTables() {
		require_once(DIR_SYSTEM . 'library/tiarecolor/tables.php');
		TiarecolorTables::orders($this->db);
	}

	/* ---------- Інформаційні сторінки з полів (oc_tiarecolor_page) ---------- */
	public function getPage($key) {
		$this->createTable();

		$query = $this->db->query("SELECT data, date_modified FROM `" . DB_PREFIX . "tiarecolor_page` WHERE page_key = '" . $this->db->escape($key) . "'");

		if (!$query->num_rows) {
			return null;
		}

		$data = json_decode($query->row['data'], true);

		return is_array($data) ? array('data' => $data, 'date_modified' => $query->row['date_modified']) : null;
	}

	public function savePage($key, $data) {
		$this->createTable();

		$this->db->query("REPLACE INTO `" . DB_PREFIX . "tiarecolor_page` SET page_key = '" . $this->db->escape($key) . "', data = '" . $this->db->escape(json_encode($data, JSON_UNESCAPED_UNICODE)) . "', date_modified = NOW()");
	}

	public function deletePage($key) {
		$this->createTable();

		$this->db->query("DELETE FROM `" . DB_PREFIX . "tiarecolor_page` WHERE page_key = '" . $this->db->escape($key) . "'");
	}

	// заявки, подані до появи таблиці (лежали в custom_field покупця) — переносимо один раз
	public function migrateLegacy() {
		$query = $this->db->query("SELECT c.customer_id, c.custom_field FROM " . DB_PREFIX . "customer c LEFT JOIN " . DB_PREFIX . "tiarecolor_verify v ON (v.customer_id = c.customer_id) WHERE v.customer_id IS NULL AND c.custom_field LIKE '%tc\\_verify%'");

		foreach ($query->rows as $row) {
			$fields = json_decode($row['custom_field'], true);

			if (is_array($fields) && !empty($fields['tc_verify']) && is_array($fields['tc_verify'])) {
				$request = $fields['tc_verify'];
				$status = !empty($request['status']) ? $request['status'] : 'wait';
				$date = !empty($request['date']) ? date('Y-m-d H:i:s', strtotime($request['date'])) : date('Y-m-d H:i:s');

				unset($request['status']);

				$this->db->query("INSERT IGNORE INTO " . DB_PREFIX . "tiarecolor_verify SET customer_id = '" . (int)$row['customer_id'] . "', status = '" . $this->db->escape($status) . "', data = '" . $this->db->escape(json_encode($request, JSON_UNESCAPED_UNICODE)) . "', reason = '', date_added = '" . $this->db->escape($date) . "', date_modified = '" . $this->db->escape($date) . "'");
			}
		}
	}

	private function statusSql($status, $master_group_id) {
		$master = (int)$master_group_id;

		if ($status == 'ok') {
			return " AND (v.status = 'ok' OR c.customer_group_id = '" . $master . "')";
		} elseif ($status == 'wait') {
			return " AND v.status = 'wait' AND c.customer_group_id <> '" . $master . "'";
		} elseif ($status == 'rejected') {
			return " AND v.status = 'rejected' AND c.customer_group_id <> '" . $master . "'";
		}

		return '';
	}

	public function getRequests($status, $master_group_id, $start = 0, $limit = 20) {
		$sql = "SELECT v.*, c.firstname, c.lastname, c.email, c.telephone, c.customer_group_id, cgd.name AS customer_group FROM " . DB_PREFIX . "tiarecolor_verify v INNER JOIN " . DB_PREFIX . "customer c ON (c.customer_id = v.customer_id) LEFT JOIN " . DB_PREFIX . "customer_group_description cgd ON (cgd.customer_group_id = c.customer_group_id AND cgd.language_id = '" . (int)$this->config->get('config_language_id') . "') WHERE 1" . $this->statusSql($status, $master_group_id);
		$sql .= " ORDER BY (v.status = 'wait' AND c.customer_group_id <> '" . (int)$master_group_id . "') DESC, v.date_modified DESC LIMIT " . (int)$start . "," . (int)$limit;

		return $this->db->query($sql)->rows;
	}

	public function getTotalRequests($status, $master_group_id) {
		$query = $this->db->query("SELECT COUNT(*) AS total FROM " . DB_PREFIX . "tiarecolor_verify v INNER JOIN " . DB_PREFIX . "customer c ON (c.customer_id = v.customer_id) WHERE 1" . $this->statusSql($status, $master_group_id));

		return (int)$query->row['total'];
	}

	public function getRequest($customer_id) {
		$query = $this->db->query("SELECT v.*, c.firstname, c.lastname, c.email, c.customer_group_id FROM " . DB_PREFIX . "tiarecolor_verify v INNER JOIN " . DB_PREFIX . "customer c ON (c.customer_id = v.customer_id) WHERE v.customer_id = '" . (int)$customer_id . "'");

		return $query->row;
	}

	public function approve($customer_id, $master_group_id) {
		$this->db->query("UPDATE " . DB_PREFIX . "customer SET customer_group_id = '" . (int)$master_group_id . "' WHERE customer_id = '" . (int)$customer_id . "'");
		$this->db->query("UPDATE " . DB_PREFIX . "tiarecolor_verify SET status = 'ok', reason = '', date_modified = NOW() WHERE customer_id = '" . (int)$customer_id . "'");
	}

	public function reject($customer_id, $reason, $retail_group_id) {
		// якщо майстра вже було підтверджено — повертаємо в роздрібну групу
		$this->db->query("UPDATE " . DB_PREFIX . "customer SET customer_group_id = '" . (int)$retail_group_id . "' WHERE customer_id = '" . (int)$customer_id . "' AND customer_group_id <> '" . (int)$retail_group_id . "'");
		$this->db->query("UPDATE " . DB_PREFIX . "tiarecolor_verify SET status = 'rejected', reason = '" . $this->db->escape($reason) . "', date_modified = NOW() WHERE customer_id = '" . (int)$customer_id . "'");
	}

	public function deleteRequest($customer_id) {
		$this->db->query("DELETE FROM " . DB_PREFIX . "tiarecolor_verify WHERE customer_id = '" . (int)$customer_id . "'");
	}

	/* ---------- Подія меню адмінки ---------- */
	public function addEvents() {
		$this->db->query("DELETE FROM " . DB_PREFIX . "event WHERE code = 'tiarecolor_admin'");
		$this->db->query("INSERT INTO " . DB_PREFIX . "event SET code = 'tiarecolor_admin', `trigger` = 'admin/view/common/column_left/before', action = 'extension/module/tiarecolor/menu', status = '1', sort_order = '0'");
		$this->db->query("INSERT INTO " . DB_PREFIX . "event SET code = 'tiarecolor_admin', `trigger` = 'admin/view/catalog/information_form/after', action = 'extension/module/tiarecolor/infonotice', status = '1', sort_order = '0'");
		$this->db->query("INSERT INTO " . DB_PREFIX . "event SET code = 'tiarecolor_admin', `trigger` = 'admin/view/blog/*/after', action = 'extension/module/tiarecolor/blognotice', status = '1', sort_order = '0'");
		foreach (array('addArticle', 'editArticle', 'deleteArticle') as $method) {
			$this->db->query("INSERT INTO " . DB_PREFIX . "event SET code = 'tiarecolor_admin', `trigger` = 'admin/model/blog/article/" . $method . "/after', action = 'extension/module/tiarecolor/blogsave', status = '1', sort_order = '0'");
		}
		$this->db->query("INSERT INTO " . DB_PREFIX . "event SET code = 'tiarecolor_admin', `trigger` = 'admin/view/mail/*/after', action = 'extension/tiarecolor/mail/view', status = '1', sort_order = '0'");
		// великі форми (товар зі 100+ відтінками, опція «Відтінок»): усі поля одним рядком, інакше PHP відкидає понад max_input_vars
		$this->db->query("INSERT INTO " . DB_PREFIX . "event SET code = 'tiarecolor_admin', `trigger` = 'admin/view/common/header/before', action = 'extension/module/tiarecolor/adminhead', status = '1', sort_order = '0'");
		$this->db->query("INSERT INTO " . DB_PREFIX . "event SET code = 'tiarecolor_admin', `trigger` = 'admin/controller/*/before', action = 'extension/module/tiarecolor/unpack', status = '1', sort_order = '0'");
		// поля теми в товарі: об'єми, вкладки, рекомендована ціна
		$this->db->query("INSERT INTO " . DB_PREFIX . "event SET code = 'tiarecolor_admin', `trigger` = 'admin/view/catalog/product_form/before', action = 'extension/module/tiarecolor/productformbefore', status = '1', sort_order = '0'");
		$this->db->query("INSERT INTO " . DB_PREFIX . "event SET code = 'tiarecolor_admin', `trigger` = 'admin/view/catalog/product_form/after', action = 'extension/module/tiarecolor/productform', status = '1', sort_order = '0'");
		foreach (array('addProduct', 'editProduct', 'deleteProduct') as $method) {
			$this->db->query("INSERT INTO " . DB_PREFIX . "event SET code = 'tiarecolor_admin', `trigger` = 'admin/model/catalog/product/" . $method . "/after', action = 'extension/module/tiarecolor/productsave', status = '1', sort_order = '0'");
		}
		// оплата й накладна Нової Пошти на сторінці замовлення
		$this->db->query("INSERT INTO " . DB_PREFIX . "event SET code = 'tiarecolor_admin', `trigger` = 'admin/view/sale/order_info/after', action = 'extension/tiarecolor/order/panel', status = '1', sort_order = '0'");
		// порожня SEO-адреса складається з назви
		foreach (array('catalog/category/addCategory', 'catalog/category/editCategory', 'catalog/manufacturer/addManufacturer', 'catalog/manufacturer/editManufacturer', 'catalog/information/addInformation', 'catalog/information/editInformation', 'blog/category/addCategory', 'blog/category/editCategory') as $method) {
			$this->db->query("INSERT INTO " . DB_PREFIX . "event SET code = 'tiarecolor_admin', `trigger` = 'admin/model/" . $method . "/after', action = 'extension/module/tiarecolor/seosave', status = '1', sort_order = '0'");
		}
	}

	public function deleteEvents() {
		$this->db->query("DELETE FROM " . DB_PREFIX . "event WHERE code = 'tiarecolor_admin'");
	}
}
