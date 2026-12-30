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
		$tc['ver'] = '2026123101';
		$tc['stock_checkout'] = (bool)$this->config->get('config_stock_checkout');
		$tc['jquery'] = is_file(DIR_APPLICATION . 'view/javascript/jquery/jquery-3.7.1.min.js') ? 'catalog/view/javascript/jquery/jquery-3.7.1.min.js' : 'catalog/view/javascript/jquery/jquery-2.1.1.min.js';
		$tc['links'] = $links;
		$tc['topbar'] = $m->topbar();
		$tc['email'] = $m->get('email');
		$tc['schedule'] = $m->get('schedule');
		$tc['free_shipping'] = $m->freeShipping();
		$tc['free_text'] = $tc['free_shipping'] ? TiarecolorSettings::sum($tc['free_shipping']) : '';
		$tc['logged'] = $this->customer->isLogged();
		$tc['firstname'] = $this->customer->isLogged() ? $this->customer->getFirstName() : '';
		$tc['is_master'] = $m->isMaster();
		$tc['cart_count'] = $this->cart->countProducts() + (isset($this->session->data['vouchers']) ? count($this->session->data['vouchers']) : 0);
		$tc['wishlist_count'] = $m->wishlistCount();
		$tc['search'] = $this->registry->has('tc_search') ? $this->registry->get('tc_search')['typed'] : (isset($this->request->get['search']) ? $this->request->get['search'] : '');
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

		// сторінки Instagram (їх може бути кілька) — першими; Telegram — чат із менеджером з «Месенджерів», якщо окремого каналу не вказано
		$tc['instagram'] = array();

		foreach ((array)$m->get('instagram_pages') as $page) {
			if ($page['href'] !== '') {
				$tc['instagram'][] = array('tag' => $page['tag'] !== '' ? $page['tag'] : 'Instagram', 'href' => $page['href']);
			}
		}

		if ($tc['instagram']) {
			$tc['socials'][] = array('key' => 'instagram', 'href' => $tc['instagram'][0]['href'], 'label' => 'Instagram ' . $tc['instagram'][0]['tag']);
		}

		$tc['messengers'] = array();

		foreach ((array)$m->get('messengers', array()) as $item) {
			if (!empty($item['key']) && !empty($item['href'])) {
				$tc['messengers'][$item['key']] = array(
					'key'   => $item['key'],
					'label' => isset($item['label']) ? $item['label'] : ucfirst($item['key']),
					'value' => isset($item['value']) ? $item['value'] : '',
					'href'  => $item['href'],
					'blank' => (bool)preg_match('#^https?://#', $item['href'])
				);
			}
		}

		$socials = (array)$m->get('socials');

		if (empty($socials['telegram']) && isset($tc['messengers']['telegram'])) {
			$socials['telegram'] = $tc['messengers']['telegram']['href'];
		}

		foreach ($socials as $key => $href) {
			if ($href && ($key != 'instagram' || !$tc['instagram'])) {
				$tc['socials'][] = array('key' => $key, 'href' => $href, 'label' => isset($labels[$key]) ? $labels[$key] : $key);
			}
		}

		// швидкий зв'язок: перший месенджер (Telegram, інакше Viber / WhatsApp) або телефон
		$tc['manager'] = $tc['messengers'] ? (isset($tc['messengers']['telegram']) ? $tc['messengers']['telegram'] : reset($tc['messengers'])) : null;
		$tc['chat'] = (bool)$m->get('chat_status');
		$tc['chat_title'] = $m->get('chat_title') ?: 'Допомога';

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
		$tc['drawer_info'] = array_merge($tc['learn_separate'] ? array($blog_item) : array(), $pick(array('about', 'delivery', 'returns', 'loyalty', 'faq')), array($contact), $pick(array('offer', 'privacy')));
		$tc['foot_buyers'] = array_merge($pick(array('loyalty', 'delivery', 'returns', 'faq')), array($blog));
		$tc['foot_masters'] = array_merge($pick(array('masters')), array(
			array('name' => 'Реєстрація майстра', 'href' => $tc['logged'] ? $links['verify'] : $links['register_master'], 'auth' => $tc['logged'] ? '' : 'register-master'),
			array('name' => 'Кабінет', 'href' => $links['account']),
			array('name' => 'Історія замовлень', 'href' => $links['order'])
		));

		if (isset($info['loyalty'])) {
			$tc['foot_masters'][] = array('name' => 'Реферальна програма', 'href' => $info['loyalty']['href'] . '#referral');
		}

		$tc['legal'] = $pick(array('offer', 'privacy'));
		$tc['bottom'] = array_merge($pick(array('about')), array($contact, array('name' => 'Блог', 'href' => $links['blog']), array('name' => 'Карта сайту', 'href' => $links['sitemap'])));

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
		$m->saveCounts();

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
			'menu_promos'    => array($tc['ready_groups'] ? $links['sitemap'] . '#hotovi-rishennia' : $links['hits'], $links['special']),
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
						'tone'   => $i + 1,
						// «Підбір за типом волосся» без своєї адреси відкриває меню «Готові рішення»: список типів, а не перший із них
						'panel'  => $key == 'menu_promos' && !$i && empty($promo['href']) && $tc['ready_groups'] ? 'mega-ready' : ''
					);
				}
			}
		}

		// смуга «Ціни для майстрів» у меню «Для майстрів»: гостю — реєстрація (вікно з роллю «майстер»), покупцю — заявка з документами
		$tc['masters_cta'] = $tc['is_master'] ? null : array(
			'href' => $tc['logged'] ? $links['verify'] : $links['register_master'],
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
			'information/information' => 'page-info', 'information/sitemap' => 'page-info', 'account/return/add' => 'page-info', 'account/return/success' => 'page-info', 'product/manufacturer' => 'page-info', 'error/not_found' => 'page-info',
			'blog/latest' => 'page-blog', 'blog/category' => 'page-blog', 'blog/article' => 'page-blog'
		);

		if (isset($map[$route])) {
			return $map[$route];
		}

		if (strpos($route, 'extension/tiarecolor/products') === 0) {
			return 'page-catalog';
		}

		if (strpos($route, 'extension/tiarecolor/videos') === 0) {
			return 'page-blog';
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

		$this->load->model('extension/tiarecolor/seo');
		$data = $this->model_extension_tiarecolor_seo->head($this->route(), $data);

		// стандартні календар і лайтбокс OpenCart (понад 300 КБ скриптів у шапці сторінки товару) темі не потрібні: лайтбокс у неї свій, полів із датою немає
		foreach (array('scripts', 'styles') as $kind) {
			foreach (isset($data[$kind]) ? (array)$data[$kind] : array() as $key => $file) {
				$path = is_array($file) ? (string)$file['href'] : (string)$file;

				if (strpos($path, 'javascript/jquery/datetimepicker/') !== false || ($this->route() == 'product/product' && strpos($path, 'javascript/jquery/magnific/') !== false)) {
					unset($data[$kind][$key]);
				}
			}
		}
	}

	/* view/common/footer/before */
	public function footer(&$route, &$data) {
		$this->payCheck();

		$data['tc'] = $this->common();
		$data['tc']['minicart'] = $this->load->controller('common/cart');
	}

	/* view/common/cart/before — мінікошик */
	public function cart(&$route, &$data) {
		$this->load->model('extension/tiarecolor/theme');
		$this->load->model('catalog/product');

		$this->load->model('extension/tiarecolor/stock');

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
					$product['max'] = max(1, $this->model_extension_tiarecolor_stock->limit($row['product_id'], array_column($row['option'], 'product_option_value_id'), $cart_id));
					$product['no_price'] = $info && (float)$info['price'] <= 0;

					$image = $m->image($row['product_id'], $row['image'], array_column($row['option'], 'option_value_id'));

					if ($image === '' || $image !== $row['image']) {
						$product['thumb'] = $m->photo($image, 160, 160);   // фото обраного відтінку; без фото — заглушка, а не логотип OpenCart
					}

					break;
				}
			}
		}

		unset($product);

		$subtotal = $this->cart->getSubTotal();
		$free = $m->freeShipping();

		// знижки: за акціями, накопичувальна, купон — як у кошику; «Разом» — після знижок, без доставки
		$lines = array();
		$total = $m->money($subtotal);

		if ($count) {
			$summary = $m->cartSummary();

			if ($summary['discount'] || $summary['rows']) {
				$lines[] = array('title' => 'Товари (' . $summary['count'] . ')', 'text' => $summary['regular'], 'minus' => false);

				if ($summary['discount']) {
					$lines[] = array('title' => $summary['discount_title'], 'text' => $summary['discount'], 'minus' => true);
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
			'catalog'    => $m->links()['catalog'],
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
			$href = $links['catalog'];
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
			'button' => $verify['button']
		) + $this->masterLink(!empty($verify['href']) ? $verify['href'] : ($m->isMaster() && isset($tc['info']['masters']) ? $tc['info']['masters']['href'] : $links['verify']));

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

		// «Слідкуйте за нами»: кожне фото веде на свій пост або на сторінку, до якої його прив'язано
		$home['instagram'] = array();

		foreach ((array)$s['instagram'] as $photo) {
			$src = $this->imageUrl($photo['image']);
			$page = isset($tc['instagram'][$photo['page']]) ? $tc['instagram'][$photo['page']] : ($tc['instagram'] ? $tc['instagram'][0] : null);

			if ($src) {
				$home['instagram'][] = array('src' => $src, 'href' => $photo['href'] !== '' ? $photo['href'] : ($page ? $page['href'] : ''), 'tag' => $page ? $page['tag'] : '');
			}
		}

		$home['seo_title'] = $s['home_seo_title'];
		$home['seo_text'] = $this->tokens(html_entity_decode($s['home_seo_text'], ENT_QUOTES, 'UTF-8'));
		$home['h1'] = $this->config->get('config_name');

		$data['tc'] = $tc;
		$this->load->model('extension/tiarecolor/seo');
		$home['jsonld'] = $this->model_extension_tiarecolor_seo->organizationLd($this->common());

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

			// результати пошуку стоять від найдоречніших
			if ($this->registry->has('tc_search') && $this->registry->get('tc_search')['typed'] !== '') {
				$variants['p.sort_order-ASC'] = $list['sort_first'] = 'за релевантністю';
			}

			foreach ($variants as $value => $text) {
				list($s, $o) = explode('-', $value);
				$href = str_replace(array('sort=' . $price_key, 'order=ASC'), array('sort=' . $s, 'order=' . $o), $base);
				$list['sorts'][] = array('value' => $value, 'text' => $text, 'href' => $href, 'active' => $value == $current);
			}
		}

		$list['sort_text'] = isset($list['sort_first']) ? $list['sort_first'] : 'за популярністю';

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

		$fixed = $this->registry->has('tc_search') ? $this->registry->get('tc_search') : null;
		$list['typed'] = $fixed ? $fixed['typed'] : '';
		$list['fixed'] = $fixed && $fixed['fixed'] !== $fixed['typed'] ? $fixed['fixed'] : '';
		$list['help'] = array();

		// нічого не знайшли: розділи й сторінки, схожі на запит («доставка» → «Доставка і оплата»), і часті запити
		if ($list['typed'] !== '' && empty($data['products'])) {
			$this->load->model('extension/tiarecolor/search');

			foreach ($this->model_extension_tiarecolor_search->places($fixed['parts']) as $rows) {
				foreach ($rows as $row) {
					$list['help'][] = array('name' => $row['name'], 'href' => $row['href'], 'main' => true);
				}
			}

			foreach ($this->model_extension_tiarecolor_search->popular() as $row) {
				$list['help'][] = array('name' => $row['text'], 'href' => $row['href'], 'main' => false);
			}
		}
		// «Готові рішення» ведуть на пошук за тегом: заголовок — назва рішення, а не слово «Пошук»
		$tag = $this->route() == 'product/search' && $fixed && !empty($fixed['tag']) ? $fixed['tag'] : '';
		$list['tag_title'] = $tag !== '' ? $m->tagTitle($tag) : '';

		if ($tag !== '') {
			$list = $this->readyList($list, $tag, (int)$fixed['section'], $tc['categories']);
			// лише посилання: у сценарії фільтра запит лишається службовим — за ним рахуються лічильники
			$data['column_left'] = preg_replace_callback('/\shref="[^"]*"/', function ($match) { return $this->model_extension_tiarecolor_search->readyLinks($match[0]); }, isset($data['column_left']) ? $data['column_left'] : '');
		}

		if ($list['tag_title'] !== '' && !empty($data['breadcrumbs'])) {
			$data['breadcrumbs'][count($data['breadcrumbs']) - 1]['text'] = $list['tag_title'];
		}

		if (empty($list['ready'])) {
			$list['all_href'] = $tc['links']['catalog'];
			$list['all_total'] = $this->model_catalog_product->getTotalProducts(array());
		}

		$list['all_active'] = in_array($this->route(), array('extension/tiarecolor/products', 'extension/tiarecolor/products/index'));
		$list['masters_href'] = isset($tc['info']['masters']) ? $tc['info']['masters']['href'] : $tc['links']['register'];

		$data['tc'] = $tc;
		$data['list'] = $list;
	}

	/* «Готові рішення»: розділи з кількістю товарів саме цієї добірки й звичайні адреси (?tag=…) у сортуванні, сторінках і вибраних фільтрах */
	private function readyList($list, $tag, $section, $categories) {
		$m = $this->model_extension_tiarecolor_theme;
		$this->load->model('extension/tiarecolor/search');
		$search = $this->model_extension_tiarecolor_search;
		$found = $search->readySections($tag);
		$link = function ($category_id) use ($tag) { return $this->url->link('product/search', 'tag=' . urlencode($tag) . ($category_id ? '&rozdil=' . (int)$category_id : '')); };
		$total = function ($category_id) use ($m, $found) { return isset($found['sections'][$category_id]) ? $m->cardsIn($found['sections'][$category_id]) : 0; };

		$list['ready'] = true;
		$list['nav_active'] = $section > 0;
		$list['nav'] = array();
		$list['all_href'] = $link(0);
		$list['all_total'] = $m->cardsIn($found['all']);

		foreach ($categories as $category) {
			$category['total'] = $total($category['category_id']);

			if (!$category['total']) {
				continue;
			}

			$category['href'] = $link($category['category_id']);
			$category['active'] = $category['current'] = $category['category_id'] == $section;

			foreach ($category['children'] as $i => $child) {
				$child['total'] = $total($child['category_id']);
				$child['active'] = $child['category_id'] == $section;
				$child['href'] = $link($child['category_id']);
				$category['active'] = $category['active'] || $child['active'];
				$category['children'][$i] = $child;
			}

			$category['children'] = array_values(array_filter($category['children'], function ($child) { return $child['total'] > 0; }));
			$list['nav'][] = $category;
		}

		foreach ($list['sorts'] as $i => $sort) {
			$list['sorts'][$i]['href'] = $search->readyLinks($sort['href']);
		}

		foreach ($list['chips'] as $i => $chip) {
			$list['chips'][$i]['href'] = $search->readyLinks($chip['href']);
		}

		$list['chips_reset'] = $search->readyLinks($list['chips_reset']);

		foreach ($list['pager']['pages'] as $i => $page) {
			if (!empty($page['href'])) {
				$list['pager']['pages'][$i]['href'] = $search->readyLinks($page['href']);
			}
		}

		foreach (array('prev', 'next') as $key) {
			$list['pager'][$key] = $search->readyLinks($list['pager'][$key]);
		}

		return $list;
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
		$p['sku'] = $info['sku'] ? $info['sku'] : ($m->autoCode($info['model'], $info['name']) ? '' : $info['model']);
		$p['brand'] = $info['manufacturer'];
		$p['in_stock'] = (int)$info['quantity'] > 0;
		$p['stock'] = $p['in_stock'] ? 'В наявності' : $m->outOfStock($info['stock_status']);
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
			$p['rrp_auto'] = !($rrp > 0);   // своєї немає — роздрібна ціна, у відтінків вона може бути різна
			$p['rrp'] = $this->currency->format($this->tax->calculate($rrp > 0 ? $rrp : (float)$info['price'], $info['tax_class_id'], $this->config->get('config_tax')), $this->session->data['currency']);
		}
		$p['no_price'] = (float)$info['price'] <= 0;

		// ціну ще не внесено — рядка з ціною немає, замість «Купити» — «Уточнити ціну»
		if ($p['no_price']) {
			$data['price'] = $data['special'] = false;
		}

		$p['discount'] = ((float)$info['special'] > 0 && (float)$info['special'] < (float)$info['price']) ? (int)round((1 - $info['special'] / $info['price']) * 100) : 0;
		$p['volume_text'] = $m->volume($product_id);
		$p['volumes'] = array();

		foreach ($m->volumes($product_id) as $row) {
			$other = $row['active'] ? $info : $this->model_catalog_product->getProduct($row['product_id']);

			if ($other) {
				$p['volumes'][] = $row + array('stock' => (int)$other['quantity'] > 0);
			}
		}
		$p['shades'] = $this->shades($product_id);
		$p['max'] = $tc['stock_checkout'] ? 999 : max(1, min(999, (int)$info['quantity']));
		// ціна «від N шт.» — лише коли стільки є в наявності
		$p['wholesale'] = !empty($data['discounts']) && (int)$data['discounts'][0]['quantity'] <= $p['max'] ? $data['discounts'][0] : null;
		$p['free_shipping'] = $m->freeShipping() > 0 ? $m->money($m->freeShipping()) : '';
		$p['review_access'] = $this->reviewAccess($product_id);

		// ім'я у формі відгуку — до 25 символів: довге прізвище скорочуємо, щоб покупець не виправляв його сам
		if (!empty($data['customer_name'])) {
			$name = trim(str_replace("\xc2\xa0", ' ', html_entity_decode($data['customer_name'], ENT_QUOTES, 'UTF-8')));

			if (utf8_strlen($name) > 25) {
				$first = $this->customer->isLogged() ? html_entity_decode($this->customer->getFirstName(), ENT_QUOTES, 'UTF-8') : $name;
				$last = $this->customer->isLogged() ? utf8_substr(html_entity_decode($this->customer->getLastName(), ENT_QUOTES, 'UTF-8'), 0, 1) : '';
				$name = trim(utf8_substr($first, 0, 22) . ($last !== '' ? ' ' . $last . '.' : ''));
			}

			$data['customer_name'] = htmlspecialchars($name, ENT_QUOTES, 'UTF-8');
		}

		// характеристики → дві колонки; група «Вкладки товару» → окремі блоки (короткий опис під назвою, спосіб застосування, склад, інструкція)
		$specs = array(array('name' => 'Бренд', 'text' => $info['manufacturer']));

		if ($p['shades']) {
			$specs[] = array('name' => 'Відтінок', 'text' => $p['shades']['now']['name']);
		}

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

		// вкладки однакові в усіх товарів; чого не заповнено в цьому об'ємі — береться з іншого об'єму того самого товару
		$empty = array_keys(array_filter(array(
			'description' => trim(strip_tags(html_entity_decode($data['description'], ENT_QUOTES, 'UTF-8'), '<img><iframe><video>')) === '',
			'usage'       => $tabs['usage'] === '',
			'ingredients' => $tabs['ingredients'] === ''
		)));

		foreach ($empty && $p['volumes'] ? $m->volumeTexts($product_id, $empty) : array() as $key => $text) {
			if ($key == 'description') {
				$data['description'] = $text;
			} else {
				$tabs[$key] = $text;
			}
		}

		// у товару з відтінками артикул свій у кожного — він показується над назвою і міняється разом із вибором
		$units = $m->units($product_id);
		$shade_codes = count(array_filter($units, function ($unit) { return $unit['ean'] !== ''; })) > 0 && !isset($units[0]);

		if (!$shade_codes) {
			if ($p['sku'] !== '') {
				$specs[] = array('name' => 'Артикул', 'text' => $p['sku']);
			}
		}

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

		// опції: з картинками → вибір відтінку (дропдаун + плашки), без — «пігулки».
		// Фото відтінку (картинка значення опції) велике — показується в галереї, коли обирають цей відтінок
		$this->load->model('tool/image');
		require_once(DIR_SYSTEM . 'library/tiarecolor/units.php');
		$originals = array();

		foreach ($this->db->query("SELECT pov.product_option_value_id, pov.option_value_id, pov.price, pov.price_prefix, ov.image, ov.sort_order FROM " . DB_PREFIX . "product_option_value pov JOIN " . DB_PREFIX . "option_value ov ON (ov.option_value_id = pov.option_value_id) WHERE pov.product_id = '" . $product_id . "'")->rows as $row) {
			$unit = isset($units[(int)$row['option_value_id']]) ? $units[(int)$row['option_value_id']] : array('ean' => '', 'image' => '');
			// велике фото — цього товару в цьому відтінку (туба, пасмо); картинка значення опції — плашка кольору, а без фото відтінку — і велике фото
			$originals[(int)$row['product_option_value_id']] = array('image' => $unit['image'] !== '' ? $unit['image'] : $row['image'], 'swatch' => $row['image'], 'sort' => (int)$row['sort_order'], 'ean' => $unit['ean'], 'plus' => ($row['price_prefix'] == '-' ? -1 : 1) * (float)$row['price']);
		}

		$p['shade'] = null;
		$own = $p['shades'] ? $m->shadePhoto($product_id, $info['image']) : '';

		// головне фото — спільна коробка, а фото цього відтінку — мініатюрою; вибрали відтінок на сторінці іншого — одразу його фото
		if ($own !== '') {
			$p['shade'] = array('thumb' => $this->model_tool_image->resize($own, 132, 132), 'full' => $this->shadeImage($own), 'name' => $p['shades']['now']['name'], 'first' => true, 'active' => $this->fromShade($p['shades']['list']));
		}

		foreach ($data['options'] as &$option) {
			$with = 0;

			// відтінки — за номером: 1/0, 1/10, 2/0 … 10/0; без номера — за порядком в опції
			if (utf8_strpos(utf8_strtolower($option['name']), 'відтін') === 0) {
				$order = array();

				foreach (array_values($option['product_option_value']) as $i => $value) {
					$own = isset($originals[(int)$value['product_option_value_id']]) ? $originals[(int)$value['product_option_value_id']] : array('sort' => 0);
					$order[$i] = array(TiarecolorUnits::shadeOrder($value['name']), $own['sort'], (int)$value['option_value_id']);
				}

				$values = array_values($option['product_option_value']);
				asort($order);
				$option['product_option_value'] = array_map(function ($i) use ($values) { return $values[$i]; }, array_keys($order));
			}

			foreach ($option['product_option_value'] as &$value) {
				$own = isset($originals[(int)$value['product_option_value_id']]) ? $originals[(int)$value['product_option_value_id']] : array('image' => '', 'swatch' => '', 'ean' => '', 'plus' => 0);
				$value['full'] = '';
				$value['image'] = '';
				$value['photo'] = '';
				$value['ean'] = $own['ean'];

				if ($own['image'] !== '' && is_file(DIR_IMAGE . $own['image'])) {
					$with++;
					$tile = $own['swatch'] !== '' && $own['swatch'] !== $own['image'] && is_file(DIR_IMAGE . $own['swatch']);
					$value['image'] = $this->model_tool_image->resize($tile ? $own['swatch'] : $own['image'], 96, 96);
					$value['photo'] = $tile ? $this->model_tool_image->resize($own['image'], 132, 132) : $value['image'];
					$value['full'] = $this->shadeImage($own['image']);
				}

				// повна ціна з цим відтінком — її показує сторінка, коли відтінок обрано
				$value['total'] = $value['total_old'] = '';

				if ($m->showPrice() && !$p['no_price']) {
					$value['total'] = $m->money((float)$info['price'] + $own['plus'], $info['tax_class_id']);

					if ((float)$info['special'] > 0 && (float)$info['special'] < (float)$info['price']) {
						$value['total_old'] = $value['total'];
						$value['total'] = $m->money((float)$info['special'] + $own['plus'], $info['tax_class_id']);
					}
				}
			}

			unset($value);

			$option['with_images'] = $with > 0;
			$option['many'] = count($option['product_option_value']) > 12;   // довгий список — з пошуком за номером
			$option['count'] = count($option['product_option_value']) . ' ' . $m->plural(count($option['product_option_value']), 'відтінок', 'відтінки', 'відтінків');
			$option['is_shade'] = utf8_strpos(utf8_strtolower($option['name']), 'відтін') === 0;

			// кружечки під списком: коротку палітру видно всю, довгу — п'ять перших і «+N»
			$option['dots'] = $with ? array_keys($option['product_option_value']) : array();

			if ($option['many']) {
				$option['dots'] = array_slice(array_keys(array_filter($option['product_option_value'], function ($value) { return $value['full'] !== ''; })), 0, 5);
			}

			$option['more'] = $option['dots'] ? count($option['product_option_value']) - count($option['dots']) : 0;

			foreach ($option['product_option_value'] as $i => &$value) {
				if ($option['with_images'] && $value['image'] === '') {
					$value['image'] = $this->model_tool_image->resize($m->noPhoto(), 96, 96);
				}

				if ($value['full'] !== '' && !$p['shade']) {
					$p['shade'] = array('thumb' => $value['photo'], 'full' => $value['full'], 'name' => $value['name'], 'first' => !$i, 'active' => false);
				}

				if (!$i && $option['is_shade']) {
					if ($value['ean'] !== '') {
						$p['sku'] = $value['ean'];
					}

					// ціна на сторінці — одразу для обраного (першого) відтінку
					if ($value['total'] !== '') {
						$data['price'] = $value['total_old'] !== '' ? $value['total_old'] : $value['total'];
						$data['special'] = $value['total_old'] !== '' ? $value['total'] : false;

						if (!empty($p['rrp_auto'])) {
							$p['rrp'] = $data['price'];
						}
					}
				}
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

		// фото ще немає — заглушка магазину; якщо є фото першого відтінку — воно
		if (empty($data['popup']) && $p['shade'] && $p['shade']['first']) {
			$data['thumb'] = '';
			$data['popup'] = $p['shade']['full'];
		} elseif (empty($data['popup'])) {
			$p['no_photo'] = true;
			$data['thumb'] = $this->model_tool_image->resize($m->noPhoto(), 132, 132);
			$data['popup'] = $this->model_tool_image->resize($m->noPhoto(), 520, 520);
		}

		$p['related'] = $m->cards($related);
		$p['viewed'] = $m->cards($m->viewedIds($product_id, 10));
		$m->addViewed($product_id);

		$p['has_desc'] = trim(strip_tags(html_entity_decode($data['description'], ENT_QUOTES, 'UTF-8'), '<img><iframe><video>')) !== '';
		$p['review_buyers'] = (bool)$m->get('reviews_buyers');
		$p['masters_only'] = $m->get('referral_for') != 'all';
		$p['referral'] = $m->pct($m->get('referral_commission'));

		// рядок про знижку під кнопкою: своя — тому, хто увійшов, найбільша — гостю
		$level = $m->level();
		$p['level_text'] = '';

		if ($level && $level['active'] && $level['percent'] > 0) {
			$p['level_text'] = 'Ваша персональна знижка ' . $m->pct($level['percent']) . "\xc2\xa0% діє в кошику";
		} elseif ($m->get('discount_status')) {
			$max = 0;

			foreach ((array)$m->get($p['is_master'] ? 'discount_master' : 'discount_retail', array()) as $row) {
				$max = max($max, (float)$row[1]);
			}

			$p['level_text'] = $max > 0 ? 'Накопичувальна знижка до ' . $m->pct($max) . "\xc2\xa0% на наступні замовлення" : '';
		}

		$p['loyalty_href'] = isset($tc['info']['loyalty']) ? $tc['info']['loyalty']['href'] : '';
		$p['delivery_href'] = isset($tc['info']['delivery']) ? $tc['info']['delivery']['href'] : '';
		$p['returns_href'] = isset($tc['info']['returns']) ? $tc['info']['returns']['href'] : '';

		$this->load->model('extension/tiarecolor/seo');
		$p['jsonld'] = $this->model_extension_tiarecolor_seo->productLd($info, $data, $p['sku'], $p['rating_value']);

		$data['tc'] = $tc;
		$data['p'] = $p;
	}

	/* Відтінки, кожен — окремий товар: список і кружечки на сторінці товару ведуть на сторінку відтінку. Товар без відтінку — null */
	private function shades($product_id) {
		$m = $this->model_extension_tiarecolor_theme;
		$list = $m->shades($product_id);
		$now = 0;
		$photos = array();   // відтінки з фото й поточний — з них кружечки

		if (!$list) {
			return null;
		}

		$this->load->model('tool/image');

		foreach ($list as $i => &$shade) {
			$image = '';

			foreach (array($shade['tile'], $shade['photo']) as $file) {
				if ($image === '' && (string)$file !== '' && is_file(DIR_IMAGE . $file)) {
					$image = $this->model_tool_image->resize($file, 96, 96);
				}
			}

			$now = $shade['active'] ? $i : $now;

			if ($image !== '' || $shade['active']) {
				$photos[] = $i;
			}

			$shade['image'] = $image;
			$shade['total'] = $m->showPrice() && $shade['price'] > 0 ? $m->money($shade['special'] > 0 && $shade['special'] < $shade['price'] ? $shade['special'] : $shade['price'], $shade['tax_class_id']) : '';
		}

		unset($shade);

		$with = count(array_filter(array_column($list, 'image'), 'strlen')) > 0;
		$many = count($list) > 12;   // довга палітра — з пошуком за номером, а кружечків п'ять: поточний і сусідні
		$dots = $with ? array_keys($list) : array();

		if ($with && $many) {
			$dots = array_slice($photos, max(0, min(array_search($now, $photos) - 2, count($photos) - 5)), 5);
		}

		foreach ($list as &$shade) {
			if ($with && $shade['image'] === '') {
				$shade['image'] = $this->model_tool_image->resize($m->noPhoto(), 96, 96);
			}
		}

		unset($shade);

		return array(
			'list'   => $list,
			'now'    => $list[$now],
			'images' => $with,
			'many'   => $many,
			'count'  => count($list) . ' ' . $m->plural(count($list), 'відтінок', 'відтінки', 'відтінків'),
			'dots'   => array_map(function ($i) use ($list) { return $list[$i]; }, $dots),
			'more'   => $dots ? count($list) - count($dots) : 0
		);
	}

	/* Чи відкрили сторінку кліком по відтінку на сторінці іншого відтінку цього ж товару */
	private function fromShade($list) {
		$place = function ($url) {
			$url = parse_url(html_entity_decode((string)$url, ENT_QUOTES, 'UTF-8'));
			parse_str(isset($url['query']) ? $url['query'] : '', $query);

			return (isset($url['path']) ? rtrim($url['path'], '/') : '') . (isset($query['product_id']) ? '?' . (int)$query['product_id'] : '');
		};
		$from = $place(isset($this->request->server['HTTP_REFERER']) ? $this->request->server['HTTP_REFERER'] : '');

		foreach ($list as $shade) {
			if (!$shade['active'] && $from !== '' && $place($shade['href']) === $from) {
				return true;
			}
		}

		return false;
	}

	/* controller/checkout/cart/add/before — товар без ціни або понад залишок у кошик не додається */
	public function cartadd(&$route, &$args) {
		$post = $this->request->post;
		$product_id = isset($post['product_id']) ? (int)$post['product_id'] : 0;

		if (!$product_id) {
			return null;
		}

		$row = $this->db->query("SELECT minimum FROM " . DB_PREFIX . "product WHERE product_id = '" . $product_id . "' AND status = '1'")->row;

		if (!$row) {
			return null;   // такого товару немає — відповість OpenCart
		}

		$values = array();

		foreach (isset($post['option']) && is_array($post['option']) ? $post['option'] : array() as $value) {
			foreach ((array)$value as $id) {
				$values[] = is_scalar($id) ? (int)$id : 0;
			}
		}

		$this->load->model('extension/tiarecolor/stock');
		$quantity = max(1, (int)$row['minimum'], isset($post['quantity']) && is_scalar($post['quantity']) ? (int)$post['quantity'] : 1);
		$error = $this->model_extension_tiarecolor_stock->refuse($product_id, $quantity, $values);

		if ($error === '') {
			return null;
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode(array('error' => array('warning' => $error)), JSON_UNESCAPED_UNICODE));

		return true;
	}

	/* Фото відтінку для галереї: до 1200×1200, маленькі оригінали не розтягуємо */
	private function shadeImage($path) {
		$size = @getimagesize(DIR_IMAGE . $path);
		$side = $size ? max($size[0], $size[1]) : 0;

		return $side > 1200 || !$side ? $this->model_tool_image->resize($path, 1200, 1200) : $this->imageUrl($path);
	}

	/**
	 * Хто може залишити відгук: ok — можна; login — треба увійти; buy — увійшов, але цього товару ще не купував.
	 * «Купив» — є оплачене замовлення з цим товаром (або з іншим об'ємом того самого товару). Правило вимикається в налаштуваннях теми.
	 */
	private function reviewAccess($product_id) {
		$this->load->model('extension/tiarecolor/theme');
		$m = $this->model_extension_tiarecolor_theme;

		if (!$this->customer->isLogged()) {
			return $m->get('reviews_buyers') || !$this->config->get('config_review_guest') ? 'login' : 'ok';
		}

		if (!$m->get('reviews_buyers')) {
			return 'ok';
		}

		$ids = array((int)$product_id);

		foreach ($m->volumes($product_id) as $row) {
			$ids[] = (int)$row['product_id'];
		}

		$bought = $this->db->query("SELECT op.order_product_id FROM " . DB_PREFIX . "order_product op JOIN `" . DB_PREFIX . "order` o ON (o.order_id = op.order_id) WHERE o.customer_id = '" . (int)$this->customer->getId() . "' AND op.product_id IN (" . implode(',', array_unique($ids)) . ") AND o.order_status_id IN (" . implode(',', $m->paidStatuses()) . ") LIMIT 1")->num_rows;

		return $bought ? 'ok' : 'buy';
	}

	/* controller/product/product/write/before — та сама перевірка на сервері: форму можна надіслати й без сторінки */
	public function reviewwrite(&$route, &$args) {
		$product_id = isset($this->request->get['product_id']) ? (int)$this->request->get['product_id'] : 0;
		$access = $this->reviewAccess($product_id);
		$error = '';

		if ($access == 'login') {
			$error = 'Щоб залишити відгук, увійдіть або зареєструйтесь.';
		} elseif ($access == 'buy') {
			$error = 'Відгук можуть залишити покупці, які придбали цей товар у нашому магазині.';
		} else {
			$this->load->model('extension/tiarecolor/guard');

			if (!$this->model_extension_tiarecolor_guard->allow('review')) {
				$error = 'Забагато спроб. Спробуйте трохи пізніше.';
			}
		}

		if ($error === '') {
			// лист адміну про новий відгук іде просто з моделі: якщо пошта не працює, відгук уже збережено — покупець не має бачити помилку
			$display = $this->config->get('config_error_display');
			$this->config->set('config_error_display', 0);

			try {
				$action = new Action('product/product/write');
				$action->execute($this->registry);
			} catch (\Throwable $e) {
				$this->log->write('Tiarecolor review: ' . $e->getMessage());

				$saved = $this->db->query("SELECT review_id FROM " . DB_PREFIX . "review WHERE product_id = '" . $product_id . "' AND customer_id = '" . (int)$this->customer->getId() . "' AND date_added >= DATE_SUB(NOW(), INTERVAL 1 MINUTE)")->num_rows;

				$this->load->language('product/product');
				$this->response->addHeader('Content-Type: application/json');
				$this->response->setOutput(json_encode($saved ? array('success' => $this->language->get('text_success')) : array('error' => 'Не вдалося зберегти відгук. Спробуйте ще раз.')));
			}

			$this->config->set('config_error_display', $display);

			return true;
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode(array('error' => $error)));

		return true;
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

	/** У текстах сторінок: {сума} і {сума_майстрам} — пороги безкоштовної доставки, {кешбек} — відсоток реферальної програми, {знижка} — найбільша накопичувальна */
	private function tokens($value) {
		if (is_array($value)) {
			return array_map(function ($item) { return $this->tokens($item); }, $value);
		}

		if (!is_string($value) || strpos($value, '{') === false) {
			return $value;
		}

		$this->load->model('extension/tiarecolor/theme');
		$tokens = $this->model_extension_tiarecolor_theme->textTokens();

		// мінімальної суми для цін майстра немає — речення про неї не показується
		if ($tokens['{мінімум_майстра}'] === '') {
			$value = preg_replace('/\s*[^.!?>;]*\{мінімум_майстра\}[^.!?<&]*[.!?]?/u', '', $value);
		}

		// e-mail магазину ще не вказано — рядок із ним (оферта, політика) не показується
		if ($tokens['{email}'] === '') {
			$value = preg_replace('~[ \t]*<(li|p)\b[^>]*>(?:(?!</?\1\b).)*\{email\}(?:(?!</?\1\b).)*</\1>\s*~su', '', $value);
		}

		return strtr($value, $tokens);
	}

	/* Кнопка верифікації: гостю — одразу реєстрація з обраним «Майстер / салон» (далі сайт сам відкриє заявку), покупцю — заявка з документами */
	private function masterLink($href) {
		$links = $this->common()['links'];
		$path = function ($url) { return trim(preg_replace('#^https?://#i', '', html_entity_decode((string)$url, ENT_QUOTES, 'UTF-8')), '/'); };
		$guest = !$this->customer->isLogged() && $path($href) === $path($links['verify']);

		return array('href' => $guest ? $links['register_master'] : $href, 'auth' => $guest ? 'register-master' : '');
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
		$p = $this->tokens(TiarecolorPages::prepare($fields, $saved !== null ? $saved : TiarecolorPages::defaults($key), $base, $image));
		$x = array('tc' => $this->common());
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

		if ($key == 'masters') {
			$x['join'] = $this->masterLink($p['href']);
			$x['cta'] = $this->masterLink($p['cta_href']);
		}

		if ($key == 'loyalty') {
			// рівні накопичувальної знижки — ті самі, що діють у кошику (налаштування теми → «Бонуси й майстри»): окремо покупці й майстри
			$x['tables'] = array();

			if ($m->get('discount_status')) {
				foreach (array('discount_retail' => 'Для покупців', 'discount_master' => 'Для майстрів') as $name => $title) {
					$rows = TiarecolorSettings::levelRows($m->get($name, array()));
					$levels = array();

					foreach ($rows as $i => $level) {
						$from = number_format((float)$level[0], 0, '', "\xc2\xa0");
						$levels[] = array(
							'name'    => $m->levelName($i + 1, $level[2]),
							'range'   => isset($rows[$i + 1]) ? 'від ' . $from . ' до ' . TiarecolorSettings::sum($rows[$i + 1][0] - 1, 'грн') : 'від ' . TiarecolorSettings::sum($level[0], 'грн'),
							'percent' => $m->pct($level[1])
						);
					}

					if ($levels) {
						$x['tables'][] = array('title' => $title, 'levels' => $levels);
					}
				}
			}

			$x['masters_only'] = $m->get('referral_for') != 'all';
			$x['referrals'] = $this->url->link('extension/tiarecolor/account/referrals', '', true);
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
		$summary['coupon'] = implode(', ', array_filter(array(isset($this->session->data['coupon']) ? $this->session->data['coupon'] : '', isset($this->session->data['voucher']) ? $this->session->data['voucher'] : '')));
		$summary['coupon_enabled'] = $this->config->get('total_coupon_status') || $this->config->get('total_voucher_status');
		$summary['checkout'] = $this->url->link('extension/tiarecolor/checkout', '', true);
		$summary['catalog'] = $tc['links']['catalog'];
		$summary['loyalty'] = isset($tc['info']['loyalty']) ? $tc['info']['loyalty']['href'] : '';
		$summary['note'] = $this->levelNote();
		$this->load->model('extension/tiarecolor/stock');
		$summary['no_price'] = $this->model_extension_tiarecolor_stock->cartPriceless();
		$summary['no_stock'] = !$this->cart->hasStock() && !$this->config->get('config_stock_checkout');
		$summary['blocked'] = $summary['no_stock'] || $summary['no_price'];

		// «Повторити замовлення»: частини товарів уже немає в продажу
		$summary['reorder_note'] = isset($this->session->data['tc_reorder_note']) ? $this->session->data['tc_reorder_note'] : '';
		unset($this->session->data['tc_reorder_note']);

		$data['tc'] = $tc;
		$data['tc_cart'] = $summary;
	}

	/* view/extension/tiarecolor/checkout/before — оформлення */
	public function checkoutpage(&$route, &$data) {
		$data['tc'] = $this->common();
		$data['note'] = $this->levelNote();
		$data['loyalty'] = isset($data['tc']['info']['loyalty']) ? $data['tc']['info']['loyalty']['href'] : '';
	}

	/* view/common/success/before — «Дякуємо за замовлення», «Акаунт створено» тощо */
	public function success(&$route, &$data) {
		$tc = $this->common();
		$current = $this->route();

		$data['tc'] = $tc;
		$data['tc_success'] = array(
			'order'   => $current == 'checkout/success',
			'account' => strpos($current, 'account/') === 0,
			'catalog' => $tc['links']['catalog'],
			'orders'  => $this->customer->isLogged() ? $tc['links']['order'] : '',
			'pay'     => '',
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

			$order = $order_id ? $this->db->query("SELECT payment_code, total FROM `" . DB_PREFIX . "order` WHERE order_id = '" . $order_id . "'")->row : array();
			$code = $order ? $order['payment_code'] : '';

			if ($code == 'bank_transfer') {
				$bank = trim((string)$this->config->get('payment_bank_transfer_bank' . $this->config->get('config_language_id')));
				$text[] = '<p>Ви обрали оплату за реквізитами ФОП. Сума до сплати — <b>' . $this->currency->format($order['total'], $this->session->data['currency']) . '</b>, призначення платежу: «Оплата замовлення №' . $order_id . '».</p>';
				$text[] = '<div class="success__bank">' . nl2br($bank) . '</div>';
				$text[] = '<p>Замовлення відправимо після надходження оплати. Реквізити також надіслали на вашу пошту.</p>';
			} elseif ($code == 'free_checkout' && (float)$order['total'] < 0.01) {
				$text[] = '<p>Замовлення повністю оплачено бонусами tiare bonus. Ми зв’яжемося з вами найближчим часом, щоб підтвердити відправлення.</p>';
			} elseif ($code == 'tiarecolor_card') {
				$pay = $this->payState($order_id);
				$text[] = $pay['text'];
				$data['tc_success']['pay'] = $pay['link'];
				$data['tc_success']['sync'] = $pay['sync'];
				$data['tc_success']['wait'] = $pay['wait'];

				if ($pay['title']) {
					$data['heading_title'] = $pay['title'];
				}
			} else {
				$text[] = '<p>Ми зв’яжемося з вами найближчим часом, щоб підтвердити замовлення.</p>';
			}

			if ($this->customer->isLogged()) {
				$text[] = '<p>Статус і історія замовлень — в <a href="' . $tc['links']['order'] . '">особистому кабінеті</a>.</p>';
			}

			$text[] = '<p>Якщо виникли питання — <a href="' . $contact . '">напишіть нам</a>. Дякуємо за покупку!</p>';

			$data['tc_success']['text'] = implode('', $text);
		}
	}

	/* Сповіщення сервісу про оплату могло не дійти, а покупець — закрити вкладку. Раз на дві хвилини, вже після того як відвідувач отримав свою сторінку,
	   перепитуємо сервіс про незавершені оплати. Де PHP так не вміє, їх перевіряє адмінка, коли менеджер відкриває замовлення */
	private function payCheck() {
		$finish = function_exists('fastcgi_finish_request') ? 'fastcgi_finish_request' : (function_exists('litespeed_finish_request') ? 'litespeed_finish_request' : '');
		$file = DIR_CACHE . 'tcpay.pending';

		if ($finish === '' || !$this->config->get('payment_tiarecolor_card_service') || (is_file($file) && filemtime($file) > time() - 120)) {
			return;
		}

		@touch($file);
		$this->load->model('extension/payment/tiarecolor_card');
		$m = $this->model_extension_payment_tiarecolor_card;
		$log = $this->log;

		if ($m->online()) {
			register_shutdown_function(function () use ($m, $log, $finish) {
				$finish();
				@set_time_limit(90);

				try {
					$m->pending();
				} catch (\Throwable $error) {
					$log->write('Tiarecolor, перевірка оплат: ' . $error->getMessage());
				}
			});
		}
	}

	/** model/checkout/order/addOrderHistory/after — замовлення змінилося: за рахунком зі старою сумою чи за скасоване замовлення вже не заплатять */
	public function payclose(&$route, &$args, &$output = null) {
		if (empty($args[0]) || !$this->config->get('payment_tiarecolor_card_service')) {
			return;
		}

		$this->load->model('extension/payment/tiarecolor_card');

		try {
			$this->model_extension_payment_tiarecolor_card->close((int)$args[0]);
		} catch (\Throwable $error) {
			$this->log->write('Tiarecolor, закриття рахунку: ' . $error->getMessage());
		}
	}

	/* Онлайн-оплата на сторінці «Дякуємо»: оплачено, обробляється, ще не оплачено (з кнопкою) або посилання надішле менеджер */
	private function payState($order_id) {
		$this->load->model('extension/payment/tiarecolor_card');

		$m = $this->model_extension_payment_tiarecolor_card;
		$out = array('title' => '', 'text' => '', 'link' => '', 'sync' => '', 'wait' => false);
		$problem = isset($this->session->data['tc_pay_error']) ? $this->session->data['tc_pay_error'] : '';
		unset($this->session->data['tc_pay_error']);

		$last = $order_id ? $m->last($order_id) : array();
		$status = $last ? $last['status'] : '';

		$this->load->model('extension/tiarecolor/account');
		$order = $order_id ? $m->order($order_id) : array();
		$kind = !$order || $m->payable($order['order_status_id']) ? 'accepted' : $this->model_extension_tiarecolor_account->statusKind($order['order_status_id']);
		$where = $m->pay()->service() == 'mono' ? 'monobank' : 'LiqPay';

		if ($status == 'paid') {
			// поки покупець платив, менеджер міг скасувати замовлення
			if ($kind == 'cancelled') {
				$next = 'Замовлення раніше було скасовано, тож менеджер зв’яжеться з вами: відновимо його або повернемо гроші.';
			} elseif ($kind == 'accepted' && $order && (int)$last['paid'] < $order['amount']) {
				// суму збільшили, коли сторінку оплати вже було відкрито
				$next = 'Сума замовлення змінилася й тепер становить ' . $this->currency->format($order['amount'] / 100, 'UAH', 1) . '. Менеджер зв’яжеться з вами щодо різниці.';
			} elseif ($m->onlyVouchers($order_id)) {
				$next = 'Код сертифіката надіслали на e-mail отримувача.';
			} else {
				$next = 'Збираємо замовлення, а номер накладної Нової пошти надішлемо на e-mail.';
			}

			$out['title'] = 'Оплату отримано, дякуємо!';
			$out['text'] = '<p>Ваша оплата на суму <b>' . $this->currency->format($last['paid'] / 100, 'UAH', 1) . '</b> надійшла. ' . $next . '</p>' . ((int)$last['test'] ? '<p>Це тестова оплата: гроші не списано.</p>' : '');
		} elseif ($status == 'refunded') {
			$out['text'] = '<p>Гроші за це замовлення повернуто на картку, з якої була оплата.</p>';
		} elseif ($kind == 'cancelled') {
			$out['title'] = 'Замовлення скасовано';
			$out['text'] = '<p>Оплачувати його не потрібно. Якщо скасування помилкове, напишіть нам: ми відновимо замовлення.</p>';
		} elseif ($kind != 'accepted') {
			$out['title'] = 'Замовлення вже оплачено';
			$out['text'] = '<p>Дякуємо! Більше платити не потрібно.</p>';
		} elseif ($status == 'wait') {
			$out['title'] = 'Замовлення прийнято';
			$out['link'] = $m->payLink($order_id);
			$out['sync'] = $m->link('sync', $order_id);
			$out['wait'] = true;

			if ($m->taken($last)) {
				$out['text'] = '<p>Гроші з картки вже списано, але платіж ще перевіряють. Платити ще раз не потрібно: щойно перевірка закінчиться, надішлемо підтвердження на e-mail.</p>';
				$out['sync'] = '';
			} elseif ($out['link']) {
				// 10 хвилин без відповіді банку: дозволяємо заплатити ще раз
				$out['text'] = '<p>Банк досі не підтвердив платіж. Якщо гроші вже списано, дочекайтеся листа від нас: повторна оплата не потрібна. Якщо ні, оплатіть ще раз.</p>';
			} else {
				$out['text'] = '<p>Платіж обробляється банком, зазвичай це до хвилини. Сторінка оновиться сама, а підтвердження надійде на e-mail.</p>';
			}
		} elseif ($order_id && $out['link'] = $m->payLink($order_id)) {
			$out['title'] = 'Замовлення прийнято, залишилось оплатити';
			$reason = $problem;

			if ($reason === '' && $last && $last['state'] == 'not_created') {
				$reason = ModelExtensionPaymentTiarecolorCard::NOT_OPENED;
			} elseif ($reason === '' && $status == 'failed' && $last['state'] != 'closed') {
				$reason = 'Оплата не пройшла' . ($last['error'] !== '' ? ': ' . rtrim(mb_strtolower(mb_substr($last['error'], 0, 1)) . mb_substr($last['error'], 1), '. ') : '') . '. Спробуйте ще раз або іншою карткою.';
			}

			$out['text'] = ($reason !== '' ? '<p class="success__warn" role="alert">' . htmlspecialchars($reason, ENT_QUOTES, 'UTF-8') . '</p>' : '') . '<p>Оплатити можна карткою, через Apple Pay або Google Pay на захищеній сторінці ' . $where . '. Посилання для оплати також є в листі про замовлення' . ($this->customer->isLogged() ? ' й у вашому кабінеті' : '') . '.</p>' . ($m->onlyVouchers($order_id) ? '<p>Код сертифіката надішлемо одразу після оплати.</p>' : '<p>Замовлення відправимо після оплати.</p>');
			$out['sync'] = $status == 'new' ? $m->link('sync', $order_id) : '';
		} else {
			$out['text'] = '<p>Ми зв’яжемося з вами найближчим часом, щоб підтвердити замовлення. Після підтвердження менеджер надішле посилання для оплати карткою, Apple Pay або Google Pay.</p>';
		}

		return $out;
	}

	/**
	 * model/checkout/order/addOrderHistory/after — реферальний кешбек «tiare bonus» (партнерська програма OpenCart, поле commission замовлення).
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

		// сповіщення від сервісу оплати й повернення покупця на сайт можуть прийти одночасно: друге чекає, поки перше порахує
		$lock = "'" . md5('tcref-' . DB_DATABASE . '-' . $order_id) . "'";
		$this->db->query("SELECT GET_LOCK(" . $lock . ", 10)");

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

		$this->db->query("SELECT RELEASE_LOCK(" . $lock . ")");
	}

	/**
	 * model/checkout/order/addOrderHistory/before (йде першою: листи й оплата бачать уже правильну суму).
	 * Замовлення оформлюється або менеджер відновлює скасоване — і OpenCart знімає бонуси з балансу, не дивлячись, чи вони там ще є.
	 * Якщо їх уже витрачено на інше замовлення, списуємо лише те, що лишилось, а різниця повертається в суму до сплати.
	 */
	public function bonuscheck(&$route, &$args) {
		$order_id = isset($args[0]) ? (int)$args[0] : 0;
		$status_id = isset($args[1]) ? (int)$args[1] : 0;

		if (!$order_id || !$status_id) {
			return;
		}

		$row = $this->db->query("SELECT order_status_id FROM `" . DB_PREFIX . "order` WHERE order_id = '" . $order_id . "'")->row;

		// «Підтвердити» натиснуто двічі або у двох вкладках: другий запит чекає, поки перший оформить замовлення, — товари й бонуси спишуться один раз
		if ($row && !(int)$row['order_status_id'] && !(int)$this->db->query("SELECT GET_LOCK('" . md5('tcorder-' . DB_DATABASE . '-' . $order_id) . "', 20) AS ok")->row['ok']) {
			return true;   // перший запит досі працює із замовленням — удруге його не оформлюємо
		}

		$used = array_map('intval', array_merge((array)$this->config->get('config_processing_status'), (array)$this->config->get('config_complete_status')));
		$order = $this->db->query("SELECT o.customer_id, o.order_status_id, o.payment_code, ot.value, (o.order_status_id = '0' AND o.date_modified > DATE_SUB(NOW(), INTERVAL 15 MINUTE)) AS new FROM `" . DB_PREFIX . "order` o JOIN " . DB_PREFIX . "order_total ot ON (ot.order_id = o.order_id AND ot.code = 'credit') WHERE o.order_id = '" . $order_id . "' AND o.customer_id > '0'")->row;

		// бонуси саме зараз не зніматимуться
		if (!$order || !in_array($status_id, $used) || in_array((int)$order['order_status_id'], $used)) {
			return;
		}

		$this->load->model('extension/tiarecolor/theme');

		// до кінця запиту: поки з балансу знімають бонуси за це замовлення, інше замовлення цього покупця чекає
		$this->db->query("SELECT GET_LOCK('" . md5('tcbonus-' . DB_DATABASE . '-' . (int)$order['customer_id']) . "', 20)");

		$free = $this->model_extension_tiarecolor_theme->bonusAvailable((int)$order['customer_id'], $order_id, (bool)$order['new']);
		$value = -(float)$order['value'];

		if ($value < $free + 0.01) {
			return;
		}

		$left = floor(max(0, $free));
		$extra = round($value - $left, 2);

		$this->db->query("UPDATE " . DB_PREFIX . "order_total SET value = value + '" . $extra . "' WHERE order_id = '" . $order_id . "' AND code IN ('credit', 'total')");
		$this->db->query("DELETE FROM " . DB_PREFIX . "order_total WHERE order_id = '" . $order_id . "' AND code = 'credit' AND value > '-0.01'");
		$this->db->query("UPDATE `" . DB_PREFIX . "order` SET total = total + '" . $extra . "' WHERE order_id = '" . $order_id . "'");

		// «усе оплачено бонусами» — вже ні: решту можна оплатити карткою або за реквізитами
		if ($order['payment_code'] == 'free_checkout') {
			foreach (array('tiarecolor_card' => 'Оплата карткою онлайн', 'bank_transfer' => 'За реквізитами ФОП') as $code => $name) {
				if ($this->config->get('payment_' . $code . '_status')) {
					$this->db->query("UPDATE `" . DB_PREFIX . "order` SET payment_code = '" . $code . "', payment_method = '" . $this->db->escape($name) . "' WHERE order_id = '" . $order_id . "'");
					break;
				}
			}
		}

		// за замовлення є що доплатити, тож оплаченим воно поки не стає — і нове, і відновлене менеджером
		$this->load->model('extension/tiarecolor/account');
		$paid = $this->model_extension_tiarecolor_account->statusKind($status_id) != 'accepted';

		if ($paid) {
			$args[1] = (int)$this->config->get('config_order_status_id');
		}

		// для менеджера — в історії замовлення, без листа покупцю
		$this->db->query("INSERT INTO `" . DB_PREFIX . "order_history` SET order_id = '" . $order_id . "', order_status_id = '" . (int)$args[1] . "', notify = '0', comment = '" . $this->db->escape('Бонуси покупця вже використано в іншому замовленні: з балансу списано ' . $this->model_extension_tiarecolor_theme->bonusText($left) . ' замість ' . $this->model_extension_tiarecolor_theme->bonusText($value) . ', до сплати додано ' . $this->model_extension_tiarecolor_theme->bonusText($extra) . ' грн.' . ($paid ? ' Замовлення чекає на доплату: коли гроші надійдуть, поставте статус вручну.' : '')) . "', date_added = NOW()");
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

		$name = $level['name'] !== '' ? '«' . $m->levelName($level['level'], $level['name']) . '»' : 'Рівень ' . $level['level'] . ' з ' . $level['count'];

		if ($level['level'] && $level['next_from']) {
			$text = $name . ' — ' . $scope . '. До знижки ' . $m->pct($level['next_percent']) . $nb . '% залишилось покупок на ' . $this->grn($level['left']) . '.';
		} elseif ($level['level']) {
			$text = $name . ' — максимальна знижка, ' . $scope . '.';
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
				'name'    => $row[2] !== '' ? $m->levelName($i + 1, $row[2]) : '',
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

	/**
	 * Рядок про знижку в кошику й оформленні: «Ваша персональна знижка — 1 %. Ще 250 грн — і ваша знижка зросте до 2 %».
	 * «Ще» — з урахуванням товарів, які зараз у кошику.
	 */
	private function levelNote() {
		$m = $this->model_extension_tiarecolor_theme;
		$level = $m->level();
		$nb = "\xc2\xa0";

		if ($level && $level['active'] && $level['count']) {
			$text = $level['percent'] > 0 ? 'Ваша персональна знижка — <b>' . $m->pct($level['percent']) . $nb . '%</b>.' : '';

			if ($level['next_from']) {
				$left = $level['left'] - $m->cartSummary()['goods_value'];
				$next = '<b>' . $m->pct($level['next_percent']) . $nb . '%</b>';

				if ($left > 0.004) {
					$text .= ($text ? ' Ще ' : 'Ще ') . $this->grn($left) . ' — і ' . ($text ? 'ваша знижка зросте до ' : 'ви отримаєте персональну знижку ') . $next . '.';
				} else {
					$text .= ($text ? ' ' : '') . 'Після оплати цього замовлення ваша знижка ' . ($level['percent'] > 0 ? 'зросте до ' : 'становитиме ') . $next . '.';
				}
			}

			return $text;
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

		return '';
	}

	/* controller/checkout/success/before — номер замовлення, поки OpenCart не очистив сесію */
	public function successbefore(&$route, &$args) {
		if (!empty($this->session->data['order_id'])) {
			$this->session->data['tc_last_order'] = (int)$this->session->data['order_id'];
			unset($this->session->data['tc_bonus']);   // галочка «Використати бонуси» — лише для цього замовлення
		}
	}

	/* controller/checkout/checkout/before — стандартне оформлення → одна сторінка теми */
	public function checkoutredirect(&$route, &$args) {
		$this->response->redirect($this->url->link('extension/tiarecolor/checkout', '', true));
	}

	/* language/…/after — назви способів оплати й бонусів, описки мовного пакета */
	public function langfix(&$route, &$key, &$output) {
		$texts = array(
			'extension/payment/bank_transfer' => array(
				'text_title'       => 'За реквізитами ФОП',
				'text_instruction' => 'Оплата за реквізитами ФОП',
				'text_description' => 'Перекажіть суму замовлення за реквізитами ФОП.',
				'text_payment'     => 'Замовлення відправимо після надходження оплати.'
			),
			'extension/payment/free_checkout' => array('text_title' => 'Без доплати: сума замовлення 0 ₴'),
			'extension/total/credit' => array('text_credit' => 'Оплата tiare bonus', 'text_order_id' => 'Оплата замовлення №%s'),
			'extension/total/coupon' => array(
				'entry_coupon' => 'Введіть код купона для отримання знижки',
				'error_coupon' => 'Купон недійсний: термін його дії закінчився, досягнуто межу використань або код введено з помилкою.',
				'error_empty'  => 'Введіть промокод.'
			),
			'product/product' => array('error_text' => 'Текст відгуку має містити від 25 до 1000 символів.'),
			'product/manufacturer' => array('heading_title' => 'Бренди', 'text_brand' => 'Бренди'),
			'account/return' => array('heading_title' => 'Заявка на повернення', 'text_account' => 'Кабінет'),
			'account/login' => array('heading_title' => 'Вхід до кабінету', 'text_account' => 'Особистий кабінет', 'text_login' => 'Вхід'),
			'account/register' => array('text_account' => 'Особистий кабінет'),
			'account/reset' => array('heading_title' => 'Новий пароль', 'error_password' => 'Пароль — від 8 до 40 символів.'),
			'account/order' => array('heading_title' => 'Мої замовлення'),
			'account/wishlist' => array('heading_title' => 'Обране'),
			'account/edit' => array('heading_title' => 'Особисті дані'),
			'account/address' => array('heading_title' => 'Адреси доставки'),
			'account/transaction' => array('heading_title' => 'Tiare bonus'),
			'extension/module/ocfilter' => array('text_manufacturer' => 'Бренд')
		);

		if (isset($texts[$route])) {
			foreach ($texts[$route] as $name => $text) {
				$this->language->set($name, $text);
			}
		}
	}

	/**
	 * model/extension/total/credit/getTotal/before — tiare bonus списуються лише за галочкою покупця, до 100 % суми.
	 * (OpenCart списує весь баланс сам у кожному замовленні.) Коли замовлення змінюють в адмінці, вже використані в ньому бонуси лишаються.
	 */
	public function bonustotal(&$route, &$args) {
		if (!isset($args[0]) || !is_array($args[0])) {
			return true;
		}

		$sum = (float)$args[0]['total'];
		$amount = 0;

		if (strpos($this->route(), 'api/') === 0) {
			$order_id = isset($this->request->get['order_id']) ? (int)$this->request->get['order_id'] : 0;
			$used = $order_id ? $this->db->query("SELECT SUM(-value) AS total FROM " . DB_PREFIX . "order_total WHERE order_id = '" . $order_id . "' AND code = 'credit'")->row : array();
			$amount = $used ? min((float)$used['total'], $sum) : 0;
		} elseif (!empty($this->session->data['tc_bonus'])) {
			$this->load->model('extension/tiarecolor/theme');
			$amount = $this->model_extension_tiarecolor_theme->bonusUse($sum);
		}

		$amount = round($amount, 2);

		if ($amount > 0) {
			$args[0]['totals'][] = array('code' => 'credit', 'title' => 'Оплата tiare bonus', 'value' => -$amount, 'sort_order' => $this->config->get('total_credit_sort_order'));
			$args[0]['total'] -= $amount;
		}

		return true;
	}

	/* model/catalog/product/getProductSpecials, getTotalProductSpecials/after — «Акції» для майстра: спецціна його групи — це ціна майстра, і вона є
	   майже в кожного товару. Показуємо ті самі товари, що й покупцям, — на які зараз діє акція; ціни лишаються для майстра */
	public function specials(&$route, &$args, &$output = null) {
		static $busy = false;

		$this->load->model('extension/tiarecolor/theme');

		if ($busy || !$this->model_extension_tiarecolor_theme->isMaster()) {
			return;
		}

		$busy = true;
		$group = $this->config->get('config_customer_group_id');
		$this->config->set('config_customer_group_id', $this->model_extension_tiarecolor_theme->retailGroup());

		$this->load->model('catalog/product');

		if (strpos($route, 'getTotalProductSpecials') !== false) {
			$output = $this->model_catalog_product->getTotalProductSpecials();
		} else {
			$output = $this->model_catalog_product->getProductSpecials(isset($args[0]) ? $args[0] : array());
		}

		$this->config->set('config_customer_group_id', $group);
		$busy = false;

		if (is_array($output)) {
			foreach (array_keys($output) as $product_id) {
				$output[$product_id] = $this->model_catalog_product->getProduct($product_id);
			}
		}
	}

	/* model/extension/total/coupon/getTotal/after — знижка за промокодом у відсотках теж до цілої гривні (як накопичувальна), але не більша за суму */
	public function couponround(&$route, &$args, &$output = null) {
		if (!isset($args[0]['totals'], $args[0]['total'], $this->session->data['coupon']) || !is_array($args[0]['totals'])) {
			return;
		}

		foreach ($args[0]['totals'] as $i => $row) {
			if ($row['code'] == 'coupon') {
				if (!$this->db->query("SELECT coupon_id FROM `" . DB_PREFIX . "coupon` WHERE code = '" . $this->db->escape($this->session->data['coupon']) . "' AND type = 'P'")->num_rows) {
					return;
				}

				$value = -min(round(-(float)$row['value']), max(0, (float)$args[0]['total'] - (float)$row['value']));
				$args[0]['total'] += $value - (float)$row['value'];
				$args[0]['totals'][$i]['value'] = $value;
			}
		}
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

		// відео: пігулки «Навчальні відео» і «Відео-відгуки майстрів», а на головній сторінці блогу — ще й останні з них
		$this->load->model('extension/tiarecolor/video');
		$sections = $this->model_extension_tiarecolor_video->sections();
		$videos = array();

		if (!$current && (empty($this->request->get['page']) || (int)$this->request->get['page'] < 2)) {
			foreach ($sections as $section) {
				$section['items'] = $this->model_extension_tiarecolor_video->videos($section['type'], 0, $section['type'] == 'review' ? 4 : 3);

				if ($section['items']) {
					$videos[] = $section;
				}
			}
		}

		$data['tc_blog'] = array(
			'sections'   => $sections,
			'videos'     => $videos,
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
				// /reiestratsiia?master=1 — у вікні одразу обрано «Майстер / салон»
				'master' => $route == 'account/register' && !empty($this->request->get['master']),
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
			'account/address_list' => 'Адреси доставки', 'account/wishlist' => 'Обране',
			'account/transaction' => 'Tiare bonus', 'extension/tiarecolor/verify' => $master ? 'Статус і верифікація' : 'Верифікація майстра',
			'extension/tiarecolor/referrals' => 'Реферальна програма', 'account/return_list' => 'Повернення', 'account/return_info' => 'Повернення'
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
			'phone'    => $tc['phones'] ? $tc['phones'][0] : null,
			'manager'  => $tc['manager'],
			'referral' => $m->hasReferral(),
			'bonus'    => $m->bonusText($m->bonusBalance())
		);

		$amount = function ($v) {
			// «2 450» без валюти — для великих цифр у плитках статистики
			return number_format(round($v), 0, '', ' ');
		};

		switch ($route) {
			case 'account/account':
				$stats = $acc->orderStats();
				$tc_acc['stats'] = array('paid' => $amount($stats['paid']), 'count' => $stats['count'], 'wishlist' => $m->wishlistCount());
				$tc_acc['level'] = $this->levelBanner();
				$tc_acc['orders'] = $acc->orders(0, 3);

				if ($m->hasReferral()) {
					$tx = $acc->transactionStats();
					$affiliate = $acc->affiliate(true);
					$tc_acc['tx'] = array('plus' => $m->bonusText($tx['plus']), 'minus' => $m->bonusText($tx['minus']), 'balance' => $m->bonusText($tx['balance']));
					$tc_acc['commission'] = rtrim(rtrim(number_format((float)$affiliate['commission'], 2, '.', ''), '0'), '.');
					$tc_acc['link'] = $acc->referralLink($affiliate['tracking']);
					$tc_acc['master_min'] = $m->masterMinText();
				}
				break;

			case 'account/order_list':
				$kind = isset($this->request->get['status']) && in_array($this->request->get['status'], array('paid', 'delivered', 'cancelled')) ? $this->request->get['status'] : '';
				$total = $acc->ordersTotal($kind);
				$all = $kind ? $acc->ordersTotal() : $total;
				$page = isset($this->request->get['page']) ? max(1, min((int)$this->request->get['page'], (int)ceil($total / 10))) : 1;
				$tc_acc['orders'] = $acc->orders(($page - 1) * 10, 10, $kind);
				$tc_acc['all'] = $all;
				$tc_acc['filters'] = array();

				// усе на одній сторінці — фільтр працює одразу в браузері; замовлень більше — вибірка з усіх сторінок
				foreach (array('' => 'Усі', 'paid' => 'Оплачені', 'delivered' => 'Доставлені', 'cancelled' => 'Скасовані') as $key => $name) {
					$tc_acc['filters'][] = array('key' => $key ?: 'all', 'name' => $name, 'active' => (string)$key === $kind, 'href' => $all > 10 ? $this->url->link('account/order', $key ? 'status=' . $key : '', true) . '#orders' : '');
				}

				$pagination = new Pagination();
				$pagination->total = $total;
				$pagination->page = $page;
				$pagination->limit = 10;
				$pagination->url = $this->url->link('account/order', ($kind ? 'status=' . $kind . '&' : '') . 'page={page}', true);
				$tc_acc['pager'] = $m->pager($pagination->render());

				if ($master) {
					$ms = $acc->masterStats();
					$tc_acc['mstats'] = array('count' => $ms['count'], 'saving' => $amount($ms['saving']));
				}
				break;

			case 'account/order_info':
				$tc_acc['order'] = $this->orderDetails(isset($this->request->get['order_id']) ? (int)$this->request->get['order_id'] : 0);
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
				$tc_acc['defaults_json'] = htmlspecialchars(json_encode(array_map(function ($v) { return html_entity_decode($v, ENT_QUOTES, 'UTF-8'); }, $tc_acc['defaults']), JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8');
				$this->load->model('extension/shipping/tiarecolor_np');
				$tc_acc['np_lists'] = $this->model_extension_shipping_tiarecolor_np->lists();
				break;

			case 'account/wishlist':
				$tc_acc['cards'] = $m->cards($m->wishlistIds());
				break;

			case 'account/return_info':
				$this->load->model('account/return');
				$info = $this->model_account_return->getReturn(isset($this->request->get['return_id']) ? (int)$this->request->get['return_id'] : 0);
				$tc_acc['return_status'] = $info ? $info['status'] : '';

				// номер замовлення вписано вручну — дати немає
				if ($info && (int)$info['date_ordered'] == 0) {
					$data['date_ordered'] = '';
				}
				break;

			case 'account/return_list':
				$tc_acc['pager'] = $m->pager(isset($data['pagination']) ? $data['pagination'] : '');
				break;

			case 'account/transaction':
				$stats = $acc->transactionStats();
				$tc_acc['stats'] = array('plus' => $m->bonusText($stats['plus']), 'minus' => $m->bonusText($stats['minus']), 'balance' => $m->bonusText($stats['balance']));
				$tc_acc['rows'] = array();

				$this->load->model('account/transaction');

				$page = isset($this->request->get['page']) ? max(1, (int)$this->request->get['page']) : 1;

				foreach ($this->model_account_transaction->getTransactions(array('sort' => 'date_added', 'order' => 'DESC', 'start' => ($page - 1) * 10, 'limit' => 10)) as $row) {
					$tc_acc['rows'][] = array('date' => date('d.m.y', strtotime($row['date_added'])), 'description' => $row['description'], 'plus' => $row['amount'] >= 0, 'value' => ($row['amount'] >= 0 ? '+ ' : '- ') . $m->bonusText(abs($row['amount'])) . "\xc2\xa0грн");
				}

				$tc_acc['pager'] = $m->pager(isset($data['pagination']) ? $data['pagination'] : '');
				$tc_acc['cart'] = $tc['links']['cart'];
				break;
		}

		$data['tc_acc'] = $tc_acc;
	}

	/* Деталі замовлення для макета: позиції, підсумки, доставка, ТТН (номер з коментаря в історії) */
	private function orderDetails($order_id) {
		$this->load->model('account/order');
		$this->load->model('catalog/product');
		$this->load->model('tool/image');
		$this->load->model('extension/tiarecolor/account');

		$order = $this->model_account_order->getOrder($order_id);

		if (!$order) {
			return array();
		}

		// умови — ті, за якими замовлення оформлювали: покупець міг стати майстром пізніше
		$group_id = (int)$this->db->query("SELECT customer_group_id FROM `" . DB_PREFIX . "order` WHERE order_id = '" . (int)$order_id . "'")->row['customer_group_id'];
		$master = $this->model_extension_tiarecolor_account->masterOrder($order_id);

		$cur = function ($v) use ($order) {
			return $this->currency->format($v, $order['currency_code'], $order['currency_value']);
		};

		$lines = array();
		$count = 0;
		$retail = 0;
		$sum = 0;
		$prices = $this->model_extension_tiarecolor_account->retailPrices($order_id);
		// відгук можна залишити про товар з оплаченого замовлення
		$this->load->model('extension/tiarecolor/theme');
		$paid = $this->config->get('config_review_status') && in_array((int)$order['order_status_id'], $this->model_extension_tiarecolor_theme->paidStatuses());

		foreach ($this->model_account_order->getOrderProducts($order_id) as $product) {
			$info = $this->model_catalog_product->getProduct($product['product_id']);
			$options = array();

			foreach ($this->model_account_order->getOrderOptions($order_id, $product['order_product_id']) as $option) {
				$options[] = array('name' => $option['name'], 'value' => $option['value']);
			}

			$base = isset($prices[$product['product_id']]) ? (float)$prices[$product['product_id']] : (float)$product['price'];
			$count += (int)$product['quantity'];
			$retail += max($base, (float)$product['price']) * $product['quantity'];
			$sum += (float)$product['total'];

			$lines[] = array(
				'name'     => $product['name'],
				'brand'    => $info ? $info['manufacturer'] : '',
				'thumb'    => $this->model_extension_tiarecolor_theme->photo($this->model_extension_tiarecolor_theme->orderImage($product['order_product_id'], $product['product_id'], $info ? $info['image'] : ''), 144, 144),
				'href'     => $info ? $this->url->link('product/product', 'product_id=' . $product['product_id']) : '',
				'review'   => $info && $paid ? $this->url->link('product/product', 'product_id=' . $product['product_id']) . '#review' : '',
				'options'  => $options,
				'quantity' => (int)$product['quantity'],
				'price'    => $cur($product['price'] + ($this->config->get('config_tax') ? $product['tax'] : 0)),
				'total'    => $cur($product['total'] + ($this->config->get('config_tax') ? $product['tax'] * $product['quantity'] : 0)),
				'old'      => $base > (float)$product['price'] ? $cur($base * $product['quantity']) : '',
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
		$shipping_text = $this->model_extension_tiarecolor_theme->shippingText($goods, $group_id) == 'безкоштовно' ? 'безкоштовно' : 'за тарифами Нової пошти';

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
				// «Накладну … видалено» пише адмінка, коли накладну прибрали
				$ttn = strpos($history['comment'], 'видалено') === false ? $match[1] : ($ttn === $match[1] ? '' : $ttn);
			}
		}

		$status = $this->db->query("SELECT name FROM " . DB_PREFIX . "order_status WHERE order_status_id = '" . (int)$order['order_status_id'] . "' AND language_id = '" . (int)$this->config->get('config_language_id') . "'")->row;

		// онлайн-оплата: кнопка, поки не оплачено, і дата, коли оплачено
		$this->load->model('extension/payment/tiarecolor_card');
		$pay = $this->model_extension_payment_tiarecolor_card->last($order_id);
		$doc = $this->db->query("SELECT doc_number FROM `" . DB_PREFIX . "tiarecolor_delivery` WHERE order_id = '" . (int)$order_id . "' AND doc_number <> ''")->row;
		$ttn = $doc ? $doc['doc_number'] : $ttn;

		return array(
			'pay'       => $this->model_extension_payment_tiarecolor_card->payLink($order_id),
			// менеджер збільшив суму, коли сторінку оплати вже було відкрито: гроші надійшли, але замовлення ще не оплачене
			'pay_note'  => $pay && $pay['status'] == 'paid' && $this->model_extension_tiarecolor_account->statusKind($order['order_status_id']) == 'accepted' ? 'Онлайн отримано ' . $this->currency->format($pay['paid'] / 100, 'UAH', 1) . '. Менеджер зв’яжеться з вами щодо решти' : ($pay && $pay['status'] == 'paid' ? 'Сплачено онлайн ' . date('d.m.Y', strtotime($pay['date_paid'])) : ($pay && $pay['status'] == 'wait' ? 'Платіж обробляється' : ($pay && $pay['status'] == 'refunded' ? 'Гроші повернуто' : ''))),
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
			'return'    => $this->model_extension_tiarecolor_account->statusKind($order['order_status_id']) == 'delivered' && array_filter(array_column($this->model_extension_tiarecolor_account->returnable($order_id), 'left')) ? $this->url->link('account/return/add', 'order_id=' . $order['order_id'], true) : '',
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

	/**
	 * controller/product/search/before — запит чиститься (довжина, знаки < >), рахується в статистиці «Пошук на сайті»; повний штрихкод або артикул
	 * відкриває сам товар. Шукає розумний пошук (model/extension/tiarecolor/search.php), той самий, що й у вікні підказок.
	 */
	public function searchbefore(&$route, &$args) {
		$this->load->model('extension/tiarecolor/search');

		// «Готові рішення» (?tag=сухе волосся, у розділі — ще &rozdil=номер): добірка йде через пошук, тому на сторінці працює фільтр (бренд, лінійка, об'єм…)
		$get = $this->request->get;
		$ready = isset($get['search']) && is_string($get['search']) ? $this->model_extension_tiarecolor_search->ready($get['search']) : array();

		if (!isset($get['search']) && isset($get['tag']) && is_string($get['tag'])) {
			$ready = array($this->model_extension_tiarecolor_search->clean($get['tag']), isset($get['rozdil']) && is_scalar($get['rozdil']) ? (int)$get['rozdil'] : 0);
		}

		if ($ready && $ready[0] !== '') {
			unset($this->request->get['tag'], $this->request->get['rozdil'], $this->request->get['category_id'], $this->request->get['sub_category']);
			$this->request->get['search'] = htmlspecialchars($this->model_extension_tiarecolor_search->readyQuery($ready[0], $ready[1]), ENT_COMPAT, 'UTF-8');
			$this->registry->set('tc_search', array('typed' => '', 'fixed' => '', 'parts' => array(), 'tag' => $ready[0], 'section' => $ready[1]));

			// коли фільтр уже вибрано (&ocf=…), OCFilter прочитав адресу раніше за нас — хай прочитає ще раз, уже з добіркою
			if ($this->registry->has('ocfilter')) {
				$this->ocfilter->seo->startup();
			}

			return null;
		}

		if (!isset($this->request->get['search'])) {
			return null;
		}

		$typed = $this->model_extension_tiarecolor_search->clean($this->request->get['search']);

		if ($typed === '') {
			// порожній запит або самі знаки — не показуємо весь каталог за «результат пошуку»
			unset($this->request->get['search']);
			$this->registry->set('tc_search', array('typed' => '', 'fixed' => ''));

			return null;
		}

		$found = $this->model_extension_tiarecolor_search->find($typed);
		$plain = count(array_diff(array_keys($this->request->get), array('route', '_route_', 'search'))) == 0;

		if ($plain) {
			$this->model_extension_tiarecolor_search->log($typed);

			// повний штрихкод або артикул одного товару — одразу його сторінка
			if ($found['exact'] && count($found['ids']) == 1) {
				$this->response->redirect(str_replace('&amp;', '&', $this->url->link('product/product', 'product_id=' . $found['ids'][0])));

				return true;
			}
		}

		$this->request->get['search'] = htmlspecialchars($typed, ENT_COMPAT, 'UTF-8');
		$this->registry->set('tc_search', array('typed' => htmlspecialchars($typed, ENT_QUOTES, 'UTF-8'), 'fixed' => htmlspecialchars($found['fixed'] !== '' ? $found['fixed'] : $typed, ENT_QUOTES, 'UTF-8'), 'parts' => $found['parts']));

		return null;
	}

	/**
	 * controller/affiliate/*, account/affiliate*, account/tracking, account/reward, account/download, account/recurring, account/newsletter, product/compare (before) —
	 * стандартні сторінки OpenCart, яких у цьому магазині немає. Партнерська програма працює лише через кабінет: майстер
	 * отримує посилання після перевірки документів.
	 */
	public function closed(&$route, &$args) {
		$links = $this->common()['links'];

		if (strpos($route, 'product/compare') === 0) {
			$to = $links['catalog'];
		} elseif (strpos($route, 'account/newsletter') === 0) {
			$to = $this->url->link('account/edit', '', true);
		} elseif ($this->customer->isLogged() && preg_match('#^(affiliate/|account/(affiliate|tracking))#', $route)) {
			$to = $this->url->link('extension/tiarecolor/account/referrals', '', true);
		} elseif (strpos($route, 'account/') === 0) {
			$to = $links['account'];
		} else {
			$to = isset($links['loyalty']) ? $links['loyalty'] : $links['home'];
		}

		if ($this->request->server['REQUEST_METHOD'] == 'POST' && isset($this->request->server['HTTP_X_REQUESTED_WITH'])) {
			$this->response->setOutput('{}');

			return true;
		}

		$this->response->redirect(str_replace('&amp;', '&', $to), 301);

		return true;
	}

	/* view/product/manufacturer_list/before — «Бренди»: логотипи й кількість товарів */
	public function brandlist(&$route, &$data) {
		$this->load->model('catalog/product');

		$data['tc'] = $this->common();
		$data['brands'] = array();
		$m = $this->model_extension_tiarecolor_theme;
		$hide = (bool)$m->get('hide_empty');

		foreach ($data['tc']['brands'] as $brand) {
			$total = (int)$this->model_catalog_product->getTotalProducts(array('filter_manufacturer_id' => $brand['manufacturer_id']));

			if ($hide && !$total) {
				continue;
			}

			$data['brands'][] = array_merge($brand, array(
				'src'   => $brand['image'] && is_file(DIR_IMAGE . $brand['image']) ? $this->imageUrl($brand['image']) : '',
				'count' => $m->countText($total)
			));
		}
	}

	/* view/information/sitemap/before — карта сайту з розділів, брендів і сторінок теми */
	public function sitemap(&$route, &$data) {
		$tc = $this->common();
		$data['tc'] = $tc;
		$data['groups'] = array();

		foreach ($tc['catalog'] as $category) {
			$data['groups'][] = array('name' => $category['name'], 'href' => $category['href'], 'items' => $category['children']);
		}

		if ($tc['masters']) {
			foreach ($tc['masters']['groups'] as $group) {
				$data['groups'][] = array('name' => $group['name'], 'href' => $group['href'], 'items' => $group['children']);
			}
		}

		// «Готові рішення»: групи з меню (за типом волосся, станом шкіри голови…)
		foreach ($tc['ready_groups'] as $i => $group) {
			$data['groups'][] = array('id' => $i ? '' : 'hotovi-rishennia', 'name' => $group['name'] !== '' ? $group['name'] : 'Готові рішення', 'href' => $group['href'], 'items' => $group['children']);
		}

		if ($tc['brands']) {
			$data['groups'][] = array('name' => 'Бренди', 'href' => $tc['links']['brands'], 'items' => $tc['brands']);
		}

		$data['groups'][] = array('name' => 'Каталог', 'href' => $tc['links']['catalog'], 'items' => array(
			array('name' => 'Новинки', 'href' => $tc['links']['latest']),
			array('name' => 'Бестселери', 'href' => $tc['links']['hits']),
			array('name' => 'Акції', 'href' => $tc['links']['special'])
		));

		$pages = array_values($tc['info']);
		$pages[] = array('name' => 'Навчання та гайди', 'href' => $tc['links']['blog']);
		$pages[] = array('name' => 'Подарункові сертифікати', 'href' => $tc['links']['voucher']);
		$pages[] = array('name' => 'Контакти', 'href' => $tc['links']['contact']);
		$data['groups'][] = array('name' => 'Інформація', 'href' => '', 'items' => $pages);
	}

	/* view/account/return_form/before — заявка на повернення (сторінка в оформленні сайту; товари — із замовлення покупця) */
	public function returnform(&$route, &$data) {
		$data['tc'] = $this->common();

		// помилки перевірки returnbefore: warning — над формою, решта — під своїм полем
		$data['error_comment'] = '';

		if ($this->registry->has('tc_return_errors')) {
			foreach ($this->registry->get('tc_return_errors') as $key => $text) {
				$data['error_' . $key] = $text;
			}
		}

		// «Я погоджуюсь з умовами Обмін і повернення» → узгоджений текст, посилання те саме
		if (!empty($data['text_agree']) && isset($data['tc']['info']['returns']) && preg_match('/href="([^"]+)"/', $data['text_agree'], $m)) {
			$this->load->model('catalog/information');
			$page = $this->model_catalog_information->getInformation((int)$this->config->get('config_return_id'));

			if ($page && $page['title'] === $data['tc']['info']['returns']['name']) {
				$data['text_agree'] = 'Погоджуюся з <a href="' . $data['tc']['info']['returns']['href'] . '" target="_blank">умовами обміну й повернення</a>';
			}
		}
		$data['tc_products'] = array();

		if ($this->customer->isLogged()) {
			$order_id = !empty($data['order_id']) ? (int)$data['order_id'] : 0;

			$this->load->model('extension/tiarecolor/account');

			$left = function ($order_id) {
				return array_filter($this->model_extension_tiarecolor_account->returnable($order_id), function ($row) { return $row['left'] > 0; });
			};

			// номер замовлення вписано з помилкою — у списку лишаються товари з усіх замовлень
			foreach (($order_id ? $left($order_id) : array()) ?: $left(0) as $row) {
				$data['tc_products'][] = array(
					'product_id' => (int)$row['product_id'],
					'order_id'   => (int)$row['order_id'],
					'date'       => date('Y-m-d', strtotime($row['date_added'])),
					'name'       => $row['name'],
					'model'      => $row['model'],
					'quantity'   => (int)$row['left'],
					'active'     => !empty($data['product']) && html_entity_decode($data['product'], ENT_QUOTES, 'UTF-8') == html_entity_decode($row['name'], ENT_QUOTES, 'UTF-8')
				);
			}
		}
	}

	/**
	 * model/checkout/order/addOrder/after, editOrder/after — роздрібна ціна кожного товару на день замовлення (для «Знижки» й «Економії» в кабінеті).
	 * Замовлення змінили в адмінці — ціни товарів, які в ньому вже були, не переписуються.
	 */
	public function orderretail(&$route, &$args, &$output = null) {
		$order_id = strpos($route, 'editOrder') !== false ? (isset($args[0]) ? (int)$args[0] : 0) : (int)$output;

		if ($order_id) {
			try {
				$this->db->query("INSERT IGNORE INTO " . DB_PREFIX . "tiarecolor_order_retail (order_id, product_id, price) SELECT op.order_id, op.product_id, p.price FROM " . DB_PREFIX . "order_product op JOIN " . DB_PREFIX . "product p ON (p.product_id = op.product_id) WHERE op.order_id = '" . $order_id . "'");

				// чи оформлено за цінами майстра: він купує за роздрібними, поки в кошику менше мінімальної суми
				$this->load->model('extension/tiarecolor/theme');
				$group_id = (int)$this->db->query("SELECT customer_group_id FROM `" . DB_PREFIX . "order` WHERE order_id = '" . $order_id . "'")->row['customer_group_id'];
				$state = isset($this->cart->tcMaster) ? $this->cart->tcMaster : null;
				$master = $group_id == (int)$this->model_extension_tiarecolor_theme->get('master_group_id') && (!$state || !empty($state['applied']));

				if ($this->db->query("SHOW COLUMNS FROM `" . DB_PREFIX . "tiarecolor_order_retail` LIKE 'master'")->num_rows) {
					$this->db->query("UPDATE " . DB_PREFIX . "tiarecolor_order_retail SET master = '" . (int)$master . "' WHERE order_id = '" . $order_id . "'");
				}
			} catch (\Exception $e) {
				$this->log->write('Tiarecolor, роздрібні ціни замовлення №' . $order_id . ': ' . $e->getMessage());
			}
		}
	}

	/**
	 * controller/account/login|register|forgotten|edit, information/contact, checkout/register/save (before).
	 * Форми сайту йдуть через extension/tiarecolor/ajax: там перевірка телефону й пароля, приховане поле для ботів і ліміт спроб.
	 * У стандартних обробників OpenCart цього немає, тож надісланий прямо на них запит лише відкриває сторінку.
	 */
	public function formonly(&$route, &$args) {
		if ($this->request->server['REQUEST_METHOD'] != 'POST') {
			return null;
		}

		if (strpos($route, 'checkout/') === 0) {
			$this->response->addHeader('Content-Type: application/json');
			$this->response->setOutput('{}');

			return true;
		}

		$this->request->server['REQUEST_METHOD'] = 'GET';
		$this->request->post = array();

		return null;
	}

	/* model/account/customer/editPassword/after — пароль змінено (у кабінеті чи за посиланням з листа): на інших пристроях акаунт виходить */
	public function passwordchanged(&$route, &$args, &$output = null) {
		$row = $this->db->query("SELECT customer_id FROM " . DB_PREFIX . "customer WHERE LOWER(email) = '" . $this->db->escape(utf8_strtolower(isset($args[0]) ? (string)$args[0] : '')) . "'")->row;

		if ($row) {
			$this->db->query("DELETE FROM " . DB_PREFIX . "session WHERE session_id != '" . $this->db->escape($this->session->getId()) . "' AND data LIKE '%\"customer_id\":\"" . (int)$row['customer_id'] . "\"%'");
		}
	}

	/**
	 * controller/account/return/add/before — захист від потоку заявок; у покупця з акаунтом товар і кількість звіряються з його замовленням.
	 * Гість (або замовлення, оформлене без акаунта) заповнює форму сам — такі заявки перевіряє менеджер.
	 */
	public function returnbefore(&$route, &$args) {
		if ($this->request->server['REQUEST_METHOD'] != 'POST') {
			return;
		}

		$this->load->model('extension/tiarecolor/guard');

		$errors = array();
		$post = &$this->request->post;

		foreach (array('order_id', 'product_id', 'date_ordered', 'product', 'model', 'comment') as $key) {
			$post[$key] = isset($post[$key]) && is_string($post[$key]) ? trim($post[$key]) : '';
		}

		$post['order_id'] = preg_replace('/\D+/', '', $post['order_id']);   // «№324» → 324
		$post['quantity'] = max(1, isset($post['quantity']) ? (int)$post['quantity'] : 1);
		$post['opened'] = !empty($post['opened']) ? 1 : 0;

		if (!$this->model_extension_tiarecolor_guard->allow('return')) {
			$errors['warning'] = 'Забагато заявок поспіль. Спробуйте трохи пізніше або зателефонуйте нам.';
		}

		// «Інша причина (вкажіть у коментарі)» — без коментаря менеджер не зрозуміє, що сталося
		if (!$errors && !empty($post['return_reason_id']) && $post['comment'] === '') {
			$reason = $this->db->query("SELECT name FROM `" . DB_PREFIX . "return_reason` WHERE return_reason_id = '" . (int)$post['return_reason_id'] . "' AND language_id = '" . (int)$this->config->get('config_language_id') . "'")->row;

			if ($reason && preg_match('/коментар/iu', $reason['name'])) {
				$errors['comment'] = 'Опишіть, будь ласка, що сталося.';
			}
		}

		if (!$errors && $this->customer->isLogged() && $post['order_id'] !== '') {
			$this->load->model('extension/tiarecolor/account');
			$m = $this->model_extension_tiarecolor_account;
			$status_id = $m->orderStatus((int)$post['order_id']);

			// null — у покупця такого замовлення немає (наприклад, оформлював без акаунта)
			if ($status_id === null) {
				$post['product_id'] = $post['date_ordered'] = '';
			} elseif (!in_array($m->statusKind($status_id), array('paid', 'delivered'))) {
				$errors['order_id'] = $m->statusKind($status_id) == 'cancelled' ? 'Це замовлення скасовано.' : 'Це замовлення ще не оплачено.';
			} elseif (!(int)$this->db->query("SELECT GET_LOCK('" . md5('tcreturn-' . DB_DATABASE . '-' . (int)$post['order_id']) . "', 10) AS ok")->row['ok']) {
				// заявку на те саме замовлення саме записують (два пристрої, подвійне натискання)
				$errors['warning'] = 'Попередню заявку ще обробляємо. Спробуйте за кілька секунд.';
			} else {
				$plain = function ($text) {
					return utf8_strtolower(trim(preg_replace('/\s+/u', ' ', html_entity_decode((string)$text, ENT_QUOTES, 'UTF-8'))));
				};
				$rows = $m->returnable((int)$post['order_id']);
				$same = function ($key, $value) use ($rows, $plain) {
					return array_values(array_filter($rows, function ($row) use ($key, $value, $plain) { return $plain($value) !== '' && $plain($row[$key]) === $plain($value); }));
				};

				// товар зі списку — точно той; вписаний вручну — за артикулом, а потім за назвою (два відтінки можуть називатися однаково)
				$found = array_values(array_filter($same('model', $post['model']), function ($row) use ($post) { return (int)$row['product_id'] == (int)$post['product_id']; })) ?: ($same('model', $post['model']) ?: $same('name', $post['product']));
				$several = count($found) > 1;
				$found = $found ? $found[0] : null;

				if ($several) {
					$errors['product'] = 'У замовленні №' . (int)$post['order_id'] . ' кілька товарів із такою назвою. Оберіть потрібний зі списку або вкажіть його артикул.';
				} elseif (!$found) {
					$errors['product'] = 'У замовленні №' . (int)$post['order_id'] . ' немає такого товару. Оберіть його зі списку або перевірте назву й артикул.';
				} elseif ($found['left'] < 1) {
					$errors['product'] = 'На цей товар із замовлення №' . (int)$post['order_id'] . ' заявку вже подано. Якщо потрібно щось змінити, зателефонуйте нам.';
				} else {
					// у заявку йдуть точні дані із замовлення
					$post['product_id'] = (int)$found['product_id'];
					$post['product'] = $found['name'];
					$post['model'] = $found['model'];
					$post['date_ordered'] = date('Y-m-d', strtotime($found['date_added']));
					$post['quantity'] = min($post['quantity'], $found['left']);
				}
			}
		}

		if ($errors) {
			// форма відкривається знову з тим самим заповненням і поясненням
			$this->request->server['REQUEST_METHOD'] = 'GET';
			$this->registry->set('tc_return_errors', $errors);
		}
	}

	/* model/account/return/addReturn/after — лист магазину про нову заявку на повернення (у самому OpenCart його немає) */
	public function returnalert(&$route, &$args, &$output) {
		if (!$output || empty($args[0]) || !filter_var($this->config->get('config_email'), FILTER_VALIDATE_EMAIL)) {
			return;
		}

		$d = $args[0];
		$t = function ($key) use ($d) {
			return isset($d[$key]) ? trim(html_entity_decode((string)$d[$key], ENT_QUOTES, 'UTF-8')) : '';
		};
		$e = function ($text) {
			return htmlspecialchars((string)$text, ENT_QUOTES, 'UTF-8');
		};

		$reason = $this->db->query("SELECT name FROM `" . DB_PREFIX . "return_reason` WHERE return_reason_id = '" . (int)$t('return_reason_id') . "' AND language_id = '" . (int)$this->config->get('config_language_id') . "'");

		require_once(DIR_SYSTEM . 'library/tiarecolor/mail.php');
		$this->load->model('extension/tiarecolor/theme');
		$m = TiarecolorMail::styles();

		$name = trim($t('firstname') . ' ' . $t('lastname'));

		try {
			TiarecolorMail::send($this->config, $this->config->get('config_email'), 'Заявка на повернення №' . (int)$output . ': замовлення №' . (int)$t('order_id'), TiarecolorMail::layout($this->model_extension_tiarecolor_theme->mailBrand(), 'Заявка на повернення', '<h1 class="tc-h1" style="' . $m['h1'] . '">Заявка на повернення №' . (int)$output . '</h1>' . TiarecolorMail::rows(array(
				'Замовлення' => '№' . (int)$t('order_id'),
				'Покупець'   => $e($name),
				'Телефон'    => $e($t('telephone')),
				'E-mail'     => $e($t('email')),
				'Товар'      => $e($t('product')) . ($t('quantity') ? ' × ' . (int)$t('quantity') : ''),
				'Причина'    => $reason->num_rows ? $e($reason->row['name']) : '',
				'Коментар'   => nl2br($e($t('comment')), false)
			)) . '<p style="' . $m['p'] . '">Відкрийте заявку в адмінці: «Продажі» → «Повернення товару».</p>'), filter_var($t('email'), FILTER_VALIDATE_EMAIL) ? $t('email') : '');
		} catch (\Throwable $e) {
			$this->log->write('Tiarecolor, лист про повернення: ' . $e->getMessage());
		}
	}

	/* view/product/review/before — відгуки при перемиканні сторінок (AJAX) */
	public function review(&$route, &$data) {
		$product_id = isset($this->request->get['product_id']) ? (int)$this->request->get['product_id'] : 0;
		$page = isset($this->request->get['page']) ? max(1, (int)$this->request->get['page']) : 1;

		$data['tc_html'] = $this->reviewsHtml($product_id, $page);
	}
}
