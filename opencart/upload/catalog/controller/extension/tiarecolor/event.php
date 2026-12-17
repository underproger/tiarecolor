<?php
require_once(DIR_SYSTEM . 'library/tiarecolor/settings.php');
/**
 * Tiarecolor — події теми (реєструються в oc_event з кодом «tiarecolor»).
 * Додають у шаблони дані, яких немає в стандартних контролерах OpenCart: меню, картки товарів, пагінацію макета тощо.
 * Стандартні контролери не змінюються.
 */
class ControllerExtensionTiarecolorEvent extends Controller {

	/* ---------- Загальні дані для шапки й підвалу (рахуються один раз за запит) ---------- */
	private function common() {
		if ($this->registry->has('tiarecolor_common')) {
			return $this->registry->get('tiarecolor_common');
		}

		$this->load->model('extension/tiarecolor/theme');
		$this->load->model('catalog/information');
		$this->load->model('catalog/manufacturer');

		$m = $this->model_extension_tiarecolor_theme;
		$links = $m->links();

		$tc = array();
		$tc['assets'] = $m->assets();
		$tc['ver'] = '2026121702';
		$tc['jquery'] = is_file(DIR_APPLICATION . 'view/javascript/jquery/jquery-3.7.1.min.js') ? 'catalog/view/javascript/jquery/jquery-3.7.1.min.js' : 'catalog/view/javascript/jquery/jquery-2.1.1.min.js';
		$tc['links'] = $links;
		$tc['topbar'] = $m->get('topbar');
		$tc['email'] = $m->get('email');
		$tc['schedule'] = $m->get('schedule');
		$tc['free_shipping'] = (int)$m->get('free_shipping');
		$tc['logged'] = $this->customer->isLogged();
		$tc['firstname'] = $this->customer->isLogged() ? $this->customer->getFirstName() : '';
		$tc['is_master'] = $m->isMaster();
		$tc['cart_count'] = $this->cart->countProducts() + (isset($this->session->data['vouchers']) ? count($this->session->data['vouchers']) : 0);
		$tc['wishlist_count'] = $m->wishlistCount();
		$tc['search'] = isset($this->request->get['search']) ? $this->request->get['search'] : '';
		$tc['year'] = date('Y');
		$tc['store'] = $this->config->get('config_name');

		$tc['phones'] = array();

		foreach ((array)$m->get('phones') as $phone) {
			if (trim($phone) !== '') {
				$tc['phones'][] = array('label' => $phone, 'tel' => '+' . ltrim(preg_replace('/\D/', '', $phone), '+'));
			}
		}

		$labels = array('instagram' => 'Instagram', 'facebook' => 'Facebook', 'tiktok' => 'TikTok', 'youtube' => 'YouTube', 'telegram' => 'Telegram', 'viber' => 'Viber');
		$tc['socials'] = array();

		foreach ((array)$m->get('socials') as $key => $href) {
			if ($href) {
				$tc['socials'][] = array('key' => $key, 'href' => $href, 'label' => isset($labels[$key]) ? $labels[$key] : $key);
			}
		}

		// інформаційні сторінки: назви беремо з адмінки, вимкнені — не показуємо
		$info = array();

		foreach ((array)$m->get('info') as $key => $information_id) {
			$row = $this->model_catalog_information->getInformation((int)$information_id);

			if ($row) {
				$info[$key] = array('name' => $row['title'], 'href' => $links[$key]);
			}
		}

		$tc['info'] = $info;

		$pick = function ($keys) use ($info) {
			$out = array();

			foreach ($keys as $key) {
				if (isset($info[$key])) {
					$out[] = $info[$key];
				}
			}

			return $out;
		};

		$contact = array('name' => 'Контакти', 'href' => $links['contact']);
		$blog = array('name' => 'Навчання та гайди', 'href' => $links['blog']);

		// меню з макета 14.12: «Покупцям» без «Частих питань» (вони в підвалі), + подарункові сертифікати; «Для майстрів» — окремим пунктом
		$voucher = array('name' => 'Подарункові сертифікати', 'href' => $links['voucher']);
		$blog_item = array('name' => 'Блог', 'href' => $links['blog']);
		$learn = array('name' => 'Навчання та гайди', 'href' => $links['learn']);
		// «Навчання» і «Блог» — одна сторінка, поки в налаштуваннях теми не вказано окрему (тоді в списках показуються обидва)
		$tc['learn_separate'] = $links['learn'] !== $links['blog'];

		$tc['nav_buyers'] = array_merge($pick(array('delivery', 'returns', 'loyalty')), array($voucher), $pick(array('offer')));
		$tc['nav_about'] = array_merge($pick(array('about')), array($blog_item), $tc['learn_separate'] ? array($learn) : array(), array($contact));
		$tc['drawer_info'] = array_merge($tc['learn_separate'] ? array($blog_item) : array(), $pick(array('about', 'delivery', 'returns', 'loyalty')), array($contact), $pick(array('offer')));
		$tc['foot_buyers'] = array_merge($pick(array('loyalty', 'delivery', 'returns', 'faq')), array($blog));
		$tc['foot_masters'] = array_merge($pick(array('masters')), array(
			array('name' => 'Реєстрація майстра', 'href' => $links['register']),
			array('name' => 'Кабінет', 'href' => $links['account']),
			array('name' => 'Історія замовлень', 'href' => $links['order']),
			array('name' => 'Beauty coins', 'href' => $links['reward'])
		));
		$tc['legal'] = $pick(array('offer', 'privacy'));
		$tc['bottom'] = array_merge($pick(array('about')), array($contact, array('name' => 'Блог', 'href' => $links['blog'])));

		// категорії: мега-меню (по колонках), головне меню (top=1), бургер, підвал
		$categories = $m->categories();
		$tc['categories'] = $categories;

		// «Каталог товарів» — усі розділи, крім «Для майстрів» (у нього своє меню)
		$masters_root = $m->mastersRoot();
		$tc['catalog'] = array();

		foreach ($categories as $category) {
			if ($category['category_id'] != $masters_root) {
				$tc['catalog'][] = $category;
			}
		}

		$tc['mega'] = $m->columns($tc['catalog']);

		$tc['nav'] = array();

		foreach ($tc['catalog'] as $category) {
			if ($category['top']) {
				$tc['nav'][] = $category;
			}
		}

		// «Для майстрів»: групи з картинкою категорії або іконкою теми (колба, ножиці, фартух, мисочка)
		$tc['masters'] = $m->masters();

		if ($tc['masters']) {
			$icons = array('flask', 'scissors', 'apron', 'bowl');

			foreach ($tc['masters']['groups'] as $i => &$group) {
				$group['icon'] = 'm-' . $icons[$i % 4];
				$group['tint'] = $i % 3 + 1;
			}

			unset($group);
			$tc['masters']['columns'] = $m->columns($tc['masters']['groups']);
		}

		$tc['foot_catalog'] = array();

		foreach (array_slice($categories, 0, 4) as $category) {
			$tc['foot_catalog'][] = array('name' => $category['name'], 'href' => $category['href']);
		}

		$tc['foot_catalog'][] = array('name' => 'Новинки', 'href' => $links['latest']);
		$tc['foot_catalog'][] = array('name' => 'Акції', 'href' => $links['special']);

		// «Готові рішення»: пункти з групами (колонки меню); група без назви — пункти без заголовка
		$tc['ready'] = array();
		$groups = array();
		$meta = array();

		foreach ((array)$m->get('ready_groups') as $group) {
			$meta[$group['name']] = $group;
		}

		foreach ((array)$m->get('ready') as $item) {
			if (!empty($item['name'])) {
				$href = !empty($item['tag']) ? $this->url->link('product/search', 'tag=' . urlencode($item['tag'])) : (!empty($item['href']) ? $item['href'] : $links['hits']);
				$row = array('name' => $item['name'], 'href' => $href);
				$tc['ready'][] = $row;
				$groups[$item['group']][] = $row;
			}
		}

		$this->load->model('tool/image');
		$tc['ready_groups'] = array();
		$icons = array('waves', 'drop', 'sparkle');

		foreach ($groups as $name => $items) {
			$i = count($tc['ready_groups']);
			$image = isset($meta[$name]) ? $meta[$name]['image'] : '';

			$tc['ready_groups'][] = array(
				'name'     => (string)$name,
				'href'     => isset($meta[$name]) && $meta[$name]['href'] !== '' ? $meta[$name]['href'] : '',
				'image'    => $image && is_file(DIR_IMAGE . $image) ? $this->model_tool_image->resize($image, 80, 80) : '',
				'icon'     => 'm-' . $icons[$i % 3],
				'tint'     => $i % 3 + 1,
				'children' => $items
			);
		}

		$tc['ready_columns'] = $m->columns($tc['ready_groups']);

		$tc['brands'] = array();

		foreach ($this->model_catalog_manufacturer->getManufacturers() as $brand) {
			$tc['brands'][] = array(
				'manufacturer_id' => $brand['manufacturer_id'],
				'name'  => $brand['name'],
				'image' => $brand['image'],
				'href'  => $this->url->link('product/manufacturer/info', 'manufacturer_id=' . $brand['manufacturer_id'])
			);
		}

		// картки праворуч у великих меню (налаштування теми → «Каталог і меню»): фон 332×168 + текст або однотонна картка
		$fallbacks = array(
			'menu_promos'    => array($tc['ready'] ? $tc['ready'][0]['href'] : $links['hits'], $links['special']),
			'ready_promos'   => array($links['hits'], $links['voucher']),
			'masters_promos' => array($tc['masters'] ? $tc['masters']['href'] : $links['special'], $links['learn'])
		);

		foreach ($fallbacks as $key => $fallback) {
			$tc[$key] = array();

			foreach (array_slice(array_values((array)$m->get($key)), 0, 2) as $i => $promo) {
				if ($promo['image'] !== '' || $promo['title'] !== '' || $promo['label'] !== '') {
					$tc[$key][] = array(
						'image'  => $promo['image'] && is_file(DIR_IMAGE . $promo['image']) ? $this->imageUrl($promo['image']) : '',
						'href'   => !empty($promo['href']) ? $promo['href'] : $fallback[$i],
						'label'  => $promo['label'],
						'title'  => TiarecolorSettings::lines($promo['title']),
						'accent' => $promo['accent'],
						'button' => $promo['button'],
						'tone'   => $i + 1
					);
				}
			}
		}

		// смуга «Ціни для майстрів» у меню «Для майстрів»: гостю — реєстрація (вікно з роллю «майстер»), покупцю — заявка з документами
		$tc['masters_cta'] = $tc['is_master'] ? null : array(
			'href' => $tc['logged'] ? $links['verify'] : $links['register'],
			'auth' => !$tc['logged']
		);

		$this->registry->set('tiarecolor_common', $tc);

		return $tc;
	}

	private function route() {
		return isset($this->request->get['route']) ? (string)$this->request->get['route'] : 'common/home';
	}

	private function bodyClass() {
		$route = $this->route();
		$map = array(
			'product/category' => 'page-catalog', 'product/search' => 'page-catalog', 'product/special' => 'page-catalog',
			'product/manufacturer/info' => 'page-catalog', 'product/product' => 'page-product',
			'checkout/cart' => 'page-cart', 'checkout/checkout' => 'page-checkout', 'information/contact' => 'page-contacts',
			'information/information' => 'page-info', 'product/manufacturer' => 'page-info', 'error/not_found' => 'page-info',
			'blog/latest' => 'page-blog', 'blog/category' => 'page-blog', 'blog/article' => 'page-blog'
		);

		if (isset($map[$route])) {
			return $map[$route];
		}

		if (strpos($route, 'extension/tiarecolor/products') === 0) {
			return 'page-catalog';
		}

		if (in_array($route, array('account/login', 'account/register', 'account/forgotten', 'account/reset', 'account/success', 'account/logout'))) {
			return 'page-info';
		}

		if (strpos($route, 'extension/tiarecolor/account') === 0) {
			return 'page-account';
		}

		if (strpos($route, 'account/') === 0) {
			return 'page-account';
		}

		return '';
	}

	/* view/common/header/before */
	public function header(&$route, &$data) {
		$data['tc'] = $this->common();
		$data['tc']['body_class'] = $this->bodyClass();
	}

	/* view/common/footer/before */
	public function footer(&$route, &$data) {
		$data['tc'] = $this->common();
		$data['tc']['minicart'] = $this->load->controller('common/cart');
	}

	/* view/common/cart/before — мінікошик */
	public function cart(&$route, &$data) {
		$this->load->model('extension/tiarecolor/theme');
		$this->load->model('catalog/product');

		$m = $this->model_extension_tiarecolor_theme;
		$count = 0;

		foreach ($data['products'] as &$product) {
			$count += (int)$product['quantity'];
			$product['brand'] = '';
			$cart_id = $product['cart_id'];

			foreach ($this->cart->getProducts() as $row) {
				if ($row['cart_id'] == $cart_id) {
					$info = $this->model_catalog_product->getProduct($row['product_id']);
					$product['brand'] = $info ? $info['manufacturer'] : '';
					$product['product_id'] = $row['product_id'];
					break;
				}
			}
		}

		unset($product);

		$subtotal = $this->cart->getSubTotal();
		$free = (int)$m->get('free_shipping');

		// знижки: за акціями, накопичувальна, купон — як у кошику; «Разом» — після знижок, без доставки
		$lines = array();
		$total = $m->money($subtotal);

		if ($count) {
			$summary = $m->cartSummary();

			if ($summary['discount'] || $summary['rows']) {
				$lines[] = array('title' => 'Товари (' . $summary['count'] . ')', 'text' => $summary['regular'], 'minus' => false);

				if ($summary['discount']) {
					$lines[] = array('title' => 'Знижка за акціями', 'text' => $summary['discount'], 'minus' => true);
				}

				foreach ($summary['rows'] as $row) {
					$lines[] = array('title' => $row['title'], 'text' => $row['text'], 'minus' => strpos($row['text'], '−') === 0);
				}
			}

			$total = $summary['goods_total'];
		}

		$data['tc'] = array(
			'count'      => $count,
			'count_text' => $count ? $count . ' ' . $m->plural($count, 'товар', 'товари', 'товарів') : '',
			'lines'      => $lines,
			'total'      => $total,
			'ship_left'  => $free > $subtotal ? $m->money($free - $subtotal) : '',
			'ship_pct'   => $free ? min(100, round($subtotal / $free * 100)) : 100,
			'free'       => $free > 0,
			'catalog'    => $m->links()['latest'],
			'master_note'=> $m->masterNote()
		);
	}

	/* view/common/home/before */
	public function home(&$route, &$data) {
		$this->load->model('extension/tiarecolor/theme');
		$this->load->model('tool/image');

		$m = $this->model_extension_tiarecolor_theme;
		$tc = $this->common();
		$s = $m->settings();
		$links = $tc['links'];

		$home = array();

		$home['hero'] = array();

		foreach ((array)$s['hero'] as $slide) {
			$home['hero'][] = array(
				'image'  => $this->imageUrl(isset($slide['image']) ? $slide['image'] : ''),
				'title'  => isset($slide['title']) ? $slide['title'] : '',
				'script' => isset($slide['script']) ? $slide['script'] : '',
				'text'   => isset($slide['text']) ? TiarecolorSettings::lines($slide['text']) : '',
				'button' => isset($slide['button']) ? $slide['button'] : '',
				'href'   => !empty($slide['href']) ? $slide['href'] : $links['special']
			);
		}

		$home['marquee'] = (array)$s['marquee'];

		// плитки категорій: перша велика — увесь каталог, далі — категорії з налаштувань
		$home['tiles'] = array();
		$total_all = $this->model_catalog_product->getTotalProducts(array());

		foreach ((array)(isset($s['tiles']) ? $s['tiles'] : array()) as $i => $tile) {
			$href = $links['latest'];
			$count = $total_all;
			$title = isset($tile['title']) ? $tile['title'] : '';

			if (!empty($tile['category_id'])) {
				foreach ($tc['categories'] as $category) {
					if ($category['category_id'] == $tile['category_id']) {
						$href = $category['href'];
						$count = $category['total'];
						$title = $title ?: $category['name'];
					}
				}
			} elseif (!empty($tile['href'])) {
				$href = $tile['href'];
			}

			$home['tiles'][] = array(
				'title' => $title,
				'image' => $this->imageUrl(isset($tile['image']) ? $tile['image'] : ''),
				'href'  => $href,
				'count' => $m->countText($count),
				'light' => !empty($tile['light'])
			);
		}

		$home['latest'] = $m->cards($m->latestIds(10));
		$home['specials'] = $m->cards($m->specialIds(10));
		$home['hits'] = $m->cards($m->hitIds(10));
		$home['viewed'] = $m->cards($m->viewedIds(0, 10));

		$promo = $s['promo'];
		$home['promo'] = array(
			'image' => $this->imageUrl($promo['image']),
			'href'  => !empty($promo['href']) ? $promo['href'] : $links['special'],
			'alt'   => $promo['alt'] !== '' ? $promo['alt'] : $promo['badge'],
			'badge' => htmlspecialchars(mb_strtoupper(html_entity_decode($promo['badge'], ENT_QUOTES, 'UTF-8'), 'UTF-8'), ENT_QUOTES, 'UTF-8')
		);

		$verify = $s['verify'];
		$home['verify'] = array(
			'image'  => $this->imageUrl($verify['image']),
			'title'  => TiarecolorSettings::lines($verify['title']),
			'text'   => TiarecolorSettings::lines($verify['text']),
			'button' => $verify['button'],
			'href'   => !empty($verify['href']) ? $verify['href'] : (isset($tc['info']['masters']) ? $tc['info']['masters']['href'] : $links['register'])
		);

		// логотипи брендів: розміри підібрані під кожен логотип (налаштування brand_sizes), інакше — висота 40
		$sizes = isset($s['brand_sizes']) ? (array)$s['brand_sizes'] : array();
		$home['brands'] = array();

		foreach ($tc['brands'] as $brand) {
			if (!$brand['image'] || !is_file(DIR_IMAGE . $brand['image'])) {
				continue;
			}

			$size = isset($sizes[$brand['manufacturer_id']]) ? $sizes[$brand['manufacturer_id']] : null;

			if (!$size) {
				$info = @getimagesize(DIR_IMAGE . $brand['image']);
				$size = $info && $info[1] ? array((int)round(40 * $info[0] / $info[1]), 40) : array(120, 40);
			}

			$home['brands'][] = array_merge($brand, array('src' => $this->imageUrl($brand['image']), 'width' => $size[0], 'height' => $size[1]));
		}

		$home['reviews'] = array();

		foreach ($this->latestReviews(3) as $review) {
			$home['reviews'][] = array(
				'author'  => $review['author'],
				'rating'  => (int)$review['rating'],
				'text'    => utf8_strlen($review['text']) > 220 ? utf8_substr($review['text'], 0, 217) . '…' : $review['text'],
				'product' => $review['name'],
				'href'    => $this->url->link('product/product', 'product_id=' . $review['product_id']),
				'image'   => $review['image'] && is_file(DIR_IMAGE . $review['image']) ? $this->model_tool_image->resize($review['image'], 310, 376) : ''
			);
		}

		$home['instagram'] = array();

		foreach ((array)(isset($s['instagram']) ? $s['instagram'] : array()) as $image) {
			$home['instagram'][] = $this->imageUrl($image);
		}

		$home['instagram_href'] = isset($s['socials']['instagram']) ? $s['socials']['instagram'] : '';
		$home['instagram_tag'] = $s['instagram_tag'];
		$home['seo_title'] = $s['home_seo_title'];
		$home['seo_text'] = html_entity_decode($s['home_seo_text'], ENT_QUOTES, 'UTF-8');
		$home['h1'] = $this->config->get('config_name');

		$data['tc'] = $tc;
		$data['home'] = $home;
	}

	private function latestReviews($limit) {
		$query = $this->db->query("SELECT r.product_id, r.author, r.rating, r.text, pd.name, p.image FROM " . DB_PREFIX . "review r LEFT JOIN " . DB_PREFIX . "product p ON (r.product_id = p.product_id) LEFT JOIN " . DB_PREFIX . "product_description pd ON (p.product_id = pd.product_id) LEFT JOIN " . DB_PREFIX . "product_to_store p2s ON (p.product_id = p2s.product_id) WHERE r.status = '1' AND p.status = '1' AND p.date_available <= NOW() AND p2s.store_id = '" . (int)$this->config->get('config_store_id') . "' AND pd.language_id = '" . (int)$this->config->get('config_language_id') . "' ORDER BY r.date_added DESC LIMIT " . (int)$limit);

		return $query->rows;
	}

	/* Шлях у папці image/ → URL (без зміни розміру: SVG, логотипи, банери вже потрібного розміру) */
	private function imageUrl($path) {
		if (!$path) {
			return '';
		}

		if (preg_match('#^(https?:)?//#', $path) || strpos($path, 'catalog/view/') === 0) {
			return $path;
		}

		if (!is_file(DIR_IMAGE . $path)) {
			return '';
		}

		$base = $this->request->server['HTTPS'] ? $this->config->get('config_ssl') : $this->config->get('config_url');

		return $base . 'image/' . str_replace(' ', '%20', $path);
	}

	/* view/product/category|search|special|manufacturer_info/before — сторінки зі списком товарів */
	/**
	 * ocStore 3.0.4.1: якщо в Налаштування → «Ігнорувати noindex для сторінок з get параметрами» порожньо,
	 * product/category, special, manufacturer і блог падають на сортуванні / сторінках (in_array(): null).
	 * Підставляємо значення, яке не збігається з жодним параметром, — поведінка та сама, що з порожнім полем.
	 */
	public function noindexfix(&$route, &$args) {
		if (!$this->config->get('config_noindex_disallow_params')) {
			$this->config->set('config_noindex_disallow_params', '-');
		}
	}

	public function listing(&$route, &$data) {
		$this->load->model('extension/tiarecolor/theme');
		$this->load->model('catalog/product');

		$m = $this->model_extension_tiarecolor_theme;
		$tc = $this->common();

		$cards = array();

		if (!empty($data['products'])) {
			$cards = $m->cards($data['products']);
		}

		$results = $m->results(isset($data['results']) ? $data['results'] : '');
		$total = $results['total'] ?: count($cards);

		$list = array();
		$list['cards'] = $cards;
		$list['total'] = $total;
		$list['count_text'] = $total . ' ' . $m->plural($total, 'товар', 'товари', 'товарів');
		$list['shown_text'] = $total ? 'Показано ' . ($results['to'] ?: count($cards)) . ' із ' . $total . ' ' . $m->plural($total, 'товару', 'товарів', 'товарів') : '';
		$list['pager'] = $m->pager(isset($data['pagination']) ? $data['pagination'] : '');

		// обрані фільтри OCFilter — «чіпси» над товарами, як у макеті (у сайдбарі модуля блок «Обрано» прихований)
		$list['chips'] = array();
		$list['chips_reset'] = '';

		if ($this->registry->has('ocfilter')) {
			try {
				foreach ((array)$this->ocfilter->filter->getSelectedFilters() as $filter) {
					$slider = isset($filter['type']) && in_array($filter['type'], array('slide', 'slide_dual'));

					foreach ($filter['values'] as $value) {
						$name = $slider || preg_match('/^\d/', $value['name']) ? $filter['name'] . ': ' . $value['name'] : $value['name'];
						$list['chips'][] = array('name' => $name, 'href' => str_replace('&amp;', '&', $value['href']));
					}
				}

				if ($list['chips']) {
					$list['chips_reset'] = str_replace('&amp;', '&', $this->ocfilter->seo->link());
				}
			} catch (\Throwable $e) {
				$list['chips'] = array();
			}
		}

		// сортування: 5 варіантів макета; посилання будуємо з тих, що дає OpenCart (у них уже є фільтри й шлях)
		$list['sorts'] = array();
		$base = '';
		$price_key = 'p.price';

		if (!empty($data['sorts'])) {
			foreach ($data['sorts'] as $sort) {
				// на сторінці акцій ціна сортується як ps.price
				if (preg_match('/^(p|ps)\.price-ASC$/', $sort['value'], $match)) {
					$base = $sort['href'];
					$price_key = $match[1] . '.price';
				}
			}
		}

		if ($base) {
			$current = (isset($data['sort']) ? $data['sort'] : 'p.sort_order') . '-' . (isset($data['order']) ? strtoupper($data['order']) : 'ASC');
			$variants = array(
				'p.sort_order-ASC'   => 'за популярністю',
				$price_key . '-ASC'  => 'спочатку дешевші',
				$price_key . '-DESC' => 'спочатку дорожчі',
				'p.date_added-DESC'  => 'новинки',
				'rating-DESC'        => 'за рейтингом'
			);

			// getProductSpecials не вміє сортувати за датою
			if ($price_key == 'ps.price') {
				unset($variants['p.date_added-DESC']);
			}

			foreach ($variants as $value => $text) {
				list($s, $o) = explode('-', $value);
				$href = str_replace(array('sort=' . $price_key, 'order=ASC'), array('sort=' . $s, 'order=' . $o), $base);
				$list['sorts'][] = array('value' => $value, 'text' => $text, 'href' => $href, 'active' => $value == $current);
			}
		}

		$list['sort_text'] = 'за популярністю';

		foreach ($list['sorts'] as $sort) {
			if ($sort['active']) {
				$list['sort_text'] = $sort['text'];
			}
		}

		// розділи каталогу з лічильниками; активні — за поточним шляхом
		$path = isset($this->request->get['path']) ? array_map('intval', explode('_', (string)$this->request->get['path'])) : array();
		$list['nav'] = array();

		foreach ($tc['categories'] as $category) {
			if (!$category['total']) {
				continue;
			}

			$children = array();

			foreach ($category['children'] as $child) {
				if ($child['total']) {
					$children[] = array_merge($child, array('active' => in_array($child['category_id'], $path)));
				}
			}

			$list['nav'][] = array_merge($category, array('children' => $children, 'active' => in_array($category['category_id'], $path), 'current' => end($path) == $category['category_id']));
		}

		$list['all_href'] = $tc['links']['latest'];
		$list['all_total'] = $this->model_catalog_product->getTotalProducts(array());
		$list['all_active'] = false;
		$list['masters_href'] = isset($tc['info']['masters']) ? $tc['info']['masters']['href'] : $tc['links']['register'];

		$data['tc'] = $tc;
		$data['list'] = $list;
	}

	/* view/product/product/before — картка товару */
	public function product(&$route, &$data) {
		$this->load->model('extension/tiarecolor/theme');
		$this->load->model('catalog/product');
		$this->load->model('catalog/review');

		$m = $this->model_extension_tiarecolor_theme;
		$tc = $this->common();
		$product_id = (int)$data['product_id'];
		$info = $this->model_catalog_product->getProduct($product_id);

		$p = array();
		$p['sku'] = $info['sku'] ? $info['sku'] : $info['model'];
		$p['brand'] = $info['manufacturer'];
		$p['in_stock'] = (int)$info['quantity'] > 0;
		$p['stock'] = $p['in_stock'] ? 'В наявності' : $info['stock_status'];
		$p['rating'] = (int)$info['rating'];
		$p['rating_value'] = $info['reviews'] ? number_format($this->avgRating($product_id), 1, '.', '') : '';
		$p['reviews'] = (int)$info['reviews'];
		$p['reviews_text'] = $p['reviews'] . ' ' . $m->plural($p['reviews'], 'відгук', 'відгуки', 'відгуків');
		$p['reviews_gen'] = $p['reviews'] . ' ' . $m->plural($p['reviews'], 'відгуку', 'відгуків', 'відгуків');
		$p['wishlist'] = in_array($product_id, $m->wishlistIds());
		$p['flags'] = $m->flags($info);
		$p['is_master'] = $m->isMaster();
		$p['logged'] = $this->customer->isLogged();

		// майстру: від якої суми діє ціна майстра і рекомендована ціна продажу (своя з товару або роздрібна)
		if ($p['is_master']) {
			$rrp = $m->rrp($product_id);
			$p['master_min'] = $m->masterMinText();
			$p['rrp'] = $this->currency->format($this->tax->calculate($rrp > 0 ? $rrp : (float)$info['price'], $info['tax_class_id'], $this->config->get('config_tax')), $this->session->data['currency']);
		}
		$p['discount'] = ((float)$info['special'] > 0 && (float)$info['special'] < (float)$info['price']) ? (int)round((1 - $info['special'] / $info['price']) * 100) : 0;
		$p['wholesale'] = !empty($data['discounts']) ? $data['discounts'][0] : null;
		$p['free_shipping'] = (int)$m->get('free_shipping') > 0 ? $m->money((int)$m->get('free_shipping')) : '';

		// характеристики → дві колонки; група «Вкладки товару» → окремі блоки (короткий опис під назвою, спосіб застосування, склад, інструкція)
		$specs = array(array('name' => 'Бренд', 'text' => $info['manufacturer']));
		$tabs = array('usage' => '', 'ingredients' => '', 'manual' => '', 'volume' => '', 'lead' => '');

		foreach ($data['attribute_groups'] as $group) {
			foreach ($group['attribute'] as $attribute) {
				$name = utf8_strtolower($attribute['name']);
				$text = trim($attribute['text']);

				if (utf8_strpos($name, 'спосіб застосування') === 0) {
					$tabs['usage'] = $text;
				} elseif (utf8_strpos($name, 'склад') === 0) {
					$tabs['ingredients'] = $text;
				} elseif (utf8_strpos($name, 'інструкція') === 0) {
					$tabs['manual'] = $text;
				} elseif (utf8_strpos($name, 'короткий опис') === 0) {
					$tabs['lead'] = $text;
				} else {
					if (utf8_strpos($name, "об'єм") === 0 || utf8_strpos($name, 'об&#039;єм') === 0) {
						$tabs['volume'] = $text;
					}

					$specs[] = array('name' => $attribute['name'], 'text' => $text);
				}
			}
		}

		$specs[] = array('name' => 'Артикул', 'text' => $p['sku']);
		$half = (int)ceil(count($specs) / 2);
		$p['specs'] = array(array_slice($specs, 0, $half), array_slice($specs, $half));

		// спосіб застосування: кожен рядок — крок; рядок, що починається з «Увага», — попередження
		$steps = array();
		$notice = '';

		foreach (preg_split('/\r\n|\r|\n/', html_entity_decode($tabs['usage'], ENT_QUOTES, 'UTF-8')) as $line) {
			$line = trim(preg_replace('/^\d+[.)]\s*/u', '', trim($line)));

			if ($line === '') {
				continue;
			}

			if (preg_match('/^увага[.:!]?\s*/iu', $line)) {
				$notice = trim(preg_replace('/^увага[.:!]?\s*/iu', '', $line));
			} else {
				$steps[] = htmlspecialchars($line, ENT_QUOTES, 'UTF-8');
			}
		}

		$p['steps'] = $steps;
		$p['notice'] = $notice ? htmlspecialchars($notice, ENT_QUOTES, 'UTF-8') : '';
		$p['ingredients'] = $tabs['ingredients'] ? nl2br($tabs['ingredients']) : '';
		$p['manual'] = $tabs['manual'] ? html_entity_decode($tabs['manual'], ENT_QUOTES, 'UTF-8') : '';
		$p['volume'] = $tabs['volume'];
		$p['lead'] = $tabs['lead'];

		// опції: з картинками → вибір відтінку (дропдаун + плашки), без — «пігулки»
		foreach ($data['options'] as &$option) {
			$option['with_images'] = false;

			foreach ($option['product_option_value'] as &$value) {
				if (!empty($value['image'])) {
					$option['with_images'] = true;
				}

				$value['price_value'] = (float)$info['special'] > 0 ? $info['special'] : $info['price'];
			}

			unset($value);
		}

		unset($option);

		// відгуки (перша сторінка; наступні — через product/product/review)
		$p['review_list'] = $this->reviewsHtml($product_id, 1);

		// слайдери: супутні товари й переглянуті
		$related = array();

		foreach ($this->model_catalog_product->getProductRelated($product_id) as $row) {
			$related[] = $row;
		}

		$p['related'] = $m->cards($related);
		$p['viewed'] = $m->cards($m->viewedIds($product_id, 10));
		$m->addViewed($product_id);

		$p['loyalty_href'] = isset($tc['info']['loyalty']) ? $tc['info']['loyalty']['href'] : '';
		$p['delivery_href'] = isset($tc['info']['delivery']) ? $tc['info']['delivery']['href'] : '';
		$p['returns_href'] = isset($tc['info']['returns']) ? $tc['info']['returns']['href'] : '';

		$data['tc'] = $tc;
		$data['p'] = $p;
	}

	private function avgRating($product_id) {
		$query = $this->db->query("SELECT AVG(rating) AS total FROM " . DB_PREFIX . "review WHERE product_id = '" . (int)$product_id . "' AND status = '1'");

		return $query->row ? (float)$query->row['total'] : 0;
	}

	/* Список відгуків у розмітці макета (використовується і в product/review.twig) */
	public function reviewsHtml($product_id, $page = 1) {
		$this->load->model('catalog/review');
		$this->load->model('extension/tiarecolor/theme');

		$limit = 5;
		$data = array('reviews' => array());

		foreach ($this->model_catalog_review->getReviewsByProductId($product_id, ($page - 1) * $limit, $limit) as $result) {
			$data['reviews'][] = $this->reviewRow($result);
		}

		$total = $this->model_catalog_review->getTotalReviewsByProductId($product_id);

		$pagination = new Pagination();
		$pagination->total = $total;
		$pagination->page = $page;
		$pagination->limit = $limit;
		$pagination->url = $this->url->link('product/product/review', 'product_id=' . $product_id . '&page={page}');

		$data['pager'] = $this->model_extension_tiarecolor_theme->pager($pagination->render());

		return $this->load->view('extension/tiarecolor/reviews', $data);
	}

	private function reviewRow($result) {
		$words = preg_split('/\s+/u', trim(html_entity_decode($result['author'], ENT_QUOTES, 'UTF-8')));
		$initials = '';

		foreach (array_slice($words, 0, 2) as $word) {
			$initials .= utf8_strtoupper(utf8_substr($word, 0, 1));
		}

		$time = strtotime($result['date_added']);

		return array(
			'author'   => $result['author'],
			'initials' => htmlspecialchars($initials, ENT_QUOTES, 'UTF-8'),
			'text'     => nl2br($result['text']),
			'rating'   => (int)$result['rating'],
			'date'     => date('d.m.Y', $time),
			'datetime' => date('Y-m-d', $time)
		);
	}

	/* view/information/information/before — інформаційні сторінки */
	public function information(&$route, &$data) {
		$tc = $this->common();
		$data['tc'] = $tc;

		// сторінки з вёрстки (Про компанію, Доставка, FAQ…) — з полів редактора «Сторінки» в налаштуваннях теми
		$information_id = isset($this->request->get['information_id']) ? (int)$this->request->get['information_id'] : 0;
		$key = array_search($information_id, array_map('intval', (array)$this->model_extension_tiarecolor_theme->get('info', array())), true);

		if ($information_id && $key !== false) {
			$page = $this->page($key);

			if ($page !== '') {
				$data['description'] = $page;
			}
		}

		$html = isset($data['description']) ? $data['description'] : '';

		$data['tc_info'] = array(
			// сторінки з вёрстки мають власний заголовок H1 і розмітку блоків; нові сторінки з адмінки — простий текст
			'full'   => (bool)preg_match('/<h1[\s>]/i', $html),
			'sprite' => $this->extraSprite($html),
			'jsonld' => $this->faqJsonLd($html)
		);
	}

	/* Інформаційна сторінка з полів → HTML (шаблони extension/tiarecolor/page_*) */
	private function page($key) {
		require_once(DIR_SYSTEM . 'library/tiarecolor/pages.php');

		$fields = TiarecolorPages::schema($key);

		if (!$fields) {
			return '';
		}

		$m = $this->model_extension_tiarecolor_theme;
		$saved = $m->page($key);
		$base = $this->request->server['HTTPS'] ? $this->config->get('config_ssl') : $this->config->get('config_url');
		$image = function ($path) {
			return $this->imageUrl(html_entity_decode($path, ENT_QUOTES, 'UTF-8'));
		};
		$p = TiarecolorPages::prepare($fields, $saved !== null ? $saved : TiarecolorPages::defaults($key), $base, $image);
		$x = array();
		$layouts = array('delivery' => 'info', 'returns' => 'info', 'offer' => 'legal', 'privacy' => 'legal');

		if ($key == 'faq') {
			// теми-фільтри: лише ті, що є хоча б в одному питанні
			$slugs = array();

			foreach ($p['topics'] as $i => $topic) {
				$name = trim(html_entity_decode($topic['name'], ENT_QUOTES, 'UTF-8'));

				if ($name !== '' && !isset($slugs[$name])) {
					$slugs[$name] = 't' . ($i + 1);
				}
			}

			$x['items'] = array();
			$used = array();

			foreach ($p['items'] as $item) {
				$cats = array();

				foreach (array($item['topic'], $item['topic2']) as $topic) {
					$topic = trim(html_entity_decode($topic, ENT_QUOTES, 'UTF-8'));

					if (isset($slugs[$topic])) {
						$cats[] = $slugs[$topic];
						$used[$slugs[$topic]] = true;
					}
				}

				$item['cats'] = implode(' ', array_unique($cats));
				$x['items'][] = $item;
			}

			$x['topics'] = array();

			foreach ($p['topics'] as $topic) {
				$name = trim(html_entity_decode($topic['name'], ENT_QUOTES, 'UTF-8'));

				if (isset($slugs[$name]) && isset($used[$slugs[$name]])) {
					$x['topics'][] = array('slug' => $slugs[$name], 'name' => $topic['name']);
					unset($used[$slugs[$name]]);
				}
			}
		}

		if ($key == 'loyalty') {
			// рівні накопичувальної знижки для роздрібних покупців — ті самі, що діють у кошику (налаштування теми → «Бонуси й майстри»)
			$levels = array();

			foreach ((array)$m->get('discount_retail', array()) as $level) {
				if (isset($level[0], $level[1]) && (float)$level[0] >= 0 && (float)$level[1] > 0) {
					$levels[] = array((float)$level[0], (float)$level[1]);
				}
			}

			usort($levels, function ($a, $b) {
				return $a[0] < $b[0] ? -1 : ($a[0] > $b[0] ? 1 : 0);
			});

			$x['levels'] = array();
			$num = function ($n) {
				return number_format($n, 0, '', ' ');
			};

			foreach ($levels as $i => $level) {
				$x['levels'][] = array(
					'range'   => isset($levels[$i + 1]) ? 'від ' . $num($level[0]) . ' до ' . $num($levels[$i + 1][0] - 1) . ' грн' : 'від ' . $num($level[0]) . ' грн',
					'percent' => rtrim(rtrim(number_format($level[1], 2, ',', ''), '0'), ',')
				);
			}
		}

		return $this->load->view('extension/tiarecolor/page_' . (isset($layouts[$key]) ? $layouts[$key] : $key), array('p' => $p, 'x' => $x));
	}

	/* view/information/contact/before — контакти */
	public function contact(&$route, &$data) {
		$this->load->model('extension/tiarecolor/theme');

		$data['tc'] = $this->common();
		$data['tc_contact'] = array('messengers' => array());

		foreach ((array)$this->model_extension_tiarecolor_theme->get('messengers', array()) as $m) {
			if (!empty($m['key']) && !empty($m['href'])) {
				$data['tc_contact']['messengers'][] = array(
					'key'   => $m['key'],
					'label' => isset($m['label']) ? $m['label'] : ucfirst($m['key']),
					'value' => isset($m['value']) ? $m['value'] : '',
					'href'  => $m['href'],
					'blank' => (bool)preg_match('#^https?://#', $m['href'])
				);
			}
		}
	}

	/* language/information/contact/after — заголовок сторінки «Контакти» (у мовному пакеті — «Зворотній зв’язок») */
	public function langcontact(&$route, &$key, &$output) {
		$this->language->set('heading_title', 'Контакти');
	}

	/* view/error/not_found/before — 404, а також порожній кошик і «товар / категорію не знайдено» (OpenCart рендерить їх цим же шаблоном) */
	public function notfound(&$route, &$data) {
		$data['tc'] = $this->common();

		$current = $this->route();
		$nf = array('title' => 'Сторінку не знайдено', 'text' => 'Можливо, її перенесли або в адресі помилка. Спробуйте пошук або загляньте в каталог.', 'cart' => false);

		if ($current == 'checkout/cart') {
			$nf = array('title' => 'Кошик', 'text' => 'У кошику поки порожньо. Додайте товари з каталогу — вони з’являться тут.', 'cart' => true);
		} elseif ($current == 'product/product') {
			$nf['title'] = 'Товар не знайдено';
			$nf['text'] = 'Можливо, його вже немає в продажу. Перегляньте схожі товари в каталозі.';
		} elseif ($current == 'product/category' || $current == 'product/manufacturer/info') {
			$nf['title'] = 'Розділ не знайдено';
		}

		$data['tc_nf'] = $nf;
	}

	/* view/checkout/cart/before — сторінка кошика */
	public function cartpage(&$route, &$data) {
		$this->load->model('extension/tiarecolor/theme');

		$m = $this->model_extension_tiarecolor_theme;
		$tc = $this->common();

		$summary = $m->cartSummary();

		// замість «Товари, що відмічені *** …» — зрозуміле пояснення (біля кожного товару — скільки є)
		if (!$this->cart->hasStock() && !empty($data['error_warning'])) {
			$data['error_warning'] = $this->config->get('config_stock_checkout')
				? 'Деяких товарів немає в потрібній кількості — менеджер уточнить терміни після оформлення.'
				: 'Деяких товарів немає в потрібній кількості. Зменште кількість або видаліть їх, щоб оформити замовлення.';
		}

		// «Вам також може сподобатись»: хіти, яких ще немає в кошику
		$in_cart = array();

		foreach ($summary['items'] as $item) {
			$in_cart[] = (int)$item['product_id'];
		}

		$like = array_values(array_diff($m->hitIds(20), $in_cart));

		if (count($like) < 4) {
			$like = array_values(array_unique(array_merge($like, array_diff($m->latestIds(12), $in_cart))));
		}

		$summary['like'] = $m->cards(array_slice($like, 0, 10));
		$summary['coupon'] = isset($this->session->data['coupon']) ? $this->session->data['coupon'] : '';
		$summary['coupon_enabled'] = (bool)$this->config->get('total_coupon_status');
		$summary['checkout'] = $this->url->link('extension/tiarecolor/checkout', '', true);
		$summary['catalog'] = $tc['links']['latest'];
		$summary['loyalty'] = isset($tc['info']['loyalty']) ? $tc['info']['loyalty']['href'] : '';
		$summary['note'] = $this->levelNote();

		$data['tc'] = $tc;
		$data['tc_cart'] = $summary;
	}

	/* view/extension/tiarecolor/checkout/before — оформлення */
	public function checkoutpage(&$route, &$data) {
		$data['tc'] = $this->common();
	}

	/* view/common/success/before — «Дякуємо за замовлення», «Акаунт створено» тощо */
	public function success(&$route, &$data) {
		$tc = $this->common();
		$current = $this->route();

		$data['tc'] = $tc;
		$data['tc_success'] = array(
			'order'   => $current == 'checkout/success',
			'account' => strpos($current, 'account/') === 0,
			'catalog' => $tc['links']['latest'],
			'orders'  => $this->customer->isLogged() ? $tc['links']['order'] : '',
			'text'    => ''
		);

		// своє повідомлення замість стандартного (без рядка про «Файли для завантаження»)
		if ($data['tc_success']['order']) {
			$order_id = isset($this->session->data['tc_last_order']) ? (int)$this->session->data['tc_last_order'] : 0;
			$contact = $tc['links']['contact'];
			$text = array();

			if ($order_id) {
				$text[] = '<p class="success__order">Номер замовлення: №' . $order_id . '</p>';
			}

			$text[] = '<p>Ми зв’яжемося з вами найближчим часом, щоб підтвердити замовлення. Після підтвердження менеджер надішле посилання для оплати карткою.</p>';

			if ($this->customer->isLogged()) {
				$text[] = '<p>Статус і історія замовлень — в <a href="' . $tc['links']['order'] . '">особистому кабінеті</a>.</p>';
			}

			$text[] = '<p>Якщо виникли питання — <a href="' . $contact . '">напишіть нам</a>. Дякуємо за покупку!</p>';

			$data['tc_success']['text'] = implode('', $text);
		}
	}

	/**
	 * model/checkout/order/addOrderHistory/after — beauty coins клієнтам (не майстрам) за виконане замовлення.
	 * Правила зі сторінки «Програма лояльності»: % залежить від рівня (сума всіх виконаних замовлень покупця),
	 * на акційні товари не нараховуються, 1 coin = 1 грн. Скасування / повернення — нараховані бали знімаються.
	 * Зміна статусу в адмінці теж проходить тут (через API вітрини).
	 */
	public function coins(&$route, &$args, &$output = null) {
		$order_id = isset($args[0]) ? (int)$args[0] : 0;
		$status_id = isset($args[1]) ? (int)$args[1] : 0;

		$this->load->model('extension/tiarecolor/theme');
		$m = $this->model_extension_tiarecolor_theme;

		if (!$order_id || !$m->get('coins_status')) {
			return;
		}

		$order = $this->db->query("SELECT order_id, customer_id, customer_group_id, date_added FROM `" . DB_PREFIX . "order` WHERE order_id = '" . $order_id . "'")->row;

		if (!$order || !(int)$order['customer_id'] || (int)$order['customer_group_id'] == (int)$m->get('master_group_id')) {
			return;
		}

		$complete = array_map('intval', (array)$this->config->get('config_complete_status'));
		$processing = array_map('intval', (array)$this->config->get('config_processing_status'));
		$mark = 'Beauty coins за замовлення №' . $order_id;
		$existing = $this->db->query("SELECT customer_reward_id FROM " . DB_PREFIX . "customer_reward WHERE order_id = '" . $order_id . "' AND points > 0 AND description = '" . $this->db->escape($mark) . "'");

		if (in_array($status_id, $complete)) {
			if ($existing->num_rows) {
				return;
			}

			// сума покупок без акційних товарів (акція діяла для групи покупця на дату замовлення)
			$eligible = (float)$this->db->query("SELECT SUM(op.total) AS total FROM " . DB_PREFIX . "order_product op WHERE op.order_id = '" . $order_id . "' AND NOT EXISTS (SELECT 1 FROM " . DB_PREFIX . "product_special ps WHERE ps.product_id = op.product_id AND ps.customer_group_id = '" . (int)$order['customer_group_id'] . "' AND (ps.date_start = '0000-00-00' OR ps.date_start <= '" . $this->db->escape($order['date_added']) . "') AND (ps.date_end = '0000-00-00' OR ps.date_end > '" . $this->db->escape($order['date_added']) . "'))")->row['total'];

			// рівень — за сумою всіх виконаних замовлень покупця
			$spent = (float)$this->db->query("SELECT SUM(total) AS total FROM `" . DB_PREFIX . "order` WHERE customer_id = '" . (int)$order['customer_id'] . "' AND order_status_id IN (" . implode(',', $complete ?: array(0)) . ")")->row['total'];
			$percent = 0;

			foreach ((array)$m->get('coins_levels') as $level) {
				if (isset($level[0], $level[1]) && $spent >= (float)$level[0]) {
					$percent = max($percent, (float)$level[1]);
				}
			}

			$points = (int)floor($eligible * $percent / 100);

			if ($points > 0) {
				$this->db->query("INSERT INTO " . DB_PREFIX . "customer_reward SET customer_id = '" . (int)$order['customer_id'] . "', order_id = '" . $order_id . "', description = '" . $this->db->escape($mark) . "', points = '" . $points . "', date_added = NOW()");
			}
		} elseif ($existing->num_rows && !in_array($status_id, $processing)) {
			// скасовано / повернено після нарахування
			$this->db->query("DELETE FROM " . DB_PREFIX . "customer_reward WHERE customer_reward_id = '" . (int)$existing->row['customer_reward_id'] . "'");
		}
	}

	/**
	 * model/checkout/order/addOrderHistory/after — реферальний кешбек майстра (партнерська програма OpenCart, поле commission замовлення).
	 * Нараховується, лише коли замовлення оплачене (ті самі статуси, що для накопичувальної знижки в налаштуваннях теми),
	 * а якщо його потім скасують чи повернуть — знімається. «Автоматичну комісію» OpenCart (вона спрацьовує вже на «Очікує оплати»)
	 * update-11 вимикає; якщо її ввімкнуть знову, тут сума вирівнюється до правильної.
	 */
	public function referral(&$route, &$args, &$output = null) {
		$order_id = isset($args[0]) ? (int)$args[0] : 0;
		$status_id = isset($args[1]) ? (int)$args[1] : 0;

		if (!$order_id) {
			return;
		}

		$order = $this->db->query("SELECT o.affiliate_id, o.commission FROM `" . DB_PREFIX . "order` o JOIN " . DB_PREFIX . "customer c ON c.customer_id = o.affiliate_id WHERE o.order_id = '" . $order_id . "'")->row;

		if (!$order || !(int)$order['affiliate_id']) {
			return;
		}

		$this->load->model('extension/tiarecolor/theme');

		$affiliate_id = (int)$order['affiliate_id'];
		$paid = in_array($status_id, $this->model_extension_tiarecolor_theme->paidStatuses());
		$target = $paid ? round((float)$order['commission'], 2) : 0;
		$current = (float)$this->db->query("SELECT SUM(amount) AS total FROM " . DB_PREFIX . "customer_transaction WHERE customer_id = '" . $affiliate_id . "' AND order_id = '" . $order_id . "'")->row['total'];
		$diff = round($target - $current, 2);

		if (abs($diff) >= 0.01) {
			$this->load->model('account/customer');
			// через модель — щоб майстру пішов лист про нарахування / списання (оформлений темою)
			$this->model_account_customer->addTransaction($affiliate_id, ($diff > 0 ? 'Реферальний кешбек за замовлення №' : 'Скасування кешбеку за замовлення №') . $order_id, $diff, $order_id);
		}
	}

	/* ---------- Накопичувальна знижка: тексти для кабінету й кошика ---------- */
	private function grn($value) {
		return number_format(ceil((float)$value), 0, '', "\xc2\xa0") . "\xc2\xa0грн";
	}

	// банер «Ваша знижка» в кабінеті (як у макеті account.html); null — знижка вимкнена
	private function levelBanner() {
		$m = $this->model_extension_tiarecolor_theme;
		$level = $m->level();

		if (!$level || !$level['active'] || !$level['count']) {
			return null;
		}

		$nb = "\xc2\xa0";
		$scope = $m->get('discount_skip_special') ? 'діє на всі товари, крім акційних, автоматично' : 'діє на всі замовлення автоматично';

		if ($level['level'] && $level['next_from']) {
			$text = 'Рівень ' . $level['level'] . ' з ' . $level['count'] . ' — ' . $scope . '. До знижки ' . $m->pct($level['next_percent']) . $nb . '% залишилось покупок на ' . $this->grn($level['left']) . '.';
		} elseif ($level['level']) {
			$text = 'Рівень ' . $level['level'] . ' з ' . $level['count'] . ' — максимальна знижка, ' . $scope . '.';
		} else {
			$text = 'Знижка ' . $m->pct($level['next_percent']) . $nb . '% — після оплачених покупок на ' . $this->grn($level['next_from']) . '. Залишилось ' . $this->grn($level['left']) . '.';
		}

		// шкала: відрізок на кожен рівень (від порогу попереднього до свого), заповнення — сума оплачених замовлень
		$steps = array();
		$prev = 0;
		$rows = TiarecolorSettings::levelRows($m->get($level['master'] ? 'discount_master' : 'discount_retail', array()));

		foreach ($rows as $i => $row) {
			$span = max(0.01, $row[0] - $prev);
			$fill = $level['sum'] >= $row[0] ? 100 : max(0, min(100, ($level['sum'] - $prev) / $span * 100));
			$steps[] = array(
				'from'    => $this->grn($row[0]),
				'percent' => $m->pct($row[1]),
				'fill'    => round($fill, 1),
				'reached' => $level['sum'] + 0.005 >= $row[0],
				'next'    => $i == $level['level']
			);
			$prev = $row[0];
		}

		return array(
			'percent' => $m->pct($level['percent']),
			'level'   => $level['level'],
			'count'   => $level['count'],
			'text'    => $text,
			'sum'     => $this->grn($level['sum']),
			'steps'   => $steps,
			// для aria: скільки пройдено до наступного рівня
			'progress' => $level['next_from'] ? (int)round(max(0, min(100, ($level['sum'] - ($level['level'] ? $rows[$level['level'] - 1][0] : 0)) / max(0.01, $level['next_from'] - ($level['level'] ? $rows[$level['level'] - 1][0] : 0)) * 100))) : 100
		);
	}

	// примітка під підсумком у кошику
	private function levelNote() {
		$m = $this->model_extension_tiarecolor_theme;
		$level = $m->level();
		$nb = "\xc2\xa0";

		if ($level && $level['active'] && $level['count']) {
			if ($level['percent'] > 0 && $level['next_from']) {
				return 'Ваша накопичувальна знижка ' . $m->pct($level['percent']) . $nb . '% уже врахована. До знижки ' . $m->pct($level['next_percent']) . $nb . '% залишилось покупок на ' . $this->grn($level['left']) . '.';
			}

			if ($level['percent'] > 0) {
				return 'Ваша накопичувальна знижка ' . $m->pct($level['percent']) . $nb . '% уже врахована.';
			}

			return 'До накопичувальної знижки ' . $m->pct($level['next_percent']) . $nb . '% залишилось покупок на ' . $this->grn($level['left']) . '.';
		}

		if (!$this->customer->isLogged() && $m->get('discount_status')) {
			$max = 0;

			foreach ((array)$m->get('discount_retail', array()) as $row) {
				$max = max($max, (float)$row[1]);
			}

			if ($max > 0) {
				return 'Накопичувальна знижка до ' . $m->pct($max) . $nb . '% — для покупців з акаунтом.';
			}
		}

		if ($m->get('coins_status') && $this->customer->isLogged() && !($level && $level['master'])) {
			return 'За це замовлення нарахуємо beauty coins.';
		}

		return '';
	}

	/* controller/checkout/success/before — номер замовлення, поки OpenCart не очистив сесію */
	public function successbefore(&$route, &$args) {
		if (!empty($this->session->data['order_id'])) {
			$this->session->data['tc_last_order'] = (int)$this->session->data['order_id'];
		}
	}

	/* controller/checkout/checkout/before — стандартне оформлення → одна сторінка теми */
	public function checkoutredirect(&$route, &$args) {
		$this->response->redirect($this->url->link('extension/tiarecolor/checkout', '', true));
	}

	/* language/extension/payment/bank_transfer/after — поки немає модуля еквайрингу: оплата карткою за посиланням від менеджера */
	public function langbank(&$route, &$key, &$output) {
		$this->language->set('text_title', 'Оплата карткою онлайн');
		$this->language->set('text_instruction', 'Оплата карткою онлайн');
		$this->language->set('text_description', 'Після підтвердження замовлення менеджер надішле посилання для оплати карткою Visa / Mastercard, Apple Pay або Google Pay.');
		$this->language->set('text_payment', 'Замовлення відправимо після надходження оплати.');
	}

	/* Іконки, яких немає в загальному спрайті шапки (іконки інфосторінок, контактів, кабінету): лише ті, що є в розмітці */
	public function extraSprite($html) {
		if (!preg_match_all('/#i-([a-z0-9-]+)/', $html, $m)) {
			return '';
		}

		$this->load->model('extension/tiarecolor/theme');

		$file = DIR_TEMPLATE . $this->model_extension_tiarecolor_theme->themeDir() . '/assets/sprite-extra.svg';

		if (!is_file($file)) {
			return '';
		}

		$svg = file_get_contents($file);
		$out = '';

		foreach (array_unique($m[1]) as $id) {
			if (preg_match('#<symbol[^>]*\bid="i-' . preg_quote($id, '#') . '".*?</symbol>#s', $svg, $symbol)) {
				$out .= $symbol[0];
			}
		}

		return $out ? '<svg class="sprite" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" style="display:none">' . $out . '</svg>' : '';
	}

	/* ---------- Блог «Навчання та гайди» (стандартний блог ocStore, вигляд — blog.html / article.html) ---------- */

	/* view/blog/latest/before, view/blog/category/before — список: рубрики, перша стаття велика, далі сітка, сторінки */
	public function blog(&$route, &$data) {
		$tc = $this->common();
		$data['tc'] = $tc;

		$this->load->model('extension/tiarecolor/blog');
		$b = $this->model_extension_tiarecolor_blog;

		$current = 0;

		if ($this->route() == 'blog/category' && isset($this->request->get['blog_category_id'])) {
			$parts = explode('_', (string)$this->request->get['blog_category_id']);
			$current = (int)end($parts);
		}

		$ids = array();

		foreach (isset($data['articles']) ? (array)$data['articles'] : array() as $article) {
			$ids[] = (int)$article['article_id'];
		}

		$posts = $b->cards($ids, true);
		$rubrics = $b->rubrics();

		foreach ($rubrics as &$rubric) {
			$rubric['active'] = $rubric['id'] == $current;
		}

		unset($rubric);

		$blog_name = trim((string)$this->config->get('configblog_name')) ?: 'Навчання та гайди';

		if ($current) {
			$title = isset($data['heading_title']) ? $data['heading_title'] : $blog_name;
			// підзаголовок рубрики — її «Опис» (мета-теги — лише для пошуковиків)
			$sub = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(isset($data['description']) ? $data['description'] : ''), ENT_QUOTES, 'UTF-8')));
		} else {
			// підзаголовок сторінки блогу — окреме поле теми в Блог → Налаштування
			$title = $blog_name;
			$sub = trim(html_entity_decode((string)$this->config->get('configblog_tc_sub'), ENT_QUOTES, 'UTF-8'));
		}

		$blog_posts = array();

		foreach ($posts as $post) {
			$blog_posts[] = array('@type' => 'BlogPosting', 'headline' => $post['name'], 'url' => html_entity_decode($post['href'], ENT_QUOTES, 'UTF-8'), 'datePublished' => $post['datetime'], 'image' => $post['image']);
		}

		$data['tc_blog'] = array(
			'eyebrow'    => 'Блог ' . $tc['store'],
			'title'      => $title,
			'sub'        => $sub,
			'all'        => $this->url->link('blog/latest'),
			'all_active' => !$current,
			'rubrics'    => $rubrics,
			'featured'   => $posts ? $posts[0] : null,
			'posts'      => array_slice($posts, 1),
			'pager'      => $this->model_extension_tiarecolor_theme->pager(isset($data['pagination']) ? $data['pagination'] : ''),
			'jsonld'     => $this->ld(array(
				array('@type' => 'Blog', 'name' => $title . ' — блог ' . $tc['store'], 'url' => $this->pageUrl(), 'blogPost' => $blog_posts),
				$this->crumbsLd(isset($data['breadcrumbs']) ? $data['breadcrumbs'] : array())
			))
		);
	}

	/* view/blog/article/before — стаття: рубрика, дата, час читання, зміст із H2, теги, товари зі статті, «Читайте також» */
	public function article(&$route, &$data) {
		$tc = $this->common();
		$data['tc'] = $tc;

		$article_id = isset($this->request->get['article_id']) ? (int)$this->request->get['article_id'] : 0;

		$this->load->model('blog/article');
		$this->load->model('extension/tiarecolor/blog');
		$b = $this->model_extension_tiarecolor_blog;

		$info = $this->model_blog_article->getArticle($article_id);

		if (!$info) {
			return;
		}

		$html = html_entity_decode($info['description'], ENT_QUOTES, 'UTF-8');
		$body = $b->prepare($html);
		$rubric = $b->rubricOf($article_id);
		$cover = $b->cover($info['image'], ModelExtensionTiarecolorBlog::COVER[0], ModelExtensionTiarecolorBlog::COVER[1]);
		$extra = $b->extra($article_id);   // підзаголовок, теги, кнопка — поля теми у формі статті
		$lead = $extra['lead'];
		$seo = trim(html_entity_decode($info['meta_description'], ENT_QUOTES, 'UTF-8'));
		$title = isset($data['heading_title']) ? $data['heading_title'] : $info['name'];

		$related = array();

		foreach (isset($data['articles']) ? (array)$data['articles'] : array() as $row) {
			$related[] = (int)$row['article_id'];
		}

		$products = array();

		foreach (isset($data['products']) ? (array)$data['products'] : array() as $row) {
			$products[] = (int)$row['product_id'];
		}

		$base = !empty($this->request->server['HTTPS']) ? $this->config->get('config_ssl') : $this->config->get('config_url');

		$data['tc_post'] = array(
			'title'    => $title,
			'lead'     => $lead,
			'rubric'   => $rubric,
			'date'     => $b->date($info['date_added']),
			'datetime' => date('Y-m-d', strtotime($info['date_added'])),
			'minutes'  => $b->minutes($html),
			'cover'    => $cover,
			'cover_w'  => ModelExtensionTiarecolorBlog::COVER[0],
			'cover_h'  => ModelExtensionTiarecolorBlog::COVER[1],
			'cover_m'  => $b->cover($info['image'], ModelExtensionTiarecolorBlog::COVER_M[0], ModelExtensionTiarecolorBlog::COVER_M[1]),
			'html'     => $body['html'],
			'toc'      => $body['toc'],
			'tags'     => $b->tags($extra['tags']),
			'cta'      => $b->cta($extra),
			'author'   => array('initials' => 'TC', 'name' => 'Команда ' . $tc['store'], 'role' => 'Технологи-колористи'),
			'products' => $this->model_extension_tiarecolor_theme->cards($products),
			'catalog'  => $this->url->link('extension/tiarecolor/products'),
			'related'  => $b->related($article_id, $related, $rubric['id']),
			'all'      => $this->url->link('blog/latest'),
			'sprite'   => $this->extraSprite($body['html']),
			'jsonld'   => $this->ld(array(
				array(
					'@type' => 'BlogPosting', 'headline' => $info['name'], 'description' => $seo !== '' ? $seo : $lead, 'image' => $cover,
					'datePublished' => date('Y-m-d', strtotime($info['date_added'])), 'dateModified' => date('Y-m-d', strtotime($info['date_modified'])),
					'inLanguage' => 'uk', 'mainEntityOfPage' => $this->pageUrl(),
					'author' => array('@type' => 'Organization', 'name' => $tc['store'], 'url' => $base),
					'publisher' => array('@type' => 'Organization', 'name' => $tc['store'], 'logo' => array('@type' => 'ImageObject', 'url' => $base . $tc['assets'] . 'icons/icon-512.png'))
				),
				$this->crumbsLd(isset($data['breadcrumbs']) ? $data['breadcrumbs'] : array())
			))
		);
	}

	private function pageUrl() {
		$base = !empty($this->request->server['HTTPS']) ? $this->config->get('config_ssl') : $this->config->get('config_url');
		$uri = isset($this->request->server['REQUEST_URI']) ? (string)$this->request->server['REQUEST_URI'] : '/';

		return rtrim($base, '/') . '/' . ltrim(strtok($uri, '#'), '/');
	}

	private function crumbsLd($breadcrumbs) {
		$items = array();

		foreach (array_values($breadcrumbs) as $i => $crumb) {
			$items[] = array('@type' => 'ListItem', 'position' => $i + 1, 'name' => $i == 0 ? 'Головна' : html_entity_decode(strip_tags($crumb['text']), ENT_QUOTES, 'UTF-8'), 'item' => html_entity_decode($crumb['href'], ENT_QUOTES, 'UTF-8'));
		}

		return array('@type' => 'BreadcrumbList', 'itemListElement' => $items);
	}

	private function ld($graph) {
		return '<script type="application/ld+json">' . json_encode(array('@context' => 'https://schema.org', '@graph' => $graph), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) . '</script>';
	}

	/* FAQPage для пошуковиків — з блоків <details class="faq-item"> */
	private function faqJsonLd($html) {
		if (!preg_match_all('#<details[^>]*class="faq-item[^"]*"[^>]*>\s*<summary[^>]*>\s*<span>(.*?)</span>.*?</summary>\s*<div class="faq-item__a">(.*?)</div>\s*</details>#s', $html, $m, PREG_SET_ORDER)) {
			return '';
		}

		$items = array();

		foreach ($m as $row) {
			$items[] = array(
				'@type' => 'Question',
				'name' => trim(html_entity_decode(strip_tags($row[1]), ENT_QUOTES, 'UTF-8')),
				'acceptedAnswer' => array('@type' => 'Answer', 'text' => trim(strip_tags($row[2], '<a><b><br>')))
			);
		}

		$json = array('@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => $items);

		return '<script type="application/ld+json">' . json_encode($json, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) . '</script>';
	}

	/* ---------- Кабінет: view/account/… (before) і сторінки extension/tiarecolor/verify, referrals ---------- */
	public function account(&$route, &$data) {
		$this->load->model('extension/tiarecolor/account');
		$this->load->model('extension/tiarecolor/theme');

		$acc = $this->model_extension_tiarecolor_account;
		$m = $this->model_extension_tiarecolor_theme;
		$tc = $this->common();

		$data['tc'] = $tc;

		// вхід / реєстрація / відновлення — без меню кабінету
		if (in_array($route, array('account/login', 'account/register', 'account/forgotten', 'account/reset'))) {
			$data['tc_auth'] = array(
				'mode' => $route == 'account/register' ? 'register' : ($route == 'account/forgotten' ? 'forgot' : 'login'),
				// account/login переносить «куди повернутись» із сесії в $data['redirect']
				'redirect' => !empty($data['redirect']) ? str_replace('&amp;', '&', $data['redirect']) : (isset($this->session->data['redirect']) ? $this->session->data['redirect'] : '')
			);

			return;
		}

		if (!$this->customer->isLogged()) {
			return;
		}

		$master = $acc->isMaster();
		$crumbs = array(
			'account/account' => $master ? 'Огляд' : 'Огляд', 'account/order_list' => $master ? 'Замовлення за спец-цінами' : 'Мої замовлення',
			'account/order_info' => $master ? 'Замовлення за спец-цінами' : 'Мої замовлення', 'account/edit' => 'Особисті дані',
			'account/address_list' => 'Адреси доставки', 'account/wishlist' => 'Обране', 'account/reward' => 'Beauty coins',
			'account/transaction' => 'Бонуси', 'extension/tiarecolor/verify' => $master ? 'Статус і верифікація' : 'Верифікація майстра',
			'extension/tiarecolor/referrals' => 'Реферали'
		);

		$nav = $acc->nav();
		$user = $acc->user();

		$tc_acc = array(
			'master'   => $master,
			'section'  => $master ? 'Кабінет майстра' : 'Особистий кабінет',
			'crumb'    => isset($crumbs[$route]) ? $crumbs[$route] : (isset($data['heading_title']) ? $data['heading_title'] : ''),
			'root'     => $tc['links']['account'],
			'nav'      => $this->load->view('extension/tiarecolor/account_nav', array('nav' => $nav, 'user' => $user, 'master' => $master, 'logout' => $tc['links']['logout'])),
			'sprite'   => $this->extraSprite(implode(' ', array_map(function ($n) { return '#i-' . $n; }, array('verified', 'logout', 'edit', 'tick', 'cab-bag', 'cab-doc', 'cab-pct', 'cab-piggy', 'cab-receipt', 'cab-wallet', 'cab-userplus', 'cab-flower', 'cab-pdf', 'cab-jpg', 'cab-hourglass', 'cab-xcircle')))),
			'loyalty'  => isset($tc['info']['loyalty']) ? $tc['info']['loyalty']['href'] : '',
			'masters'  => isset($tc['info']['masters']) ? $tc['info']['masters']['href'] : '',
			'verify'   => $this->url->link('extension/tiarecolor/account/verify', '', true),
			'referrals'=> $this->url->link('extension/tiarecolor/account/referrals', '', true),
			'transactions' => $this->url->link('account/transaction', '', true),
			'phone'    => $tc['phones'] ? $tc['phones'][0] : null
		);

		$money = function ($v) {
			return $this->currency->format($v, $this->session->data['currency']);
		};
		$amount = function ($v) {
			// «2 450» без валюти — для великих цифр у плитках статистики
			return number_format(round($v), 0, '', ' ');
		};

		switch ($route) {
			case 'account/account':
				$stats = $acc->orderStats();
				$tc_acc['stats'] = array('paid' => $amount($stats['paid']), 'count' => $stats['count'], 'wishlist' => $m->wishlistCount());
				$tc_acc['coins'] = $this->customer->getRewardPoints();
				$tc_acc['coins_on'] = (bool)$m->get('coins_status');
				$tc_acc['level'] = $this->levelBanner();
				$tc_acc['orders'] = $acc->orders(0, 3);

				if ($master) {
					$tx = $acc->transactionStats();
					$affiliate = $acc->affiliate(true);
					$tc_acc['tx'] = array('plus' => $amount($tx['plus']), 'minus' => $amount($tx['minus']), 'balance' => $amount($tx['balance']));
					$tc_acc['commission'] = rtrim(rtrim(number_format((float)$affiliate['commission'], 2, '.', ''), '0'), '.');
					$tc_acc['link'] = $acc->referralLink($affiliate['tracking']);
					$tc_acc['master_min'] = $m->masterMinText();
				}
				break;

			case 'account/order_list':
				$page = isset($this->request->get['page']) ? max(1, (int)$this->request->get['page']) : 1;
				$tc_acc['orders'] = $acc->orders(($page - 1) * 10, 10);
				$tc_acc['pager'] = $m->pager(isset($data['pagination']) ? $data['pagination'] : '');

				if ($master) {
					$ms = $acc->masterStats();
					$tc_acc['mstats'] = array('count' => $ms['count'], 'saving' => $amount($ms['saving']));
				}
				break;

			case 'account/order_info':
				$tc_acc['order'] = $this->orderDetails(isset($this->request->get['order_id']) ? (int)$this->request->get['order_id'] : 0, $master);
				break;

			case 'account/edit':
				$info = $acc->info();
				$tc_acc['form'] = array('firstname' => $info['firstname'], 'lastname' => $info['lastname'], 'telephone' => $info['telephone'], 'email' => $info['email'], 'newsletter' => (int)$info['newsletter']);
				break;

			case 'account/address_list':
				$this->load->model('account/address');

				$default = (int)$this->customer->getAddressId();
				$tc_acc['addresses'] = array();
				$n = 0;

				foreach ($this->model_account_address->getAddresses() as $address) {
					$n++;
					$tc_acc['addresses'][] = array(
						'address_id' => $address['address_id'],
						'label'      => $address['address_id'] == $default ? 'Основна адреса' : 'Адреса №' . $n,
						'main'       => $address['address_id'] == $default,
						'title'      => $address['address_1'],
						'city'       => $address['city'],
						'recipient'  => trim($address['firstname'] . ' ' . $address['lastname']),
						'phone'      => $address['address_2'],
						'json'       => htmlspecialchars(json_encode(array(
							'address_id' => $address['address_id'], 'recipient' => html_entity_decode(trim($address['firstname'] . ' ' . $address['lastname']), ENT_QUOTES, 'UTF-8'),
							'phone' => html_entity_decode($address['address_2'], ENT_QUOTES, 'UTF-8'), 'city' => html_entity_decode($address['city'], ENT_QUOTES, 'UTF-8'),
							'branch' => html_entity_decode($address['address_1'], ENT_QUOTES, 'UTF-8'), 'is_main' => $address['address_id'] == $default
						), JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8')
					);
				}

				$info = $acc->info();
				$tc_acc['defaults'] = array('recipient' => trim($info['firstname'] . ' ' . $info['lastname']), 'phone' => $info['telephone']);
				break;

			case 'account/wishlist':
				$tc_acc['cards'] = $m->cards($m->wishlistIds());
				break;

			case 'account/reward':
				$stats = $acc->rewardStats();
				$tc_acc['stats'] = array('plus' => $amount($stats['plus']), 'minus' => $amount($stats['minus']), 'balance' => $amount($stats['balance']));
				$tc_acc['rows'] = array();

				foreach (isset($data['rewards']) ? $data['rewards'] : array() as $row) {
					$points = (int)$row['points'];
					$tc_acc['rows'][] = array('date' => $row['date_added'], 'description' => $row['description'], 'plus' => $points >= 0, 'value' => ($points >= 0 ? '+ ' : '- ') . abs($points));
				}

				$tc_acc['pager'] = $m->pager(isset($data['pagination']) ? $data['pagination'] : '');
				break;

			case 'account/transaction':
				$stats = $acc->transactionStats();
				$tc_acc['stats'] = array('plus' => $amount($stats['plus']), 'minus' => $amount($stats['minus']), 'balance' => $amount($stats['balance']));
				$tc_acc['rows'] = array();

				$this->load->model('account/transaction');

				$page = isset($this->request->get['page']) ? max(1, (int)$this->request->get['page']) : 1;

				foreach ($this->model_account_transaction->getTransactions(array('sort' => 'date_added', 'order' => 'DESC', 'start' => ($page - 1) * 10, 'limit' => 10)) as $row) {
					$tc_acc['rows'][] = array('date' => date('d.m.y', strtotime($row['date_added'])), 'description' => $row['description'], 'plus' => $row['amount'] >= 0, 'value' => ($row['amount'] >= 0 ? '+ ' : '- ') . $money(abs($row['amount'])));
				}

				$tc_acc['pager'] = $m->pager(isset($data['pagination']) ? $data['pagination'] : '');
				$tc_acc['cart'] = $tc['links']['cart'];
				break;
		}

		$data['tc_acc'] = $tc_acc;
	}

	/* Деталі замовлення для макета: позиції, підсумки, доставка, ТТН (номер з коментаря в історії) */
	private function orderDetails($order_id, $master) {
		$this->load->model('account/order');
		$this->load->model('catalog/product');
		$this->load->model('tool/image');
		$this->load->model('extension/tiarecolor/account');

		$order = $this->model_account_order->getOrder($order_id);

		if (!$order) {
			return array();
		}

		$cur = function ($v) use ($order) {
			return $this->currency->format($v, $order['currency_code'], $order['currency_value']);
		};

		$lines = array();
		$count = 0;
		$retail = 0;
		$sum = 0;

		foreach ($this->model_account_order->getOrderProducts($order_id) as $product) {
			$info = $this->model_catalog_product->getProduct($product['product_id']);
			$options = array();

			foreach ($this->model_account_order->getOrderOptions($order_id, $product['order_product_id']) as $option) {
				$options[] = array('name' => $option['name'], 'value' => $option['value']);
			}

			$base = $info ? (float)$info['price'] : (float)$product['price'];
			$count += (int)$product['quantity'];
			$retail += max($base, (float)$product['price']) * $product['quantity'];
			$sum += (float)$product['total'];

			$lines[] = array(
				'name'     => $product['name'],
				'brand'    => $info ? $info['manufacturer'] : '',
				'thumb'    => $info && $info['image'] && is_file(DIR_IMAGE . $info['image']) ? $this->model_tool_image->resize($info['image'], 144, 144) : '',
				'href'     => $info ? $this->url->link('product/product', 'product_id=' . $product['product_id']) : '',
				'options'  => $options,
				'quantity' => (int)$product['quantity'],
				'price'    => $cur($product['price'] + ($this->config->get('config_tax') ? $product['tax'] : 0)),
				'old'      => $base > (float)$product['price'] ? $cur($base) : '',
				'order_product_id' => $product['order_product_id']
			);
		}

		$rows = array(array('title' => 'Товари (' . $count . ')' . ($master ? ', роздріб' : ''), 'text' => $cur($retail)));

		if ($retail - $sum > 0.009) {
			$rows[] = array('title' => $master ? 'Спец-ціна майстра' : 'Знижка за акціями', 'text' => '−' . $cur($retail - $sum));
		}

		$total = 0;
		$order_totals = $this->model_account_order->getOrderTotals($order_id);
		$goods = 0;

		foreach ($order_totals as $row) {
			if ($row['code'] == 'sub_total') {
				$goods = (float)$row['value'];
			}
		}

		$this->load->model('extension/tiarecolor/theme');
		$shipping_text = $this->model_extension_tiarecolor_theme->shippingText($goods) == 'безкоштовно' ? 'безкоштовно' : 'за тарифами Нової пошти';

		foreach ($order_totals as $row) {
			if ($row['code'] == 'total') {
				$total = $row['value'];
			} elseif ($row['code'] == 'shipping') {
				$shipping_text = (float)$row['value'] > 0 ? $cur($row['value']) : $shipping_text;
			} elseif ($row['code'] != 'sub_total') {
				$rows[] = array('title' => $row['title'], 'text' => $cur($row['value']));
			}
		}

		$rows[] = array('title' => 'Доставка', 'text' => $shipping_text);

		$ttn = '';

		foreach ($this->model_account_order->getOrderHistories($order_id) as $history) {
			if (preg_match('/\b(20\d{12}|59\d{12})\b/', $history['comment'], $match)) {
				$ttn = $match[1];
			}
		}

		$status = $this->db->query("SELECT name FROM " . DB_PREFIX . "order_status WHERE order_status_id = '" . (int)$order['order_status_id'] . "' AND language_id = '" . (int)$this->config->get('config_language_id') . "'")->row;

		return array(
			'order_id'  => $order['order_id'],
			'date'      => date('d.m.Y', strtotime($order['date_added'])),
			'status'    => $status ? $status['name'] : '',
			'kind'      => $this->model_extension_tiarecolor_account->statusKind($order['order_status_id']),
			'lines'     => $lines,
			'rows'      => $rows,
			'total'     => $cur($total),
			'paid'      => $this->model_extension_tiarecolor_account->statusKind($order['order_status_id']) != 'accepted',
			'shipping'  => array_filter(array($order['shipping_method'], trim($order['shipping_address_1'] . ', ' . $order['shipping_city'], ', '))),
			'recipient' => trim($order['shipping_firstname'] . ' ' . $order['shipping_lastname']) ?: trim($order['firstname'] . ' ' . $order['lastname']),
			'telephone' => $order['telephone'],
			'payment'   => $order['payment_method'],
			'ttn'       => $ttn,
			'track'     => $ttn ? 'https://novaposhta.ua/tracking/?cargo_number=' . $ttn : '',
			'back'      => $this->url->link('account/order', '', true),
			'comment'   => $order['comment']
		);
	}

	/* controller/account/password/before, controller/account/address/add|edit/before — ці форми є на сторінках макета */
	public function accredirect(&$route, &$args) {
		if (!$this->customer->isLogged()) {
			return;
		}

		if ($route == 'account/password') {
			$this->response->redirect($this->url->link('account/edit', '', true) . '#password');
		} else {
			$this->response->redirect($this->url->link('account/address', '', true));
		}
	}

	/* view/product/review/before — відгуки при перемиканні сторінок (AJAX) */
	public function review(&$route, &$data) {
		$product_id = isset($this->request->get['product_id']) ? (int)$this->request->get['product_id'] : 0;
		$page = isset($this->request->get['page']) ? max(1, (int)$this->request->get['page']) : 1;

		$data['tc_html'] = $this->reviewsHtml($product_id, $page);
	}
}
