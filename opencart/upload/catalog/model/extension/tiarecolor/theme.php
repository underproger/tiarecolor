<?php
/**
 * Tiarecolor — спільні дані теми: налаштування, картка товару, меню, «Раніше переглянуті».
 * Сумісно з OpenCart 3.0.3.x–3.0.4.x, PHP 7.2–8.3.
 */
class ModelExtensionTiarecolorTheme extends Model {
	// OpenCart створює для кожного методу моделі окремий екземпляр, тому пораховане за запит — у статичних полях, спільних для всіх
	private static $settings = null;
	private static $wishlist = null;
	private static $categories = null;
	private static $links = null;
	private static $menu_key = null;
	private static $counts = null;
	private static $counts_key = '';
	private static $counts_new = false;
	private static $masters_root = null;
	private static $volume_map = null;
	private static $volume_groups = null;
	private static $volume_hidden = array();
	private static $found_order = '';
	private static $fields = null;
	private static $shade_map = null;
	private static $retail_group = null;
	private static $units = array();
	private static $products_mark = null;
	private static $bonus_free = null;

	/* ---------- Налаштування (module_tiarecolor_settings в oc_setting; значення за замовчуванням — system/library/tiarecolor/settings.php) ---------- */
	public function settings() {
		if (self::$settings === null) {
			require_once(DIR_SYSTEM . 'library/tiarecolor/settings.php');

			$saved = $this->config->get('module_tiarecolor_settings');

			if (is_string($saved)) {
				$saved = json_decode($saved, true);
			}

			self::$settings = TiarecolorSettings::upgrade($saved);
		}

		return self::$settings;
	}

	/* ---------- Листи: бренд для шапки й підвалу (system/library/tiarecolor/mail.php) ---------- */
	public function mailBrand() {
		require_once(DIR_SYSTEM . 'library/tiarecolor/mail.php');

		$url = $this->config->get('config_secure') ? $this->config->get('config_ssl') : $this->config->get('config_url');
		$links = $this->links();

		return TiarecolorMail::brand($this->settings(), $this->config->get('config_name'), $url ? $url : HTTP_SERVER, array(
			'catalog' => $links['catalog'],
			'sale'    => $links['special'],
			'account' => $links['account']
		));
	}

	/* ---------- Накопичувальна знижка ---------- */
	// статуси оплачених замовлень (налаштування теми → «Бонуси й майстри»)
	public function paidStatuses() {
		$ids = array_filter(array_map('intval', (array)$this->get('discount_statuses', array())));

		// нічого не вибрано — жодне замовлення не рахується (0 — це незавершені замовлення-чернетки)
		return $ids ? $ids : array(-1);
	}

	// сума оплачених замовлень покупця (без доставки: підказка в кошику рахує шлях до наступного рівня теж без неї)
	public function paidSum($customer_id) {
		if (!(int)$customer_id) {
			return 0.0;
		}

		$query = $this->db->query("SELECT SUM(GREATEST(o.total - IFNULL((SELECT SUM(ot.value) FROM " . DB_PREFIX . "order_total ot WHERE ot.order_id = o.order_id AND ot.code = 'shipping'), 0), 0)) AS total FROM `" . DB_PREFIX . "order` o WHERE o.customer_id = '" . (int)$customer_id . "' AND o.order_status_id IN (" . implode(',', $this->paidStatuses()) . ")");

		return (float)$query->row['total'];
	}

	/**
	 * Рівень покупця: без аргументів — поточного (з акаунта). Гостю — null.
	 * master — чи це майстер (окрема таблиця рівнів), active — чи увімкнена знижка, decimal-рядки для виводу.
	 */
	public function level($customer_id = null, $group_id = null) {
		if ($customer_id === null) {
			if (!$this->customer->isLogged()) {
				return null;
			}

			$customer_id = (int)$this->customer->getId();
			$group_id = (int)$this->customer->getGroupId();
		} elseif ($group_id === null) {
			$row = $this->db->query("SELECT customer_group_id FROM " . DB_PREFIX . "customer WHERE customer_id = '" . (int)$customer_id . "'")->row;
			$group_id = $row ? (int)$row['customer_group_id'] : 0;
		}

		$master = (int)$group_id == (int)$this->get('master_group_id');
		$info = TiarecolorSettings::level($this->get($master ? 'discount_master' : 'discount_retail', array()), $this->paidSum($customer_id));
		$info['master'] = $master;
		$info['active'] = (bool)$this->get('discount_status');

		if (!$info['active']) {
			$info['percent'] = 0;
		}

		return $info;
	}

	/** Назва рівня: своя з налаштувань («Silver») або «Рівень 2» */
	public function levelName($number, $name = '') {
		return $name !== '' ? htmlspecialchars(html_entity_decode($name, ENT_QUOTES, 'UTF-8'), ENT_QUOTES, 'UTF-8') : 'Рівень ' . (int)$number;
	}

	// 2.5 → «2,5»; 2 → «2»
	public function pct($value) {
		return rtrim(rtrim(number_format((float)$value, 2, ',', ''), '0'), ',');
	}

	/* Вміст інформаційної сторінки з редактора «Сторінки» (oc_tiarecolor_page); null — ще не зберігали (тоді вміст з вёрстки) */
	public function page($key) {
		$query = $this->db->query("SHOW TABLES LIKE '" . DB_PREFIX . "tiarecolor_page'");

		if (!$query->num_rows) {
			return null;
		}

		$query = $this->db->query("SELECT data FROM `" . DB_PREFIX . "tiarecolor_page` WHERE page_key = '" . $this->db->escape($key) . "'");

		if (!$query->num_rows) {
			return null;
		}

		$data = json_decode($query->row['data'], true);

		return is_array($data) ? $data : null;
	}

	public function get($key, $default = null) {
		$s = $this->settings();

		return isset($s[$key]) ? $s[$key] : $default;
	}

	/** Поріг безкоштовної доставки, грн: у майстрів свій. Без аргументу — для поточного покупця; 0 — безкоштовної доставки немає */
	public function freeShipping($group_id = null) {
		$master = $group_id === null ? $this->isMaster() : (int)$group_id == (int)$this->get('master_group_id');

		return (int)$this->get($master ? 'free_shipping_master' : 'free_shipping');
	}

	/** Текст верхньої смуги: {сума} → поріг безкоштовної доставки цього покупця (порогу немає — смуга не показується) */
	public function topbar() {
		$text = (string)$this->get('topbar');

		if (!preg_match('/\{(сума|sum)\}/iu', $text)) {
			return $text;
		}

		$free = $this->freeShipping();

		return $free > 0 ? preg_replace('/\{(сума|sum)\}/iu', TiarecolorSettings::sum($free), $text) : '';
	}

	/* Доставка «Нова Пошта» без API коштує в замовленні 0: «безкоштовно» від порогу з налаштувань теми (за сумою товарів), інакше — за тарифами перевізника.
	   Те саме правило, що в кошику й моделі доставки; для листів і сторінки замовлення в кабінеті ($group_id — група покупця в замовленні) */
	public function shippingText($goods, $group_id = null) {
		$free = $this->freeShipping($group_id);

		return $free && (float)$goods >= $free ? 'безкоштовно' : 'за тарифами перевізника';
	}

	public function assets() {
		return 'catalog/view/theme/' . $this->themeDir() . '/assets/';
	}

	public function themeDir() {
		if ($this->config->get('config_theme') == 'default') {
			return $this->config->get('theme_default_directory');
		}

		return $this->config->get('config_theme');
	}

	public function imageSize($key) {
		$prefix = 'theme_' . $this->config->get('config_theme') . '_image_' . $key;

		return array((int)$this->config->get($prefix . '_width') ?: 480, (int)$this->config->get($prefix . '_height') ?: 480);
	}

	/* ---------- Посилання на службові сторінки ---------- */
	public function links() {
		if (self::$links !== null) {
			return self::$links;
		}

		$info = $this->get('info');
		$links = array();

		foreach ($info as $key => $information_id) {
			$links[$key] = $this->url->link('information/information', 'information_id=' . (int)$information_id);
		}

		$links['home']     = $this->url->link('common/home');
		$links['contact']  = $this->url->link('information/contact');
		$links['special']  = $this->url->link('product/special');
		$links['catalog']  = $this->url->link('extension/tiarecolor/products');
		$links['latest']   = $this->url->link('extension/tiarecolor/products/latest');
		$links['hits']     = $this->url->link('extension/tiarecolor/products/hits');
		$links['brands']   = $this->url->link('product/manufacturer');
		$links['search']   = $this->url->link('product/search');
		// дія форми пошуку: GET відкидає параметри з action, тому беремо адресу «з параметром» — SEO Pro дає /poshuk/ без зайвого 301
		$links['search_form'] = preg_replace('/\?.*$/', '', str_replace('&amp;', '&', $this->url->link('product/search', 'search=')));
		$links['account']  = $this->url->link('account/account', '', true);
		$links['login']    = $this->url->link('account/login', '', true);
		$links['register'] = $this->url->link('account/register', '', true);
		$links['register_master'] = $this->url->link('account/register', 'master=1', true);   // та сама сторінка, одразу обрано «Майстер / салон»
		$links['verify']   = $this->url->link('extension/tiarecolor/account/verify', '', true);
		$links['wishlist'] = $this->url->link('account/wishlist', '', true);
		$links['order']    = $this->url->link('account/order', '', true);
		$links['return_add'] = $this->url->link('account/return/add', '', true);
		$links['sitemap']  = $this->url->link('information/sitemap');
		$links['logout']   = $this->url->link('account/logout', '', true);
		$links['cart']     = $this->url->link('checkout/cart');
		$links['checkout'] = $this->url->link('checkout/checkout', '', true);
		$links['blog']     = $this->url->link('blog/latest');
		$links['voucher']  = $this->url->link('account/voucher', '', true);
		// «Навчання»: окрема сторінка з налаштувань теми або блог «Навчання та гайди»
		$links['learn']    = $this->get('learn_href') ? html_entity_decode($this->get('learn_href'), ENT_QUOTES, 'UTF-8') : $links['blog'];

		return self::$links = $links;
	}

	/* Мітка дерева розділів: змінюється, коли розділ додають, видаляють або зберігають */
	private function treeMark() {
		$tree = $this->db->query("SELECT COUNT(*) AS total, MAX(date_modified) AS changed FROM " . DB_PREFIX . "category")->row;

		return $tree['total'] . '|' . $tree['changed'];
	}

	/* Меню з посиланнями — у кеші: на кожне посилання йде кілька запитів до таблиці SEO-адрес, а розділів під вісім десятків. Ключ міняється разом
	   із розділами, їхніми адресами, мовою, адресою сайту та налаштуваннями; після зміни товарів OpenCart скидає «product.*» сам */
	private function menuCache($name, $rows = null) {
		if (self::$menu_key === null) {
			$seo = $this->db->query("SELECT COUNT(*) AS total, SUM(CRC32(CONCAT(query, '=', keyword))) AS mark FROM " . DB_PREFIX . "seo_url WHERE query LIKE 'category_id=%'")->row;
			$mark = array($this->url->link('common/home'), (int)$this->config->get('config_language_id'), (int)$this->get('volumes_one'), (int)$this->get('hide_empty'), $this->mastersRoot(), $this->config->get('config_product_count'), $this->config->get('config_seo_url'), $this->treeMark(), $seo['total'], $seo['mark']);
			self::$menu_key = 'product.tcmenu.' . (int)$this->config->get('config_store_id') . '.' . md5(implode('|', $mark));
		}

		if ($rows === null) {
			return $this->cache->get(self::$menu_key . '.' . $name);
		}

		$this->cache->set(self::$menu_key . '.' . $name, $rows);
	}

	private function menuImage($image) {
		return $image && is_file(DIR_IMAGE . $image) ? $this->model_tool_image->resize($image, 80, 80) : '';
	}

	/* ---------- Дерево категорій (2 рівні) з кількістю товарів ---------- */
	public function categories() {
		if (self::$categories === null) {
			$this->load->model('tool/image');
			$rows = $this->menuCache('categories');

			if (!is_array($rows)) {
				$rows = $this->categoryRows();
				$this->menuCache('categories', $rows);
			}

			foreach ($rows as &$row) {
				$row['image'] = $this->menuImage($row['image']);
			}

			unset($row);
			self::$categories = $rows;
		}

		return self::$categories;
	}

	private function categoryRows() {
		$this->load->model('catalog/category');
		$this->load->model('catalog/product');

		$rows = array();

		foreach ($this->model_catalog_category->getCategories(0) as $category) {
			$children = array();

			foreach ($this->model_catalog_category->getCategories($category['category_id']) as $child) {
				$total = $this->countProducts($child['category_id']);

				if (!$total && $this->get('hide_empty')) {
					continue;
				}

				$children[] = array(
					'category_id' => $child['category_id'],
					'name'        => $child['name'],
					'href'        => $this->url->link('product/category', 'path=' . $category['category_id'] . '_' . $child['category_id']),
					'total'       => $total
				);
			}

			if ($this->get('hide_empty') && !$children && !$this->countProducts($category['category_id'])) {
				continue;
			}

			$rows[] = array(
				'category_id' => $category['category_id'],
				'name'        => $category['name'],
				'top'         => (int)$category['top'],
				'image'       => $category['image'],
				'href'        => $this->url->link('product/category', 'path=' . $category['category_id']),
				'total'       => $this->countProducts($category['category_id']),
				'children'    => $children
			);
		}

		return $rows;
	}

	/* ---------- «Для майстрів»: корінь з налаштувань теми, інакше — категорія з SEO-адресою tovary-dlia-maistriv ---------- */
	public function mastersRoot() {
		if (self::$masters_root === null) {
			self::$masters_root = 0;
			$id = (int)$this->get('masters_category');

			if (!$id) {
				$query = $this->db->query("SELECT query FROM `" . DB_PREFIX . "seo_url` WHERE keyword = 'tovary-dlia-maistriv' AND query LIKE 'category_id=%' AND store_id = '" . (int)$this->config->get('config_store_id') . "' LIMIT 1");
				$id = $query->num_rows ? (int)substr($query->row['query'], 12) : 0;
			}

			if ($id) {
				$this->load->model('catalog/category');
				$category = $this->model_catalog_category->getCategory($id);

				if ($category && !(int)$category['parent_id']) {
					self::$masters_root = $id;
				}
			}
		}

		return self::$masters_root;
	}

	/** Дерево розділу «Для майстрів»: групи (картинка 80×80) з пунктами. null — розділу немає або він порожній */
	public function masters() {
		$root_id = $this->mastersRoot();

		if (!$root_id) {
			return null;
		}

		$this->load->model('tool/image');
		$tree = $this->menuCache('masters');

		if (!is_array($tree)) {
			$tree = $this->masterRows($root_id);
			$this->menuCache('masters', $tree);
		}

		if (!$tree) {
			return null;
		}

		foreach ($tree['groups'] as &$group) {
			$group['image'] = $this->menuImage($group['image']);
		}

		unset($group);

		return $tree;
	}

	private function masterRows($root_id) {
		$this->load->model('catalog/category');
		$this->load->model('catalog/product');

		$root = $this->model_catalog_category->getCategory($root_id);
		$groups = array();

		foreach ($this->model_catalog_category->getCategories($root_id) as $group) {
			$children = array();

			$hide = (bool)$this->get('hide_empty');

			foreach ($this->model_catalog_category->getCategories($group['category_id']) as $child) {
				if ($hide && !$this->countProducts($child['category_id'])) {
					continue;
				}

				$children[] = array(
					'category_id' => $child['category_id'],
					'name' => $child['name'],
					'href' => $this->url->link('product/category', 'path=' . $root_id . '_' . $group['category_id'] . '_' . $child['category_id'])
				);
			}

			if ($hide && !$children && !$this->countProducts($group['category_id'])) {
				continue;
			}

			$groups[] = array(
				'category_id' => $group['category_id'],
				'name'     => $group['name'],
				'image'    => $group['image'],
				'href'     => $this->url->link('product/category', 'path=' . $root_id . '_' . $group['category_id']),
				'children' => $children
			);
		}

		if (!$groups) {
			return array();
		}

		return array('name' => $root['name'], 'href' => $this->url->link('product/category', 'path=' . $root_id), 'groups' => $groups);
	}

	/** Групи меню → колонки, порядок зберігається; висота групи = заголовок + пункти, найвища колонка — якомога нижча */
	public function columns($groups, $count = 3) {
		$groups = array_values($groups);
		$n = count($groups);

		if ($n <= $count) {
			return array_map(function ($group) { return array($group); }, $groups);
		}

		$weight = array();

		foreach ($groups as $group) {
			$list = isset($group['children']) ? $group['children'] : (isset($group['items']) ? $group['items'] : array());
			$weight[] = count($list) + 3;
		}

		// перебір точок поділу (груп у меню одиниці — це дешево)
		$best = null;
		$cuts = array();
		$search = function ($start, $left) use (&$search, &$best, &$cuts, $weight, $n) {
			if ($left == 1) {
				$all = array_merge($cuts, array($n));
				$prev = 0;
				$max = 0;

				foreach ($all as $cut) {
					$max = max($max, array_sum(array_slice($weight, $prev, $cut - $prev)));
					$prev = $cut;
				}

				if ($best === null || $max < $best[0]) {
					$best = array($max, $all);
				}

				return;
			}

			for ($cut = $start + 1; $cut <= $n - $left + 1; $cut++) {
				$cuts[] = $cut;
				$search($cut, $left - 1);
				array_pop($cuts);
			}
		};
		$search(0, $count);

		$out = array();
		$prev = 0;

		foreach ($best[1] as $cut) {
			$out[] = array_slice($groups, $prev, $cut - $prev);
			$prev = $cut;
		}

		return $out;
	}

	/* Меню питає кількість товарів у кожному розділі — це понад сотня запитів на сторінку, тому числа тримаємо в кеші: «product.*» OpenCart
	   скидає сам, коли змінюють товар, а зміна розділів міняє ключ */
	private function countProducts($category_id) {
		if ($this->config->get('config_product_count') === '0') {
			return 0;
		}

		$category_id = (int)$category_id;

		if (self::$counts === null) {
			self::$counts_key = 'product.tccounts.' . (int)$this->config->get('config_store_id') . '.' . md5(implode('|', array((int)$this->config->get('config_language_id'), (int)$this->get('volumes_one'), $this->treeMark(), $this->productsMark())));
			$cached = $this->cache->get(self::$counts_key);
			self::$counts = is_array($cached) ? $cached : array();
			self::$counts_new = false;
		}

		if (!isset(self::$counts[$category_id])) {
			self::$counts[$category_id] = (int)$this->model_catalog_product->getTotalProducts(array('filter_category_id' => $category_id, 'filter_sub_category' => true));
			self::$counts_new = true;
		}

		return self::$counts[$category_id];
	}

	/** Скільки карток у розділі (null — підрахунок вимкнено в налаштуваннях магазину) */
	public function categoryTotal($category_id) {
		$this->load->model('catalog/product');

		return $this->config->get('config_product_count') === '0' ? null : $this->countProducts($category_id);
	}

	/** Записати пораховане в кеш — один раз, коли меню вже зібрано */
	public function saveCounts() {
		if (self::$counts_new) {
			$this->cache->set(self::$counts_key, self::$counts);
			self::$counts_new = false;
		}
	}

	public function plural($n, $one, $few, $many) {
		$n = abs((int)$n);
		$m10 = $n % 10;
		$m100 = $n % 100;

		if ($m10 == 1 && $m100 != 11) {
			return $one;
		}

		if ($m10 >= 2 && $m10 <= 4 && ($m100 < 12 || $m100 > 14)) {
			return $few;
		}

		return $many;
	}

	public function countText($n) {
		return $n ? $n . ' ' . $this->plural($n, 'товар', 'товари', 'товарів') : 'Скоро в каталозі';
	}

	/* ---------- Ціни ---------- */
	public function money($value, $tax_class_id = 0) {
		return $this->currency->format($this->tax->calculate($value, $tax_class_id, $this->config->get('config_tax')), $this->session->data['currency']);
	}

	public function showPrice() {
		return $this->customer->isLogged() || !$this->config->get('config_customer_price');
	}

	public function isMaster() {
		return $this->customer->isLogged() && (int)$this->customer->getGroupId() == (int)$this->get('master_group_id');
	}

	/** Група роздрібних покупців (config_customer_group_id OpenCart підміняє групою того, хто увійшов, тому читаємо з бази) */
	public function retailGroup() {
		if (self::$retail_group === null) {
			$query = $this->db->query("SELECT value FROM " . DB_PREFIX . "setting WHERE store_id = '0' AND `key` = 'config_customer_group_id'");
			self::$retail_group = $query->num_rows ? (int)$query->row['value'] : 1;
		}

		return self::$retail_group;
	}

	/** Чи діє зараз акція для роздрібних покупців. Для майстра спецціна — це «ціна майстра», а не акція */
	public function onSale($product_id) {
		return (bool)$this->db->query("SELECT product_special_id FROM " . DB_PREFIX . "product_special WHERE product_id = '" . (int)$product_id . "' AND customer_group_id = '" . $this->retailGroup() . "' AND (date_start = '0000-00-00' OR date_start < NOW()) AND (date_end = '0000-00-00' OR date_end > NOW()) LIMIT 1")->num_rows;
	}

	/* Модель без штрихкоду імпорт складає з назви (NABIR-DLIA-SUKHOHO-VOLOSSIA…) — покупцю такий «артикул» не показуємо */
	public function autoCode($model, $name) {
		require_once(DIR_SYSTEM . 'library/tiarecolor/prose.php');

		$code = strtoupper(trim(substr(TiarecolorProse::slug(html_entity_decode((string)$name, ENT_QUOTES, 'UTF-8')), 0, 56), '-'));
		$model = preg_replace('/-\d+$/', '', (string)$model);

		return strlen($model) > 11 && ($model === $code || strpos($code, $model) === 0);
	}

	/* Напис замість «В наявності», коли залишок 0: статус з товару («Очікується», «Передзамовлення»…). «В наявності» там лишається випадково */
	public function outOfStock($status) {
		$status = trim((string)$status);

		return $status === '' || utf8_strtolower($status) == 'в наявності' ? 'Немає в наявності' : $status;
	}

	/* ---------- tiare bonus: реферальний кешбек на балансі покупця, 1 бонус = 1 грн ---------- */
	public function bonusBalance() {
		if (!$this->customer->isLogged() || !$this->config->get('total_credit_status')) {
			return 0.0;
		}

		if (self::$bonus_free === null) {
			self::$bonus_free = $this->bonusAvailable((int)$this->customer->getId());
		}

		return max(0, self::$bonus_free);
	}

	/**
	 * Скільки бонусів покупця вільно: баланс мінус те, що враховано в інших замовленнях, але ще не знято з балансу. OpenCart знімає бонуси,
	 * коли замовлення отримує статус з «Обробки замовлення», тож поки воно оформлюється (статус 0, останні 15 хвилин), той самий баланс міг би
	 * піти й на друге — з іншого пристрою. $order_id — замовлення, яке перевіряють; $new — воно саме оформлюється: з кількох таких бонуси
	 * дістаються першому. Відновлене чи давно розпочате замовлення не забирає бонуси в того, яке оформлюють зараз.
	 */
	public function bonusAvailable($customer_id, $order_id = 0, $new = false) {
		$this->load->model('extension/tiarecolor/account');

		$cid = (int)$customer_id;
		$own = isset($this->session->data['order_id']) ? (int)$this->session->data['order_id'] : 0;
		$before = $new ? "o.order_id < '" . (int)$order_id . "'" : "o.order_id <> '" . ((int)$order_id ?: $own) . "'";
		$row = $this->db->query("SELECT IFNULL((SELECT SUM(amount) FROM " . DB_PREFIX . "customer_transaction WHERE customer_id = '" . $cid . "'), 0) - IFNULL((SELECT SUM(-ot.value) FROM `" . DB_PREFIX . "order` o JOIN " . DB_PREFIX . "order_total ot ON (ot.order_id = o.order_id AND ot.code = 'credit') WHERE o.customer_id = '" . $cid . "' AND o.order_id <> '" . (int)$order_id . "' AND ((o.order_status_id > '0' AND o.order_status_id NOT IN (" . implode(',', $this->model_extension_tiarecolor_account->cancelledStatuses()) . ")) OR (o.order_status_id = '0' AND o.date_modified > DATE_SUB(NOW(), INTERVAL 15 MINUTE) AND " . $before . ")) AND NOT EXISTS (SELECT 1 FROM " . DB_PREFIX . "customer_transaction t WHERE t.order_id = o.order_id AND t.customer_id = '" . $cid . "')), 0) AS free")->row;

		return round((float)$row['free'], 2);
	}

	/** Чи бере покупець участь у реферальній програмі: майстри або (налаштування теми) усі покупці */
	public function hasReferral() {
		return $this->customer->isLogged() && ($this->get('referral_for') == 'all' || $this->isMaster());
	}

	// 1250.5 → «1 250,50»; 1250 → «1 250»
	public function bonusText($value) {
		$value = round((float)$value, 2);

		return number_format($value, $value == floor($value) ? 0 : 2, ',', "\xc2\xa0");
	}

	/* ---------- Об'єми й відтінки: кожен — окремий товар (своя сторінка, артикул, ціна, залишок), пов'язані між собою ----------
	   Об'єми пов'язуються самі: той самий бренд і та сама назва без об'єму («…, 350 мл» / «…, 1000 мл»).
	   Відтінки — так само, за полем товару «Відтінок»: решта назви й об'єм однакові («Фарба X 7.4, 100 мл» / «Фарба X 7.43, 100 мл»).
	   Якщо назви різні — однаковий код у полі товару «Група товарів». */
	/** Поля теми в товарах: product_id → array(variant — група, shade — відтінок, tile — колір для кружечка, photo — фото відтінку) */
	private function fields($product_id) {
		if (self::$fields === null) {
			self::$fields = array();

			$table = DB_PREFIX . 'tiarecolor_product';

			try {
				// колонки «Відтінок» ще немає: нові файли вже на сайті, а дані не оновлено
				$ready = $this->db->query("SHOW COLUMNS FROM `" . $table . "` LIKE 'shade'")->num_rows;
				$sql = $ready
					? "SELECT tp.product_id, tp.variant, tp.shade, tp.tile, u.image AS photo FROM `" . $table . "` tp LEFT JOIN `" . DB_PREFIX . "tiarecolor_unit` u ON (u.product_id = tp.product_id AND u.option_value_id = '0') WHERE tp.variant <> '' OR tp.shade <> ''"
					: "SELECT product_id, variant, '' AS shade, '' AS tile, '' AS photo FROM `" . $table . "` WHERE variant <> ''";

				foreach ($this->db->query($sql)->rows as $row) {
					self::$fields[(int)$row['product_id']] = array('variant' => $row['variant'], 'shade' => $row['shade'], 'tile' => $row['tile'], 'photo' => (string)$row['photo']);
				}
			} catch (Exception $e) {
				// таблиці ще немає (не виконано update-13) — лишаються назви
			}
		}

		return isset(self::$fields[(int)$product_id]) ? self::$fields[(int)$product_id] : array('variant' => '', 'shade' => '', 'tile' => '', 'photo' => '');
	}

	/** Відтінок товару: «5/01», «1.10 Blue Black»; без відтінку — порожньо */
	public function shadeOf($product_id) {
		return $this->fields($product_id)['shade'];
	}

	/* Текст для порівняння назв: без розділових знаків і регістру */
	private function nameKey($name) {
		return trim(preg_replace('/[^\p{L}\p{N}]+/u', ' ', utf8_strtolower(html_entity_decode($name, ENT_QUOTES, 'UTF-8'))));
	}

	/** «Шампунь X, 350 мл» → ['Шампунь X', '350 мл', 350]; без об'єму в назві — [назва, '', 0] */
	public function splitName($name) {
		$plain = html_entity_decode((string)$name, ENT_QUOTES, 'UTF-8');
		$unit = '(?:мл|л|г|гр|кг|шт|ml|l|g|kg)';
		$one = '\d+(?:[.,]\d+)?\s*' . $unit;

		// у наборах («… 350 мл + крем 100 мл», «шампунь + маска по 100 мл») об'єм — частина назви
		if (!preg_match('/\sпо\s+' . $one . '\.?\s*$/iu', $plain) && preg_match('/^(.{3,}?)[\s,;\-–—(]+((?:\d+\s*[×xх*]\s*)?' . $one . '(?:\s*\+\s*' . $one . ')?)\.?\)?\s*$/iu', $plain, $m) && !preg_match('/\d\s*' . $unit . '(?!\p{L})/iu', $m[1])) {
			$parts = array();
			$total = 0;
			$times = 1;

			if (preg_match('/^(\d+)\s*[×xх*]\s*(.+)$/iu', $m[2], $x)) {
				$times = (int)$x[1];
				$m[2] = $x[2];
			}

			preg_match_all('/(\d+(?:[.,]\d+)?)\s*(' . $unit . ')/iu', $m[2], $all, PREG_SET_ORDER);

			foreach ($all as $part) {
				$volume = $this->volumeText($part[1], $part[2]);
				$parts[] = $volume[0];
				$total += $volume[1];
			}

			return array(htmlspecialchars(trim($m[1]), ENT_QUOTES, 'UTF-8'), ($times > 1 ? $times . ' × ' : '') . implode(' + ', $parts), $total * $times);
		}

		return array($name, '', 0);
	}

	/** Відтінки товару: option_value_id → array(ean, image); фото немає — беремо того самого відтінку в іншому об'ємі. Таблиці ще немає — порожньо */
	public function units($product_id) {
		$product_id = (int)$product_id;

		if (isset(self::$units[$product_id])) {
			return self::$units[$product_id];
		}

		$out = array();

		try {
			foreach ($this->db->query("SELECT option_value_id, ean, image FROM `" . DB_PREFIX . "tiarecolor_unit` WHERE product_id = '" . $product_id . "'")->rows as $row) {
				$out[(int)$row['option_value_id']] = array('ean' => $row['ean'], 'image' => $row['image']);
			}

			$bare = array_filter($out, function ($unit) { return $unit['image'] === ''; });
			unset($bare[0]);
			$ids = $bare ? array_diff(array_column($this->volumes($product_id), 'product_id'), array($product_id)) : array();

			if ($ids) {
				foreach ($this->db->query("SELECT option_value_id, image FROM `" . DB_PREFIX . "tiarecolor_unit` WHERE product_id IN (" . implode(',', array_map('intval', $ids)) . ") AND option_value_id IN (" . implode(',', array_keys($bare)) . ") AND image <> ''")->rows as $row) {
					$out[(int)$row['option_value_id']]['image'] = $row['image'];
				}
			}
		} catch (Exception $e) {
			// оновлення бази ще не виконано
		}

		return self::$units[$product_id] = $out;
	}

	private function volumeText($number, $unit) {
		$units = array('ml' => 'мл', 'l' => 'л', 'g' => 'г', 'гр' => 'г', 'kg' => 'кг');
		$unit = utf8_strtolower($unit);
		$unit = isset($units[$unit]) ? $units[$unit] : $unit;
		$value = (float)str_replace(',', '.', $number);
		$text = rtrim(rtrim(number_format($value, 3, ',', ''), '0'), ',');

		return array($text . ' ' . $unit, $value * ($unit == 'л' || $unit == 'кг' ? 1000 : 1));
	}

	/** Об'єм товару: з назви, інакше з характеристики «Об'єм, мл» ($attribute — її текст: «350» або «350 мл») */
	private function volumeOf($name, $attribute) {
		$split = $this->splitName($name);

		if ($split[1] === '' && preg_match('/^\s*(\d+(?:[.,]\d+)?)\s*(мл|л|г|гр|кг|шт|ml|l|g|kg)?\.?\s*$/iu', html_entity_decode((string)$attribute, ENT_QUOTES, 'UTF-8'), $m)) {
			$volume = $this->volumeText($m[1], !empty($m[2]) ? $m[2] : 'мл');
			$split[1] = $volume[0];
			$split[2] = $volume[1];
		}

		return $split;
	}

	/* Позначка стану товарів для ключів кешу: зміни просто в базі (імпорт з консолі, phpMyAdmin) видно одразу, а не через годину */
	private function productsMark() {
		if (self::$products_mark === null) {
			self::$products_mark = substr(md5(implode('|', $this->db->query("SELECT COUNT(*) AS total, SUM(status) AS active, MAX(date_modified) AS changed FROM " . DB_PREFIX . "product")->row)), 0, 10);
		}

		return self::$products_mark;
	}

	// [product_id => [volume, [[product_id, text], …]]]; кеш «product.*» OpenCart скидає сам, коли змінюють товар
	private function volumeMap() {
		if (self::$volume_map !== null) {
			return self::$volume_map;
		}

		$language_id = (int)$this->config->get('config_language_id');
		$key = 'product.tcvol20.' . (int)$this->config->get('config_store_id') . '.' . $language_id . '.' . $this->productsMark();
		$map = $this->cache->get($key);

		if (is_array($map)) {
			return self::$volume_map = $map;
		}

		$volumes = array();
		$rows = $this->db->query("SELECT pa.product_id, pa.text FROM " . DB_PREFIX . "product_attribute pa JOIN " . DB_PREFIX . "attribute_description ad ON (ad.attribute_id = pa.attribute_id AND ad.language_id = pa.language_id) WHERE pa.language_id = '" . $language_id . "' AND ad.name LIKE 'Об%м%'")->rows;

		foreach ($rows as $row) {
			$volumes[(int)$row['product_id']] = $row['text'];
		}

		$groups = array();
		$map = array();
		$stock = array();
		$photo = array();
		$rows = $this->db->query("SELECT p.product_id, p.manufacturer_id, p.quantity, p.image, pd.name FROM " . DB_PREFIX . "product p JOIN " . DB_PREFIX . "product_description pd ON (pd.product_id = p.product_id AND pd.language_id = '" . $language_id . "') JOIN " . DB_PREFIX . "product_to_store p2s ON (p2s.product_id = p.product_id AND p2s.store_id = '" . (int)$this->config->get('config_store_id') . "') WHERE p.status = '1' AND p.date_available <= NOW()")->rows;

		foreach ($rows as $row) {
			$id = (int)$row['product_id'];
			$stock[$id] = (int)$row['quantity'] > 0;
			$photo[$id] = $row['image'] !== '';
			$split = $this->volumeOf($row['name'], isset($volumes[$id]) ? $volumes[$id] : '');

			if ($split[1] === '') {
				continue;
			}

			$map[$id] = array($split[1], array());
			$fields = $this->fields($id);
			$name = $fields['variant'] !== ''
				? 'v:' . utf8_strtolower(trim($fields['variant'])) . '|' . $this->nameKey($fields['shade'])
				: 'n:' . (int)$row['manufacturer_id'] . ':' . $this->nameKey($split[0]);
			$groups[$name][] = array($id, $split[1], $split[2]);
		}

		foreach ($groups as $items) {
			if (count($items) < 2) {
				continue;
			}

			usort($items, function ($a, $b) {
				return $a[2] < $b[2] ? -1 : ($a[2] > $b[2] ? 1 : $a[0] - $b[0]);
			});

			$list = array_map(function ($item) { return array($item[0], $item[1]); }, $items);

			// картка в каталозі — найменший об'єм, що є в наявності й має фото (фото немає в жодного — просто найменший у наявності);
			// решта — за вибором на ній
			$main = $items[0][0];
			$best = 0;

			foreach ($items as $item) {
				$rank = (!empty($stock[$item[0]]) ? 2 : 0) + (!empty($photo[$item[0]]) ? 1 : 0);

				if ($rank > $best) {
					$best = $rank;
					$main = $item[0];
				}
			}

			foreach ($items as $item) {
				$map[$item[0]][1] = $list;

				if ($item[0] != $main) {
					$map[$item[0]][2] = true;
				}
			}
		}

		$this->cache->set($key, $map);

		return self::$volume_map = $map;
	}

	/* Відтінки: array(товар → група, група → [[product_id, відтінок, колір, фото], …] за номером відтінку) */
	private function shadeMap() {
		if (self::$shade_map !== null) {
			return self::$shade_map;
		}

		$this->fields(0);
		$ids = array_keys(array_filter(self::$fields, function ($row) { return $row['shade'] !== ''; }));
		self::$shade_map = array(array(), array());

		if (!$ids) {
			return self::$shade_map;
		}

		require_once(DIR_SYSTEM . 'library/tiarecolor/units.php');
		$groups = array();

		foreach ($this->db->query("SELECT p.product_id, p.manufacturer_id, p.image, pd.name FROM " . DB_PREFIX . "product p JOIN " . DB_PREFIX . "product_description pd ON (pd.product_id = p.product_id AND pd.language_id = '" . (int)$this->config->get('config_language_id') . "') JOIN " . DB_PREFIX . "product_to_store p2s ON (p2s.product_id = p.product_id AND p2s.store_id = '" . (int)$this->config->get('config_store_id') . "') WHERE p.status = '1' AND p.date_available <= NOW() AND p.product_id IN (" . implode(',', $ids) . ") ORDER BY p.product_id")->rows as $row) {
			$id = (int)$row['product_id'];
			$fields = self::$fields[$id];
			$shade = html_entity_decode($fields['shade'], ENT_QUOTES, 'UTF-8');
			$split = $this->splitName($row['name']);
			$base = html_entity_decode($split[0], ENT_QUOTES, 'UTF-8');
			$family = TiarecolorUnits::withoutShade($base, $shade);
			$name = $fields['variant'] !== '' ? 'v:' . utf8_strtolower(trim($fields['variant'])) : 'n:' . (int)$row['manufacturer_id'] . ':' . $this->nameKey($family !== null ? $family : $base);
			$groups[$name . '|' . $this->volume($id)][] = array($id, $shade, $fields['tile'], $fields['photo'], TiarecolorUnits::shadeOrder($shade), (string)$row['image']);
		}

		foreach ($groups as $key => $items) {
			usort($items, function ($a, $b) { return $a[4] - $b[4] ?: $a[0] - $b[0]; });
			$same = array_count_values(array_column($items, 5));

			// окремого фото відтінку немає — годиться головне фото товару, якщо воно не спільне з іншими відтінками
			foreach ($items as &$item) {
				$item[3] = $item[3] !== '' || $same[$item[5]] > 1 ? $item[3] : $item[5];
			}

			unset($item);
			self::$shade_map[1][$key] = $items;

			foreach ($items as $item) {
				self::$shade_map[0][$item[0]] = $key;
			}
		}

		return self::$shade_map;
	}

	/**
	 * Відтінки товару, кожен — окремий товар: [[product_id, name, href, active, tile, photo, price, special, tax_class_id, stock], …].
	 * Ціни — для групи того, хто дивиться, як у товару. Товар без відтінку — порожній список.
	 */
	public function shades($product_id) {
		list($keys, $groups) = $this->shadeMap();
		$product_id = (int)$product_id;

		if (!isset($keys[$product_id])) {
			return array();
		}

		$out = $prices = array();
		$group = (int)$this->config->get('config_customer_group_id');
		$now = "((x.date_start = '0000-00-00' OR x.date_start < NOW()) AND (x.date_end = '0000-00-00' OR x.date_end > NOW()))";

		foreach ($this->db->query("SELECT p.product_id, p.price, p.quantity, p.tax_class_id, (SELECT x.price FROM " . DB_PREFIX . "product_discount x WHERE x.product_id = p.product_id AND x.customer_group_id = '" . $group . "' AND x.quantity = '1' AND " . $now . " ORDER BY x.priority, x.price LIMIT 1) AS discount, (SELECT x.price FROM " . DB_PREFIX . "product_special x WHERE x.product_id = p.product_id AND x.customer_group_id = '" . $group . "' AND " . $now . " ORDER BY x.priority, x.price LIMIT 1) AS special FROM " . DB_PREFIX . "product p WHERE p.product_id IN (" . implode(',', array_column($groups[$keys[$product_id]], 0)) . ")")->rows as $row) {
			$prices[(int)$row['product_id']] = $row;
		}

		foreach ($groups[$keys[$product_id]] as $item) {
			$row = $prices[$item[0]];

			$out[] = array(
				'product_id'   => $item[0],
				'name'         => htmlspecialchars($item[1], ENT_QUOTES, 'UTF-8'),
				'href'         => $this->url->link('product/product', 'product_id=' . $item[0]),
				'active'       => $item[0] == $product_id,
				'tile'         => $item[2],
				'photo'        => $item[3],
				'price'        => (float)($row['discount'] ? $row['discount'] : $row['price']),
				'special'      => (float)$row['special'],
				'tax_class_id' => $row['tax_class_id'],
				'stock'        => (int)$row['quantity'] > 0
			);
		}

		return $out;
	}

	/** Фото саме цього відтінку (пасмо, туба), якщо головне фото товару — інше (спільна коробка); інакше порожньо */
	public function shadePhoto($product_id, $image) {
		$photo = $this->fields($product_id)['photo'];

		return $photo !== '' && $photo !== (string)$image && is_file(DIR_IMAGE . $photo) ? $photo : '';
	}

	/** Об'єм товару текстом («350 мл») або порожньо */
	public function volume($product_id) {
		$map = $this->volumeMap();

		return isset($map[(int)$product_id]) ? $map[(int)$product_id][0] : '';
	}

	/** Мітка для індексу пошуку: змінюється разом із товарами, розділами й бестселерами */
	public function searchMark() {
		return $this->productsMark() . '.' . substr(md5($this->treeMark() . '|' . json_encode($this->get('hits'))), 0, 8);
	}

	/** Той самий засіб в іншому об'ємі або відтінку: [product_id => група об'ємів], [product_id => група відтінків] (для пошуку) */
	public function families() {
		$volumes = $shades = $first = array();

		foreach ($this->volumeGroups() as $main => $ids) {
			foreach ($ids as $id) {
				$volumes[(int)$id] = (int)$main;
			}
		}

		list($keys) = $this->shadeMap();

		foreach ($keys as $id => $key) {
			$name = substr($key, 0, strrpos($key, '|'));
			$first += array($name => (int)$id);
			$shades[(int)$id] = $first[$name];
		}

		return array($volumes, $shades);
	}

	/* Групи об'ємів: головний товар картки => усі товари групи (головний перший, далі від меншого об'єму) */
	private function volumeGroups() {
		if (self::$volume_groups === null) {
			self::$volume_groups = array();

			foreach ($this->volumeMap() as $id => $row) {
				if (empty($row[2]) && count($row[1]) > 1) {
					self::$volume_groups[(int)$id] = array_merge(array((int)$id), array_values(array_diff(array_map('intval', array_column($row[1], 0)), array((int)$id))));
				}
			}
		}

		return self::$volume_groups;
	}

	/** Скільки карток дадуть ці товари: коли об'єми одного товару — однією карткою, вони рахуються за одну */
	public function cardsIn($ids) {
		$ids = array_unique(array_map('intval', (array)$ids));

		if (!$this->get('volumes_one')) {
			return count($ids);
		}

		$main = array();

		foreach ($this->volumeGroups() as $id => $group) {
			foreach ($group as $other) {
				$main[$other] = $id;
			}
		}

		return count(array_unique(array_map(function ($id) use ($main) { return isset($main[$id]) ? $main[$id] : $id; }, $ids)));
	}

	/**
	 * Пошук (catalog/model/catalog/product.php через tiarecolor.ocmod.xml). Товари відбирає розумний пошук (tiarecolor/search → find), їхні номери додає
	 * до запиту oneVolumeSql; тому тут кожне слово «підходить», щоб стандартна умова LIKE нічого зі знайденого не викинула.
	 */
	public function searchSql($word) {
		return " OR 1 = 1";
	}

	/* Товари, знайдені розумним пошуком, — умова для SQL; їхній порядок запам'ятовується для nameOrder */
	private function foundSql($data) {
		self::$found_order = '';

		if (empty($data['filter_name'])) {
			return '';
		}

		$this->load->model('extension/tiarecolor/search');
		$found = $this->model_extension_tiarecolor_search->find($data['filter_name']);
		$ids = $found['ids'] ? implode(',', $found['ids']) : '0';

		// без вибраного сортування — від найдоречнішого
		if ($found['ids'] && (empty($data['sort']) || $data['sort'] == 'p.sort_order') && (empty($data['order']) || $data['order'] == 'ASC')) {
			self::$found_order = "FIELD(p.product_id, " . $ids . ")";
		}

		return " AND p.product_id IN (" . $ids . ")";
	}

	/**
	 * Умова для списків товарів (catalog/model/catalog/product.php через tiarecolor.ocmod.xml): об'єми одного товару — однією карткою.
	 * Картка — головний об'єм; якщо він не підходить під вибраний фільтр («Об'єм: 1000 мл», ціна), під слова пошуку («маска 350»)
	 * або його немає в цьому розділі, картку показує інший об'єм, що підходить.
	 */
	public function oneVolumeSql($data) {
		$found = $this->foundSql($data);

		if (!$this->get('volumes_one') || !$this->volumeGroups()) {
			return $found;
		}

		$join = '';
		$where = '';

		// ті самі товари, що й у самому пошуку
		if (!empty($data['filter_name'])) {
			$where .= $found;
		} elseif (!empty($data['filter_tag'])) {
			$join .= " JOIN " . DB_PREFIX . "product_description pd ON (pd.product_id = p.product_id AND pd.language_id = '" . (int)$this->config->get('config_language_id') . "')";
			$tags = array();

			foreach (explode(' ', trim(preg_replace('/\s+/', ' ', $data['filter_tag']))) as $word) {
				$tags[] = "pd.tag LIKE '%" . $this->db->escape($word) . "%'";
			}

			$where .= " AND (" . implode(" AND ", $tags) . ")";
		}

		if (!empty($data['filter_category_id'])) {
			$join .= " JOIN " . DB_PREFIX . "product_to_category p2c ON (p2c.product_id = p.product_id)";

			if (!empty($data['filter_sub_category'])) {
				$join .= " JOIN " . DB_PREFIX . "category_path cp ON (cp.category_id = p2c.category_id)";
				$where .= " AND cp.path_id = '" . (int)$data['filter_category_id'] . "'";
			} else {
				$where .= " AND p2c.category_id = '" . (int)$data['filter_category_id'] . "'";
			}
		}

		if (!empty($data['filter_manufacturer_id'])) {
			$where .= " AND p.manufacturer_id = '" . (int)$data['filter_manufacturer_id'] . "'";
		}

		if ($this->filterSelected()) {
			$this->load->model('extension/module/ocfilter');
			$part = $this->model_extension_module_ocfilter->getProductSearchSQL($this->ocfilter->api->getParamsArray(), true);
			$join .= $part['join'] ? ' ' . $part['join'] : '';
			$where .= $part['where'] ? ' AND ' . $part['where'] : '';

			if ($this->ocfilter->config('only_instock')) {
				$where .= " AND p.quantity > '0'";
			}
		}

		$key = md5($join . $where);

		if (!isset(self::$volume_hidden[$key])) {
			$fit = null;

			if ($join . $where !== '') {
				$fit = array();

				foreach ($this->db->query("SELECT DISTINCT p.product_id FROM " . DB_PREFIX . "product p" . $join . " WHERE p.status = '1' AND p.date_available <= NOW() AND p.product_id IN (" . implode(',', array_merge(...array_values($this->volumeGroups()))) . ")" . $where)->rows as $row) {
					$fit[(int)$row['product_id']] = true;
				}
			}

			$hidden = array();

			foreach ($this->volumeGroups() as $ids) {
				$card = false;

				foreach ($ids as $id) {
					if ($fit !== null && !isset($fit[$id])) {
						continue;
					}

					if ($card) {
						$hidden[] = $id;
					}

					$card = true;
				}
			}

			self::$volume_hidden[$key] = $hidden ? " AND p.product_id NOT IN (" . implode(',', $hidden) . ")" : '';
		}

		return $found . self::$volume_hidden[$key];
	}

	/**
	 * Порядок товарів за назвою (catalog/model/catalog/product.php через tiarecolor.ocmod.xml): відтінки — за номером, тобто 9/1 перед 10/1.
	 * Для порівняння рівень з однієї цифри доповнюється нулем: «Фарба X 7/4» → «Фарба X 07/4».
	 */
	public function nameOrder($order) {
		static $name = null;

		// результати пошуку — за доречністю (foundSql)
		if (self::$found_order !== '' && strpos($order, 'p.sort_order ASC') === 0) {
			$order = self::$found_order . substr($order, strlen('p.sort_order ASC'));
			self::$found_order = '';
		}

		if ($name === null) {
			$version = (string)$this->db->query("SELECT VERSION() AS version")->row['version'];
			$maria = stripos($version, 'maria') !== false;
			$name = version_compare($version, $maria ? '10.0.5' : '8.0.4', '>=') ? "REGEXP_REPLACE(LCASE(pd.name), '(^| )([0-9])([./][0-9])', '" . ($maria ? '\\\\1 0\\\\2\\\\3' : '$1 0$2$3') . "')" : '';
		}

		return $name === '' ? $order : str_replace('LCASE(pd.name)', $name, $order);
	}

	/**
	 * Чи вибрано щось у фільтрі OCFilter — і чи це список, до якого він застосовується. OCFilter дивиться, хто викликав модель товарів:
	 * список розділу — так, а, наприклад, «Усі товари 454» у бічному меню тієї самої сторінки — ні. Ті самі 6 кроків стеку, що й у нього
	 * (ocfilter/api.php, setProductSQL); перші три — виклик звідси до моделі товарів.
	 */
	private function filterSelected() {
		if (!$this->registry->get('ocfilter') || !$this->ocfilter->startup() || !$this->ocfilter->api->isSelected()) {
			return false;
		}

		foreach (array_slice(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 9), 3) as $call) {
			if (isset($call['file']) && preg_match('#(product/(category|manufacturer|special|search)|extension/module/ocfilter)\.php#', str_replace('\\', '/', $call['file']))) {
				return true;
			}
		}

		return false;
	}

	/** Лічильники OCFilter (tiarecolor.ocmod.xml): рахують картки, а не окремі об'єми — інакше «Fanola 85», а товарів у списку 59 */
	public function volumeCountSql() {
		$case = '';

		if ($this->get('volumes_one')) {
			foreach ($this->volumeGroups() as $main => $ids) {
				foreach ($ids as $id) {
					$case .= $id != $main ? ' WHEN ' . $id . ' THEN ' . $main : '';
				}
			}
		}

		return $case === '' ? "COUNT(DISTINCT p.product_id)" : "COUNT(DISTINCT CASE p.product_id" . $case . " ELSE p.product_id END)";
	}

	/**
	 * Опис, склад і спосіб застосування в усіх об'ємів одного товару спільні: чого не заповнено в цьому — береться з іншого об'єму.
	 * $need — чого бракує: description, usage, ingredients. Повертає лише знайдене.
	 */
	public function volumeTexts($product_id, $need) {
		$out = array();
		$names = array('usage' => 'спосіб застосування', 'ingredients' => 'склад');
		$ids = array();

		foreach ($this->volumes($product_id) as $row) {
			if (!$row['active']) {
				$ids[] = (int)$row['product_id'];
			}
		}

		if (!$ids || !$need) {
			return $out;
		}

		$language_id = (int)$this->config->get('config_language_id');

		if (in_array('description', $need)) {
			foreach ($this->db->query("SELECT description FROM " . DB_PREFIX . "product_description WHERE product_id IN (" . implode(',', $ids) . ") AND language_id = '" . $language_id . "' ORDER BY FIELD(product_id, " . implode(',', $ids) . ")")->rows as $row) {
				$text = html_entity_decode($row['description'], ENT_QUOTES, 'UTF-8');

				if (empty($out['description']) && trim(strip_tags($text)) !== '') {
					$out['description'] = $text;
				}
			}
		}

		if (array_intersect(array_keys($names), $need)) {
			foreach ($this->db->query("SELECT pa.text, ad.name FROM " . DB_PREFIX . "product_attribute pa JOIN " . DB_PREFIX . "attribute_description ad ON (ad.attribute_id = pa.attribute_id AND ad.language_id = pa.language_id) WHERE pa.product_id IN (" . implode(',', $ids) . ") AND pa.language_id = '" . $language_id . "' ORDER BY FIELD(pa.product_id, " . implode(',', $ids) . ")")->rows as $row) {
				foreach ($names as $key => $name) {
					if (in_array($key, $need) && empty($out[$key]) && trim($row['text']) !== '' && utf8_strpos(utf8_strtolower($row['name']), $name) === 0) {
						$out[$key] = trim($row['text']);
					}
				}
			}
		}

		return $out;
	}

	/** Усі об'єми товару: [[product_id, text, href, active], …]; один об'єм — порожній список */
	public function volumes($product_id) {
		$map = $this->volumeMap();
		$out = array();

		foreach (isset($map[(int)$product_id]) ? $map[(int)$product_id][1] : array() as $item) {
			$out[] = array(
				'product_id' => $item[0],
				'text'       => $item[1],
				'href'       => $this->url->link('product/product', 'product_id=' . $item[0]),
				'active'     => $item[0] == (int)$product_id
			);
		}

		return $out;
	}

	/* ---------- Обране ---------- */
	public function wishlistIds() {
		if (self::$wishlist === null) {
			self::$wishlist = array();

			if ($this->customer->isLogged()) {
				$this->load->model('account/wishlist');

				foreach ($this->model_account_wishlist->getWishlist() as $row) {
					self::$wishlist[] = (int)$row['product_id'];
				}
			} elseif (!empty($this->session->data['wishlist'])) {
				self::$wishlist = array_map('intval', $this->session->data['wishlist']);
			}
		}

		return self::$wishlist;
	}

	public function wishlistCount() {
		return count($this->wishlistIds());
	}

	/* ---------- Позначки ---------- */
	public function flags($product) {
		$flags = array();

		// у майстра спецціна є завжди — «акція» лише тоді, коли знижка діє і для роздрібу
		if ((float)$product['special'] > 0 && (float)$product['special'] < (float)$product['price'] && (!$this->isMaster() || $this->onSale($product['product_id']))) {
			$flags[] = 'sale';
		}

		$days = (int)$this->get('new_days', 60);

		if ($days && strtotime($product['date_added']) >= strtotime('-' . $days . ' days')) {
			$flags[] = 'new';
		}

		if (in_array((int)$product['product_id'], array_map('intval', (array)$this->get('hits')))) {
			$flags[] = 'hit';
		}

		return $flags;
	}

	/** Картинка замість фото, якого ще немає */
	public function noPhoto() {
		$own = 'catalog/tiarecolor/no-photo.png';

		return is_file(DIR_IMAGE . $own) ? $own : 'placeholder.png';
	}

	/** Яке фото показати для товару: обраного відтінку ($values — option_value_id), інакше своє; '' — фото ще немає */
	public function image($product_id, $image = '', $values = array()) {
		$units = $values ? $this->units($product_id) : array();

		foreach ($values as $value_id) {
			if (!empty($units[(int)$value_id]['image']) && is_file(DIR_IMAGE . $units[(int)$value_id]['image'])) {
				return $units[(int)$value_id]['image'];
			}
		}

		return $image && is_file(DIR_IMAGE . $image) ? $image : '';
	}

	/** Фото для рядка замовлення (лист, кабінет): обраний відтінок, інакше товар; '' — фото немає */
	public function orderImage($order_product_id, $product_id, $image = '') {
		$values = array();

		foreach ($this->db->query("SELECT pov.option_value_id FROM " . DB_PREFIX . "order_option oo JOIN " . DB_PREFIX . "product_option_value pov ON (pov.product_option_value_id = oo.product_option_value_id) WHERE oo.order_product_id = '" . (int)$order_product_id . "'")->rows as $row) {
			$values[] = (int)$row['option_value_id'];
		}

		return $this->image($product_id, $image, $values);
	}

	/** Фото товару потрібного розміру; ще не завантажене — картинка «Фото скоро буде» */
	public function photo($image, $w, $h) {
		$this->load->model('tool/image');

		return $this->model_tool_image->resize($image && is_file(DIR_IMAGE . $image) ? $image : $this->noPhoto(), $w, $h);
	}

	/* ---------- Картка товару ---------- */
	public function cardData($product) {
		$this->load->model('catalog/product');
		$this->load->model('tool/image');

		if (!is_array($product)) {
			$product = $this->model_catalog_product->getProduct((int)$product);
		}

		if (!$product) {
			return array();
		}

		list($w, $h) = $this->imageSize('product');

		$image = $this->image($product['product_id'], $product['image']);
		$thumb = $this->model_tool_image->resize($image !== '' ? $image : $this->noPhoto(), $w, $h);

		$price = $special = false;
		$discount = 0;

		if ($this->showPrice() && (float)$product['price'] > 0) {
			$price = $this->money($product['price'], $product['tax_class_id']);

			if ((float)$product['special'] > 0 && (float)$product['special'] < (float)$product['price']) {
				$special = $this->money($product['special'], $product['tax_class_id']);
				$discount = (int)round((1 - $product['special'] / $product['price']) * 100);
			}
		}

		$flags = $this->flags($product);
		$brand = isset($product['manufacturer']) ? (string)$product['manufacturer'] : '';

		// у картці бренд і об'єм стоять окремо — прибираємо їх з назви, щоб вона не повторювалась і не обрізалась
		$volume = $this->volume($product['product_id']);
		$split = $this->splitName($product['name']);
		$title = $volume !== '' && $split[1] !== '' ? $split[0] : $product['name'];

		if ($brand !== '') {
			$short = trim(preg_replace('/\s{2,}/u', ' ', str_ireplace(' ' . $brand . ' ', ' ', ' ' . $title . ' ')));

			if ($short !== '') {
				$title = $short;
			}
		}

		$volumes = $this->volumes($product['product_id']);

		if (!$volumes && $volume !== '') {
			$volumes[] = array('product_id' => (int)$product['product_id'], 'text' => $volume, 'href' => '', 'active' => true);
		}

		// кружечок кольору: фото відтінку або його колір, коли на головному фото відтінку не видно (спільна коробка чи фото ще немає)
		$fields = $this->fields($product['product_id']);
		$circle = $this->shadePhoto($product['product_id'], $product['image']);

		if ($circle === '' && $fields['tile'] !== '' && $fields['photo'] === '' && is_file(DIR_IMAGE . $fields['tile'])) {
			$circle = $fields['tile'];
		}

		$swatch = $circle !== '' ? $this->model_tool_image->resize($circle, 80, 80) : '';
		$shades = 0;
		$from = false;   // відтінки коштують по-різному: на картці — «від …»

		$options = $this->model_catalog_product->getProductOptions($product['product_id']);

		foreach ($options as $option) {
			$shades = max($shades, count((array)$option['product_option_value']));

			foreach ((array)$option['product_option_value'] as $value) {
				if ($swatch === '' && !empty($value['image']) && is_file(DIR_IMAGE . $value['image'])) {
					$swatch = $this->model_tool_image->resize($value['image'], 80, 80);
				}

				$from = $from || ((float)$value['price'] > 0 && $value['price_prefix'] == '+');
			}
		}

		return array(
			'product_id' => (int)$product['product_id'],
			'href'       => $this->url->link('product/product', 'product_id=' . $product['product_id']),
			'name'       => $product['name'],
			'title'      => $title,
			'volumes'    => $volumes,
			'switch'     => (bool)$this->get('volumes_one'),   // однією карткою — об'єм міняється на місці; кожен своєю — відкривається сторінка цього об'єму
			'brand'      => $brand,
			'thumb'      => $thumb,
			'width'      => $w,
			'height'     => $h,
			'price'      => $price,
			'ask'        => (float)$product['price'] <= 0 ? $this->links()['contact'] : '',   // ціни ще немає — «Уточнити ціну» замість «купити»
			'from'       => $from,
			'shades'     => $shades > 1 ? $shades . ' ' . $this->plural($shades, 'відтінок', 'відтінки', 'відтінків') : '',
			'special'    => $special,
			'discount'   => $discount,
			'rating'     => (int)$product['rating'],
			'reviews'    => (int)$product['reviews'],
			'new'        => in_array('new', $flags) && !in_array('sale', $flags),
			'sale'       => $special && in_array('sale', $flags),
			'master'     => $special && $this->isMaster(),
			'hit'        => in_array('hit', $flags),
			'in_stock'   => (int)$product['quantity'] > 0,
			'stock'      => (int)$product['quantity'] > 0 ? '' : $this->outOfStock($product['stock_status']),
			'has_options'=> (bool)$options,
			'swatch'     => $swatch,
			'wishlist'   => in_array((int)$product['product_id'], $this->wishlistIds()),
			'minimum'    => max(1, (int)$product['minimum'])
		);
	}

	public function card($product) {
		$data = $this->cardData($product);

		return $data ? $this->load->view('extension/tiarecolor/card', $data) : '';
	}

	public function cards($products) {
		$out = array();

		foreach ($products as $product) {
			$html = $this->card(is_array($product) && isset($product['product_id']) && !isset($product['date_added']) ? (int)$product['product_id'] : $product);

			if ($html) {
				$out[] = $html;
			}
		}

		return $out;
	}

	/* ---------- Набори товарів для слайдерів ---------- */
	/* «Новинки»: по одному з кожного товару — найменший об'єм і один відтінок, інакше поруч стояли б 350 і 1000 мл того самого шампуню; спершу товари
	   з ціною й фото */
	public function latestIds($limit = 10) {
		$volumes = $this->volumeMap();
		list($shades) = $this->shadeMap();
		$ids = array();

		foreach ($this->db->query("SELECT p.product_id FROM " . DB_PREFIX . "product p JOIN " . DB_PREFIX . "product_description pd ON (pd.product_id = p.product_id AND pd.language_id = '" . (int)$this->config->get('config_language_id') . "') JOIN " . DB_PREFIX . "product_to_store p2s ON (p2s.product_id = p.product_id AND p2s.store_id = '" . (int)$this->config->get('config_store_id') . "') WHERE p.status = '1' AND p.date_available <= NOW() ORDER BY (p.price <= 0), (p.image = ''), p.date_added DESC, LCASE(pd.name) DESC")->rows as $row) {
			$id = (int)$row['product_id'];
			$group = isset($shades[$id]) ? $shades[$id] : $id;

			if (empty($volumes[$id][2]) && !isset($ids[$group])) {
				$ids[$group] = $id;
			}

			if (count($ids) >= $limit) {
				break;
			}
		}

		return array_values($ids);
	}

	public function specialIds($limit = 10) {
		$this->load->model('catalog/product');

		return array_keys($this->model_catalog_product->getProductSpecials(array('sort' => 'p.sort_order', 'order' => 'ASC', 'start' => 0, 'limit' => $limit)));
	}

	public function hitIds($limit = 10) {
		return array_slice(array_map('intval', (array)$this->get('hits')), 0, $limit);
	}

	public function viewedIds($exclude = 0, $limit = 12) {
		$ids = isset($this->session->data['tc_viewed']) ? (array)$this->session->data['tc_viewed'] : array();
		$ids = array_values(array_diff(array_map('intval', $ids), array((int)$exclude)));

		return array_slice($ids, 0, $limit);
	}

	public function addViewed($product_id) {
		$ids = isset($this->session->data['tc_viewed']) ? (array)$this->session->data['tc_viewed'] : array();
		$ids = array_values(array_diff(array_map('intval', $ids), array((int)$product_id)));
		array_unshift($ids, (int)$product_id);

		$this->session->data['tc_viewed'] = array_slice($ids, 0, 16);
	}

	/* ---------- Форми ---------- */
	/**
	 * Телефон → «+38 (067) 254-56-45»; порожньо — номер неправильний. Приймає 0671234567, 380671234567, +38 067…;
	 * номер іншої країни — лише з «+» і кодом («+40712345678»).
	 */
	public function phone($value) {
		$value = trim(html_entity_decode((string)$value, ENT_QUOTES, 'UTF-8'));

		if ($value === '' || preg_match('/[^\d\s()+.\-–]/u', $value)) {
			return '';
		}

		$digits = preg_replace('/\D/', '', $value);

		if (strlen($digits) == 10 && $digits[0] == '0') {
			$digits = '38' . $digits;
		}

		if (strlen($digits) == 12 && strpos($digits, '380') === 0) {
			return sprintf('+38 (%s) %s-%s-%s', substr($digits, 2, 3), substr($digits, 5, 3), substr($digits, 8, 2), substr($digits, 10, 2));
		}

		if ($value[0] == '+' && strpos($digits, '380') !== 0 && $digits !== '' && $digits[0] != '0' && strlen($digits) >= 9 && strlen($digits) <= 15) {
			// +386 71234567: після трицифрового коду — пробіл, щоб номер не сплутати з «+38 (067)…» без нуля
			return '+' . (strpos($digits, '38') === 0 ? substr($digits, 0, 3) . ' ' . substr($digits, 3) : $digits);
		}

		return '';
	}

	/** Підстановки в текстах сторінок: пороги безкоштовної доставки, відсоток кешбеку, найбільша накопичувальна знижка для покупців, мінімальна сума для цін майстра, e-mail магазину */
	public function textTokens() {
		$max = 0;

		foreach (TiarecolorSettings::levelRows($this->get('discount_retail', array())) as $row) {
			$max = max($max, $row[1]);
		}

		return array(
			'{сума}'          => TiarecolorSettings::sum($this->get('free_shipping'), 'грн'),
			'{сума_майстрам}' => TiarecolorSettings::sum($this->get('free_shipping_master'), 'грн'),
			'{кешбек}'        => $this->pct($this->get('referral_commission')),
			'{знижка}'        => $this->pct($max),
			'{мінімум_майстра}' => $this->masterMinText(),
			// e-mail з налаштувань теми: в оферті й політиці він завжди той самий, що в контактах
			'{email}'         => (string)$this->get('email')
		);
	}

	/** Питання й відповіді зі сторінки «Часті питання»: topics [{slug, name}], items [{q, a (HTML), t: [slug, …]}] */
	public function faq() {
		require_once(DIR_SYSTEM . 'library/tiarecolor/pages.php');

		$saved = $this->page('faq');
		$base = $this->request->server['HTTPS'] ? $this->config->get('config_ssl') : $this->config->get('config_url');
		$p = TiarecolorPages::prepare(TiarecolorPages::schema('faq'), $saved !== null ? $saved : TiarecolorPages::defaults('faq'), $base, function ($path) { return $path; });
		$tokens = $this->textTokens();
		$plain = function ($text) use ($tokens) {
			return trim(strtr(html_entity_decode((string)$text, ENT_QUOTES, 'UTF-8'), $tokens));
		};
		$slugs = array();
		$out = array('topics' => array(), 'items' => array());
		$used = array();

		foreach ($p['topics'] as $i => $topic) {
			$name = $plain($topic['name']);

			if ($name !== '' && !isset($slugs[$name])) {
				$slugs[$name] = 't' . ($i + 1);
			}
		}

		foreach ($p['items'] as $item) {
			$question = $plain($item['question']);
			$topics = array();

			foreach (array($item['topic'], $item['topic2']) as $topic) {
				$topic = $plain($topic);

				if (isset($slugs[$topic])) {
					$topics[] = $slugs[$topic];
					$used[$slugs[$topic]] = true;
				}
			}

			if ($question !== '') {
				$out['items'][] = array('q' => $question, 'a' => strtr($item['answer'], $tokens), 't' => array_values(array_unique($topics)));
			}
		}

		foreach ($slugs as $name => $slug) {
			if (isset($used[$slug])) {
				$out['topics'][] = array('slug' => $slug, 'name' => $name);
			}
		}

		return $out;
	}

	/* ---------- Кнопка зв'язку: коли відповідає менеджер ---------- */
	/** open — зараз робочий час (за Києвом); note — коли відповімо; days — «Сб, Нд — вихідні» */
	public function workHours() {
		$days = (array)$this->get('chat_days');
		$from = $this->get('chat_from');
		$to = $this->get('chat_to');
		$short = array(1 => 'Пн', 2 => 'Вт', 3 => 'Ср', 4 => 'Чт', 5 => 'Пт', 6 => 'Сб', 7 => 'Нд');
		$on = array(1 => 'у понеділок', 2 => 'у вівторок', 3 => 'у середу', 4 => 'у четвер', 5 => 'у п’ятницю', 6 => 'у суботу', 7 => 'у неділю');

		try {
			$now = new DateTime('now', new DateTimeZone('Europe/Kiev'));
		} catch (Exception $e) {
			$now = new DateTime('now');
		}

		$today = (int)$now->format('N');
		$time = $now->format('H:i');
		$open = in_array($today, $days) && $time >= $from && $time < $to;
		$hour = ltrim(substr($from, 0, 2), '0') . substr($from, 2);
		$note = '';

		if (!$open && $days) {
			if (in_array($today, $days) && $time < $from) {
				$note = 'Відповімо сьогодні з ' . $hour . '.';
			} else {
				for ($i = 1; $i <= 7; $i++) {
					$day = ($today + $i - 1) % 7 + 1;

					if (in_array($day, $days)) {
						$note = 'Відповімо ' . ($i == 1 ? 'завтра' : $on[$day]) . ' з ' . $hour . '.';
						break;
					}
				}
			}
		}

		$off = array();

		foreach (array_diff(range(1, 7), $days) as $day) {
			$off[] = $short[$day];
		}

		return array('open' => $open, 'note' => $note, 'off' => $off && $days ? implode(', ', $off) . ' — ' . (count($off) > 1 ? 'вихідні' : 'вихідний') : '');
	}

	/* ---------- Кошик: підсумки (розширення «Підсумки замовлення») ---------- */
	public function cartTotals() {
		$totals = array();
		$taxes = $this->cart->getTaxes();
		$total = 0;

		$total_data = array('totals' => &$totals, 'taxes' => &$taxes, 'total' => &$total);

		$this->load->model('setting/extension');

		$results = $this->model_setting_extension->getExtensions('total');
		$sort_order = array();

		foreach ($results as $key => $value) {
			$sort_order[$key] = $this->config->get('total_' . $value['code'] . '_sort_order');
		}

		array_multisort($sort_order, SORT_ASC, $results);

		foreach ($results as $result) {
			if ($this->config->get('total_' . $result['code'] . '_status')) {
				$this->load->model('extension/total/' . $result['code']);

				$this->{'model_extension_total_' . $result['code']}->getTotal($total_data);
			}
		}

		$sort_order = array();

		foreach ($totals as $key => $value) {
			$sort_order[$key] = $value['sort_order'];
		}

		array_multisort($sort_order, SORT_ASC, $totals);

		return array('totals' => $totals, 'total' => $total);
	}

	/* Підсумок: товари за звичайною ціною, знижка за акціями, доставка, інші рядки (купон, бонуси), до сплати */
	// скільки штук можна купити: залишок товару й опцій, що списуються зі складу
	private function available($product, $info) {
		$available = $info ? max(0, (int)$info['quantity']) : 0;

		foreach ((array)$product['option'] as $option) {
			if (!empty($option['subtract']) && isset($option['quantity'])) {
				$available = min($available, max(0, (int)$option['quantity']));
			}
		}

		return $available;
	}

	public function cartSummary() {
		$this->load->model('catalog/product');
		$this->load->model('extension/tiarecolor/stock');
		$this->load->model('tool/image');

		$m = $this;

		$items = array();
		$count = 0;
		$regular = 0;
		$actual = 0;

		foreach ($this->cart->getProducts() as $product) {
			$info = $this->model_catalog_product->getProduct($product['product_id']);
			$options_price = 0;
			$option_data = array();

			foreach ($product['option'] as $option) {
				$options_price += ($option['price_prefix'] == '-' ? -1 : 1) * (float)$option['price'];
				$option_data[] = array('name' => $option['name'], 'value' => $option['value']);
			}

			$base = $info ? (float)$info['price'] + $options_price : (float)$product['price'];
			$price = (float)$product['price'];
			$image = $this->image($product['product_id'], $product['image'], array_column($product['option'], 'option_value_id'));

			$count += (int)$product['quantity'];
			$regular += $this->tax->calculate(max($base, $price), $product['tax_class_id'], $this->config->get('config_tax')) * $product['quantity'];
			$actual += $this->tax->calculate($price, $product['tax_class_id'], $this->config->get('config_tax')) * $product['quantity'];

			$items[] = array(
				'cart_id'    => $product['cart_id'],
				'product_id' => $product['product_id'],
				'stock'      => $product['stock'],
				'available'  => $this->available($product, $info),
				'max'        => $this->model_extension_tiarecolor_stock->limit($product['product_id'], array_column($product['option'], 'product_option_value_id'), $product['cart_id']),
				'no_price'   => $info && (float)$info['price'] <= 0,
				'line_total' => $m->money($price * $product['quantity'], $product['tax_class_id']),
				'thumb_lg'   => $m->photo($image, 220, 220),
				'name'     => $product['name'],
				'brand'    => $info ? $info['manufacturer'] : '',
				'thumb'    => $m->photo($image, 144, 144),
				'option'   => $option_data,
				'quantity' => (int)$product['quantity'],
				'price'    => $m->money($price, $product['tax_class_id']),
				'old'      => $base > $price ? $m->money($base, $product['tax_class_id']) : '',
				'line_old' => $base > $price ? $m->money($base * $product['quantity'], $product['tax_class_id']) : '',
				'href'     => $this->url->link('product/product', 'product_id=' . $product['product_id'])
			);
		}

		$result = $this->cartTotals();
		$rows = array();
		$shipping = '';
		$ship_value = 0;

		foreach ($result['totals'] as $total) {
			if ($total['code'] == 'sub_total' || $total['code'] == 'total') {
				continue;
			}

			if ($total['code'] == 'shipping') {
				$shipping = (float)$total['value'] > 0 ? $m->money($total['value']) : '';
				$ship_value += (float)$total['value'];
				continue;
			}

			// знижки (накопичувальна, купон, бонуси) — зі знаком «−», як «Знижка за акціями»
			$rows[] = array('title' => $total['title'], 'text' => (float)$total['value'] < 0 ? '−' . $m->money(-(float)$total['value']) : $m->money($total['value']), 'code' => $total['code']);
		}

		$free = $m->freeShipping();

		if (!$shipping) {
			$shipping = $free && $actual >= $free ? 'безкоштовно' : 'за тарифами перевізника';
		}

		// майстру різниця з роздрібом — це «ціна майстра» (якщо вона діє: набрано мінімальну суму), а не акція
		$state = isset($this->cart->tcMaster) ? $this->cart->tcMaster : null;
		$master = $this->isMaster() && (!$state || !empty($state['applied']));

		return array(
			'items'      => $items,
			'count'      => $count,
			'regular'    => $m->money($regular),
			'discount'   => $regular - $actual > 0.009 ? '−' . $m->money($regular - $actual) : '',
			'discount_title' => $master ? 'Знижка майстра' : 'Знижка за акціями',
			'is_master'  => $master,
			'bonus'      => $this->bonusBlock($result),
			'shipping'   => $shipping,
			'rows'       => $rows,
			'total'      => $m->money($result['total']),
			'total_value'=> $result['total'],
			'goods_total'=> $m->money(max(0, $result['total'] - $ship_value)),   // без доставки — для мінікошика
			'goods_value'=> max(0, $result['total'] - $ship_value),
			'count_text' => $count . ' ' . $this->plural($count, 'товар', 'товари', 'товарів'),
			'ship_left'  => $free && $actual < $free ? $m->money($free - $actual) : '',
			'ship_pct'   => $free ? min(100, (int)round($actual * 100 / $free)) : 100,
			'free'       => $free,
			'master_note'=> $this->masterNote()
		);
	}

	/** Скільки бонусів спишеться із суми: усю суму або цілі гривні з балансу (копійки лишаються на ньому) */
	public function bonusUse($sum) {
		$balance = $this->bonusBalance();

		return $balance >= (float)$sum ? max(0, (float)$sum) : floor($balance);
	}

	/** Блок «Використати tiare bonus»: null — балансу немає; used — галочка стоїть, amount — скільки спишеться */
	private function bonusBlock($result) {
		$balance = $this->bonusBalance();

		if ($balance < 1) {
			return null;
		}

		$used = !empty($this->session->data['tc_bonus']);
		$amount = 0;
		$total = (float)$result['total'];

		foreach ($result['totals'] as $row) {
			if ($row['code'] == 'credit') {
				$amount = -(float)$row['value'];
			}
		}

		return array(
			'balance' => $this->bonusText($balance),
			'used'    => $used,
			'amount'  => $this->bonusText($used ? $amount : $this->bonusUse($total))
		);
	}

	/**
	 * Підказка майстру: ціни майстра діють від мінімальної суми товарів у кошику (правило в кошику — tiarecolor.ocmod.xml).
	 * Порожньо — правило не діє, сума вже набрана або модифікатори ще не оновлені.
	 */
	public function masterNote() {
		$state = isset($this->cart->tcMaster) ? $this->cart->tcMaster : null;

		if (!$state || !empty($state['applied'])) {
			return '';
		}

		return 'Ціни майстра діють від ' . $this->grn($state['min']) . ' у кошику, зараз — роздрібні. Додайте товарів ще на ' . $this->grn($state['min'] - $state['subtotal']) . ' (за цінами майстра).';
	}

	/** Мінімальна сума для цін майстра, текстом («3 000 грн»); порожньо — не діє */
	public function masterMinText() {
		$min = (int)$this->get('master_min_order');

		return $min > 0 ? $this->grn($min) : '';
	}

	// «3 000 грн» (нерозривні пробіли) — для підказок, як у банері знижки
	private function grn($value) {
		return number_format(ceil((float)$value), 0, '', "\xc2\xa0") . "\xc2\xa0грн";
	}

	/** Рекомендована ціна продажу товару (адмінка → товар → «Дані»); 0 — не задана */
	public function rrp($product_id) {
		try {
			$query = $this->db->query("SELECT rrp FROM `" . DB_PREFIX . "tiarecolor_product` WHERE product_id = '" . (int)$product_id . "'");

			return $query->num_rows ? (float)$query->row['rrp'] : 0.0;
		} catch (Exception $e) {
			return 0.0;   // таблиці ще немає (не виконано update-11)
		}
	}

	/* ---------- Пагінація OpenCart → пагінація макета ---------- */
	// Pagination::render() у 3.0.x завжди дає <ul class="pagination"> з посиланнями |< < 1 2 3 > >|.
	public function pager($html) {
		$pages = array();
		$prev = $next = '';

		if (!$html) {
			return array('pages' => array(), 'prev' => '', 'next' => '');
		}

		if (preg_match_all('#<li(?: class="([^"]*)")?>\s*(?:<a href="([^"]*)">([^<]*)</a>|<span>([^<]*)</span>)\s*</li>#u', $html, $m, PREG_SET_ORDER)) {
			$current = 0;

			foreach ($m as $row) {
				$label = trim(html_entity_decode($row[3] !== '' ? $row[3] : (isset($row[4]) ? $row[4] : ''), ENT_QUOTES, 'UTF-8'));

				if (ctype_digit($label)) {
					$active = isset($row[1]) && strpos($row[1], 'active') !== false;
					$pages[] = array('num' => (int)$label, 'href' => $row[2], 'active' => $active);

					if ($active) {
						$current = (int)$label;
					}
				}
			}

			foreach ($pages as $p) {
				if ($p['num'] == $current - 1) {
					$prev = $p['href'];
				}

				if ($p['num'] == $current + 1) {
					$next = $p['href'];
				}
			}

			$pages = $this->pagerWindow($pages, $current, $m);

			foreach ($pages as &$p) {
				if (isset($p['num']) && $p['num'] == 1) {
					$p['href'] = $this->firstPage($p['href']);
				}
			}

			unset($p);

			$prev = $current == 2 ? $this->firstPage($prev) : $prev;
		}

		return array('pages' => $pages, 'prev' => $prev, 'next' => $next);
	}

	/* Адреса першої сторінки списку — без «?page=1» і зайвої скісної риски: інакше посилання веде через перенаправлення */
	private function firstPage($href) {
		list($path, $query) = array_pad(explode('?', (string)$href, 2), 2, '');
		$parts = array_filter(preg_split('/&(?:amp;)?/', $query), function ($part) { return $part !== '' && $part !== 'page=1' && $part !== 'page='; });

		if ($parts) {
			return $path . '?' . implode('&amp;', $parts);
		}

		return substr_count($path, '/') > 3 ? rtrim($path, '/') : $path;
	}

	/** Назва добірки за тегом: з «Готових рішень» у налаштуваннях («Для сухого волосся»), інакше — сам тег з великої літери */
	public function tagTitle($tag) {
		$tag = trim(html_entity_decode((string)$tag, ENT_QUOTES, 'UTF-8'));

		foreach ((array)$this->get('ready') as $row) {
			if (!empty($row['tag']) && !empty($row['name']) && utf8_strtolower(trim(html_entity_decode($row['tag'], ENT_QUOTES, 'UTF-8'))) === utf8_strtolower($tag)) {
				return $row['name'];
			}
		}

		return htmlspecialchars(utf8_strtoupper(utf8_substr($tag, 0, 1)) . utf8_substr($tag, 1), ENT_QUOTES, 'UTF-8');
	}

	/* Багато сторінок → «1 … 4 5 6 … 57»: перша, остання й сусідні з поточною */
	private function pagerWindow($pages, $current, $links) {
		$known = array();
		$last = 0;

		foreach ($pages as $page) {
			$known[$page['num']] = $page;
			$last = max($last, $page['num']);
		}

		// остання сторінка — у посиланні «>|», його в списку номерів немає
		$pattern = '';

		foreach ($links as $row) {
			if ($row[2] !== '' && preg_match('/^(.*[?&;]page=)(\d+)(.*)$/', $row[2], $x)) {
				$last = max($last, (int)$x[2]);
				$pattern = $x;
			}
		}

		if ($last <= 7 || !$current || !$pattern) {
			return $pages;
		}

		$from = max(2, min($current - 1, $last - 4));
		$to = min($last - 1, max($current + 1, 5));
		$out = array();

		foreach (array_merge(array(1), range($from, $to), array($last)) as $i => $num) {
			if ($out && $num - $before > 1) {
				$out[] = array('gap' => true);
			}

			$out[] = isset($known[$num]) ? $known[$num] : array('num' => $num, 'href' => $num == 1 ? preg_replace('/[?&](?:amp;)?$/', '', preg_replace('/page=$/', '', $pattern[1])) . $pattern[3] : $pattern[1] . $num . $pattern[3], 'active' => $num == $current);
			$before = $num;
		}

		return $out;
	}

	/* «Показано з 1 по 8 з 19 (всього 3 сторінок)» → [1, 8, 19, 3] незалежно від мовного пакета */
	public function results($text) {
		preg_match_all('/\d+/', (string)$text, $m);

		$n = array_map('intval', $m[0]);

		return array(
			'from'  => isset($n[0]) ? $n[0] : 0,
			'to'    => isset($n[1]) ? $n[1] : 0,
			'total' => isset($n[2]) ? $n[2] : 0,
			'pages' => isset($n[3]) ? $n[3] : 0
		);
	}
}
