<?php
/**
 * Tiarecolor — спільні дані теми: налаштування, картка товару, меню, «Раніше переглянуті».
 * Сумісно з OpenCart 3.0.3.x–3.0.4.x, PHP 7.2–8.3.
 */
class ModelExtensionTiarecolorTheme extends Model {
	private $settings = null;
	private $wishlist = null;
	private $categories = null;
	private $masters_root = null;

	/* ---------- Налаштування (module_tiarecolor_settings в oc_setting; значення за замовчуванням — system/library/tiarecolor/settings.php) ---------- */
	public function settings() {
		if ($this->settings === null) {
			require_once(DIR_SYSTEM . 'library/tiarecolor/settings.php');

			$saved = $this->config->get('module_tiarecolor_settings');

			if (is_string($saved)) {
				$saved = json_decode($saved, true);
			}

			$this->settings = TiarecolorSettings::upgrade($saved);
		}

		return $this->settings;
	}

	/* ---------- Листи: бренд для шапки й підвалу (system/library/tiarecolor/mail.php) ---------- */
	public function mailBrand() {
		require_once(DIR_SYSTEM . 'library/tiarecolor/mail.php');

		$url = $this->config->get('config_secure') ? $this->config->get('config_ssl') : $this->config->get('config_url');
		$links = $this->links();

		return TiarecolorMail::brand($this->settings(), $this->config->get('config_name'), $url ? $url : HTTP_SERVER, array(
			'catalog' => $links['latest'],
			'sale'    => $links['special'],
			'account' => $links['account']
		));
	}

	/* ---------- Накопичувальна знижка ---------- */
	// статуси оплачених замовлень (налаштування теми → «Бонуси й майстри»)
	public function paidStatuses() {
		$ids = array_filter(array_map('intval', (array)$this->get('discount_statuses', array())));

		return $ids ? $ids : array(0);
	}

	// сума оплачених замовлень покупця
	public function paidSum($customer_id) {
		if (!(int)$customer_id) {
			return 0.0;
		}

		$query = $this->db->query("SELECT SUM(total) AS total FROM `" . DB_PREFIX . "order` WHERE customer_id = '" . (int)$customer_id . "' AND order_status_id IN (" . implode(',', $this->paidStatuses()) . ")");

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

	/* Доставка «Нова Пошта» без API коштує в замовленні 0: «безкоштовно» від порогу з налаштувань теми (за сумою товарів), інакше — за тарифами перевізника.
	   Те саме правило, що в кошику й моделі доставки; для листів і сторінки замовлення в кабінеті */
	public function shippingText($goods) {
		$free = (int)$this->get('free_shipping');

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
		$info = $this->get('info');
		$links = array();

		foreach ($info as $key => $information_id) {
			$links[$key] = $this->url->link('information/information', 'information_id=' . (int)$information_id);
		}

		$links['home']     = $this->url->link('common/home');
		$links['contact']  = $this->url->link('information/contact');
		$links['special']  = $this->url->link('product/special');
		$links['latest']   = $this->url->link('extension/tiarecolor/products/latest');
		$links['hits']     = $this->url->link('extension/tiarecolor/products/hits');
		$links['brands']   = $this->url->link('product/manufacturer');
		$links['search']   = $this->url->link('product/search');
		// дія форми пошуку: GET відкидає параметри з action, тому беремо адресу «з параметром» — SEO Pro дає /poshuk/ без зайвого 301
		$links['search_form'] = preg_replace('/\?.*$/', '', str_replace('&amp;', '&', $this->url->link('product/search', 'search=')));
		$links['account']  = $this->url->link('account/account', '', true);
		$links['login']    = $this->url->link('account/login', '', true);
		$links['register'] = $this->url->link('account/register', '', true);
		$links['verify']   = $this->url->link('extension/tiarecolor/account/verify', '', true);
		$links['wishlist'] = $this->url->link('account/wishlist', '', true);
		$links['order']    = $this->url->link('account/order', '', true);
		$links['reward']   = $this->url->link('account/reward', '', true);
		$links['logout']   = $this->url->link('account/logout', '', true);
		$links['cart']     = $this->url->link('checkout/cart');
		$links['checkout'] = $this->url->link('checkout/checkout', '', true);
		$links['blog']     = $this->url->link('blog/latest');
		$links['voucher']  = $this->url->link('account/voucher', '', true);
		// «Навчання»: окрема сторінка з налаштувань теми або блог «Навчання та гайди»
		$links['learn']    = $this->get('learn_href') ? html_entity_decode($this->get('learn_href'), ENT_QUOTES, 'UTF-8') : $links['blog'];

		return $links;
	}

	/* ---------- Дерево категорій (2 рівні) з кількістю товарів ---------- */
	public function categories() {
		if ($this->categories === null) {
			$this->load->model('catalog/category');
			$this->load->model('catalog/product');
			$this->load->model('tool/image');

			$this->categories = array();

			foreach ($this->model_catalog_category->getCategories(0) as $category) {
				$children = array();

				foreach ($this->model_catalog_category->getCategories($category['category_id']) as $child) {
					$children[] = array(
						'category_id' => $child['category_id'],
						'name'        => $child['name'],
						'href'        => $this->url->link('product/category', 'path=' . $category['category_id'] . '_' . $child['category_id']),
						'total'       => $this->countProducts($child['category_id'])
					);
				}

				$this->categories[] = array(
					'category_id' => $category['category_id'],
					'name'        => $category['name'],
					'top'         => (int)$category['top'],
					'image'       => $category['image'] && is_file(DIR_IMAGE . $category['image']) ? $this->model_tool_image->resize($category['image'], 80, 80) : '',
					'href'        => $this->url->link('product/category', 'path=' . $category['category_id']),
					'total'       => $this->countProducts($category['category_id']),
					'children'    => $children
				);
			}
		}

		return $this->categories;
	}

	/* ---------- «Для майстрів»: корінь з налаштувань теми, інакше — категорія з SEO-адресою tovary-dlia-maistriv ---------- */
	public function mastersRoot() {
		if ($this->masters_root === null) {
			$this->masters_root = 0;
			$id = (int)$this->get('masters_category');

			if (!$id) {
				$query = $this->db->query("SELECT query FROM `" . DB_PREFIX . "seo_url` WHERE keyword = 'tovary-dlia-maistriv' AND query LIKE 'category_id=%' AND store_id = '" . (int)$this->config->get('config_store_id') . "' LIMIT 1");
				$id = $query->num_rows ? (int)substr($query->row['query'], 12) : 0;
			}

			if ($id) {
				$this->load->model('catalog/category');
				$category = $this->model_catalog_category->getCategory($id);

				if ($category && !(int)$category['parent_id']) {
					$this->masters_root = $id;
				}
			}
		}

		return $this->masters_root;
	}

	/** Дерево розділу «Для майстрів»: групи (картинка 80×80) з пунктами. null — розділу немає або він порожній */
	public function masters() {
		$root_id = $this->mastersRoot();

		if (!$root_id) {
			return null;
		}

		$this->load->model('catalog/category');
		$this->load->model('tool/image');

		$root = $this->model_catalog_category->getCategory($root_id);
		$groups = array();

		foreach ($this->model_catalog_category->getCategories($root_id) as $group) {
			$children = array();

			foreach ($this->model_catalog_category->getCategories($group['category_id']) as $child) {
				$children[] = array(
					'name' => $child['name'],
					'href' => $this->url->link('product/category', 'path=' . $root_id . '_' . $group['category_id'] . '_' . $child['category_id'])
				);
			}

			$groups[] = array(
				'category_id' => $group['category_id'],
				'name'     => $group['name'],
				'image'    => $group['image'] && is_file(DIR_IMAGE . $group['image']) ? $this->model_tool_image->resize($group['image'], 80, 80) : '',
				'href'     => $this->url->link('product/category', 'path=' . $root_id . '_' . $group['category_id']),
				'children' => $children
			);
		}

		if (!$groups) {
			return null;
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

	private function countProducts($category_id) {
		if ($this->config->get('config_product_count') === '0') {
			return 0;
		}

		return (int)$this->model_catalog_product->getTotalProducts(array('filter_category_id' => $category_id, 'filter_sub_category' => true));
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

	/* ---------- Обране ---------- */
	public function wishlistIds() {
		if ($this->wishlist === null) {
			$this->wishlist = array();

			if ($this->customer->isLogged()) {
				$this->load->model('account/wishlist');

				foreach ($this->model_account_wishlist->getWishlist() as $row) {
					$this->wishlist[] = (int)$row['product_id'];
				}
			} elseif (!empty($this->session->data['wishlist'])) {
				$this->wishlist = array_map('intval', $this->session->data['wishlist']);
			}
		}

		return $this->wishlist;
	}

	public function wishlistCount() {
		return count($this->wishlistIds());
	}

	/* ---------- Позначки ---------- */
	public function flags($product) {
		$flags = array();

		if ((float)$product['special'] > 0 && (float)$product['special'] < (float)$product['price']) {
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

		$image = $product['image'] && is_file(DIR_IMAGE . $product['image']) ? $product['image'] : 'placeholder.png';
		$thumb = $this->model_tool_image->resize($image, $w, $h);

		$price = $special = false;
		$discount = 0;

		if ($this->showPrice()) {
			$price = $this->money($product['price'], $product['tax_class_id']);

			if ((float)$product['special'] > 0 && (float)$product['special'] < (float)$product['price']) {
				$special = $this->money($product['special'], $product['tax_class_id']);
				$discount = (int)round((1 - $product['special'] / $product['price']) * 100);
			}
		}

		$flags = $this->flags($product);
		$brand = isset($product['manufacturer']) ? (string)$product['manufacturer'] : '';

		// у картці бренд стоїть окремим рядком — прибираємо його з назви, щоб вона не повторювалась
		$title = $product['name'];

		if ($brand !== '') {
			$short = trim(preg_replace('/\s{2,}/u', ' ', str_ireplace(' ' . $brand . ' ', ' ', ' ' . $title . ' ')));

			if ($short !== '') {
				$title = $short;
			}
		}

		$swatch = '';

		$options = $this->model_catalog_product->getProductOptions($product['product_id']);

		foreach ($options as $option) {
			foreach ((array)$option['product_option_value'] as $value) {
				if (!empty($value['image']) && is_file(DIR_IMAGE . $value['image'])) {
					$swatch = $this->model_tool_image->resize($value['image'], 80, 80);
					break 2;
				}
			}
		}

		return array(
			'product_id' => (int)$product['product_id'],
			'href'       => $this->url->link('product/product', 'product_id=' . $product['product_id']),
			'name'       => $product['name'],
			'title'      => $title,
			'brand'      => $brand,
			'thumb'      => $thumb,
			'width'      => $w,
			'height'     => $h,
			'price'      => $price,
			'special'    => $special,
			'discount'   => $discount,
			'rating'     => (int)$product['rating'],
			'reviews'    => (int)$product['reviews'],
			'new'        => in_array('new', $flags) && !$special,
			'sale'       => (bool)$special,
			'hit'        => in_array('hit', $flags),
			'in_stock'   => (int)$product['quantity'] > 0,
			'stock'      => (int)$product['quantity'] > 0 ? '' : $product['stock_status'],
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
	public function latestIds($limit = 10) {
		$this->load->model('catalog/product');

		return array_keys($this->model_catalog_product->getProducts(array('sort' => 'p.date_added', 'order' => 'DESC', 'start' => 0, 'limit' => $limit)));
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

			$count += (int)$product['quantity'];
			$regular += $this->tax->calculate(max($base, $price), $product['tax_class_id'], $this->config->get('config_tax')) * $product['quantity'];
			$actual += $this->tax->calculate($price, $product['tax_class_id'], $this->config->get('config_tax')) * $product['quantity'];

			$items[] = array(
				'cart_id'    => $product['cart_id'],
				'product_id' => $product['product_id'],
				'stock'      => $product['stock'],
				'available'  => $this->available($product, $info),
				'line_total' => $m->money($price * $product['quantity'], $product['tax_class_id']),
				'thumb_lg'   => $product['image'] && is_file(DIR_IMAGE . $product['image']) ? $this->model_tool_image->resize($product['image'], 220, 220) : '',
				'name'     => $product['name'],
				'brand'    => $info ? $info['manufacturer'] : '',
				'thumb'    => $product['image'] && is_file(DIR_IMAGE . $product['image']) ? $this->model_tool_image->resize($product['image'], 144, 144) : '',
				'option'   => $option_data,
				'quantity' => (int)$product['quantity'],
				'price'    => $m->money($price, $product['tax_class_id']),
				'old'      => $base > $price ? $m->money($base, $product['tax_class_id']) : '',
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

		$free = (int)$m->get('free_shipping');

		if (!$shipping) {
			$shipping = $free && $actual >= $free ? 'безкоштовно' : 'за тарифами перевізника';
		}

		return array(
			'items'      => $items,
			'count'      => $count,
			'regular'    => $m->money($regular),
			'discount'   => $regular - $actual > 0.009 ? '−' . $m->money($regular - $actual) : '',
			'shipping'   => $shipping,
			'rows'       => $rows,
			'total'      => $m->money($result['total']),
			'total_value'=> $result['total'],
			'goods_total'=> $m->money($result['total'] - $ship_value),   // без доставки — для мінікошика
			'count_text' => $count . ' ' . $this->plural($count, 'товар', 'товари', 'товарів'),
			'ship_left'  => $free && $actual < $free ? $m->money($free - $actual) : '',
			'ship_pct'   => $free ? min(100, (int)round($actual * 100 / $free)) : 100,
			'free'       => $free,
			'master_note'=> $this->masterNote()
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
		}

		return array('pages' => $pages, 'prev' => $prev, 'next' => $next);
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
