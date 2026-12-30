<?php
/**
 * Tiarecolor — мета-теги сторінки перед виводом шапки (подія view/common/header/before). Заповнене в адмінці не змінюється, доповнюється лише порожнє:
 * назва магазину в title, «сторінка 2» у списках, опис товару без власного, canonical, заголовок пошуку. Тестовий домен закритий від індексації.
 */
class ModelExtensionTiarecolorSeo extends Model {
	/** Моделі OpenCart викликаються через проксі, що не передає посилань, тому дані шапки повертаються */
	public function head($route, $data) {
		$store = (string)$this->config->get('config_name');
		$get = $this->request->get;
		$page = isset($get['page']) ? max(1, (int)$get['page']) : 1;
		$title = trim((string)(isset($data['title']) ? $data['title'] : ''));
		$about = trim((string)(isset($data['description']) ? $data['description'] : ''));

		if ($route == 'product/product' && !empty($get['product_id'])) {
			$this->load->model('catalog/product');
			$product = $this->model_catalog_product->getProduct((int)$get['product_id']);

			if ($product) {
				// мета-заголовок збігається з назвою (імпорт, швидке створення) — за зразком решти товарів
				if ($title === '' || $title === trim($product['name'])) {
					$title = $product['name'] . ' — купити';
				}

				if ($about === '') {
					$about = $product['name'] . ' — купити в інтернет-магазині ' . $store . '. Оригінал, доставка Новою Поштою, спецціни для майстрів.';
				} else {
					$about = $this->ownAbout($product, $about);
				}
			}
		} elseif ($route == 'product/search') {
			$found = $this->registry->has('tc_search') ? $this->registry->get('tc_search') : null;
			$tag = $found && !empty($found['tag']) ? $found['tag'] : '';

			if ($found && $found['typed'] !== '') {
				$title = 'Пошук: «' . $found['typed'] . '»';
			} elseif ($tag !== '') {
				$this->load->model('extension/tiarecolor/theme');
				$title = $this->model_extension_tiarecolor_theme->tagTitle($tag);
			} else {
				$title = 'Пошук';
			}
		} elseif ($route == 'product/category' && !empty($get['path'])) {
			$this->load->model('catalog/category');
			$ids = explode('_', (string)$get['path']);
			$category = $this->model_catalog_category->getCategory((int)end($ids));
			$title .= $category && $title === trim($category['name']) ? ' — купити в Україні' : '';
			$about = $about === '' && $category ? $category['name'] . ': оригінальна професійна косметика з доставкою по Україні. Спецціни для майстрів.' : $about;
			$this->load->model('extension/tiarecolor/theme');

			// розділ без товарів («Скоро в каталозі») — порожня сторінка для пошуковика; з'являться товари — відкриється сам
			if ($category && empty($data['robots']) && $this->model_extension_tiarecolor_theme->categoryTotal($category['category_id']) === 0) {
				$data['robots'] = 'noindex,follow';
			}
		} elseif ($route == 'product/manufacturer/info' && !empty($get['manufacturer_id'])) {
			$this->load->model('catalog/manufacturer');
			$brand = $this->model_catalog_manufacturer->getManufacturer((int)$get['manufacturer_id']);
			$title .= $brand && $title === trim($brand['name']) ? ' — купити оригінал' : '';
			$about = $about === '' && $brand ? $brand['name'] . ': оригінальна професійна косметика для волосся в ' . $store . '. Доставка по Україні, спецціни для майстрів.' : $about;
		} elseif ($about === '') {
			$texts = array(
				'product/manufacturer' => 'Бренди професійної косметики для волосся в ' . $store . ': офіційна продукція, доставка Новою Поштою по Україні, спецціни для майстрів.',
				'product/special'      => 'Акції та знижки на професійну косметику для волосся в ' . $store . '. Оригінальна продукція, доставка Новою Поштою по Україні.',
				'information/sitemap'  => 'Карта сайту ' . $store . ': розділи каталогу, бренди та інформаційні сторінки.',
				'information/contact'  => 'Контакти ' . $store . ': телефони, графік роботи, месенджери та форма зв’язку.',
				'account/voucher'      => 'Подарунковий сертифікат ' . $store . ' на професійну косметику для волосся: оберіть суму, отримувач одержить його на e-mail.'
			);

			$about = isset($texts[$route]) ? $texts[$route] : '';
		}

		$suffix = preg_match('/^(.*?)(\s[|—]\s*' . preg_quote($store, '/') . ')$/su', $title, $m) ? $m[2] : '';
		$base = $suffix !== '' ? $m[1] : $title;

		if ($page > 1) {
			$base .= ' — сторінка ' . $page;
			$about = $about !== '' ? rtrim($about, ' .') . '. Сторінка ' . $page . '.' : '';
		}

		$data['title'] = $base . ($suffix !== '' ? $suffix : (utf8_strpos(utf8_strtolower($title), utf8_strtolower($store)) === false || $page > 1 ? ' | ' . $store : ''));
		$data['description'] = $about;

		$this->canonical($route, $page, $data);
		$this->headers();

		return $data;
	}

	/* Опис із каталогу виробника спільний для всіх відтінків і об'ємів засобу. Щоб сторінки в пошуку не повторювали одна одну, додаємо до нього своє:
	   «Відтінок 5/01, 100 мл. …», «… Об'єм: 1000 мл.», а коли й це однакове (окисники 3 % і 6 %) — назву товару */
	private function ownAbout($product, $about) {
		$this->load->model('extension/tiarecolor/theme');

		$m = $this->model_extension_tiarecolor_theme;
		$id = (int)$product['product_id'];
		$has = function ($text) use ($about) { return $text === '' || utf8_strpos(utf8_strtolower($about), utf8_strtolower($text)) !== false; };
		$shade = $m->shadeOf($id);
		$volume = $m->volume($id);

		if ($shade !== '') {
			return $has($shade) && $has($volume) ? $about : 'Відтінок ' . $shade . ($volume !== '' ? ', ' . $volume : '') . '. ' . $about;
		}

		foreach ($this->db->query("SELECT p.product_id FROM " . DB_PREFIX . "product p JOIN " . DB_PREFIX . "product_description pd ON (pd.product_id = p.product_id AND pd.language_id = '" . (int)$this->config->get('config_language_id') . "') WHERE p.status = '1' AND p.product_id <> '" . $id . "' AND pd.meta_description = '" . $this->db->escape($product['meta_description']) . "' LIMIT 50")->rows as $row) {
			if ($m->shadeOf($row['product_id']) === '' && $m->volume($row['product_id']) === $volume) {
				return $has($product['name']) ? $about : $product['name'] . '. ' . $about;
			}
		}

		return $has($volume) ? $about : rtrim($about) . (preg_match('/[.!?…]\s*$/u', $about) ? '' : '.') . (preg_match('/\sк?г$/u', $volume) ? ' Вага: ' : ' Об’єм: ') . $volume . '.';
	}

	/**
	 * Розмітка товару schema.org: ціна, наявність і рейтинг у видачі Google. Товар без ціни й без відгуків Google вважає помилкою розмітки — тоді порожньо.
	 * $info — рядок getProduct, $view — дані сторінки (popup, images), $sku — артикул, що показано на сторінці, $rating — середня оцінка
	 */
	public function productLd($info, $view, $sku, $rating) {
		$this->load->model('extension/tiarecolor/theme');

		$plain = function ($text) { return trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(html_entity_decode((string)$text, ENT_QUOTES, 'UTF-8')), ENT_QUOTES, 'UTF-8'))); };
		$href = html_entity_decode($this->url->link('product/product', 'product_id=' . (int)$info['product_id']), ENT_QUOTES, 'UTF-8');
		$row = array('@context' => 'https://schema.org', '@type' => 'Product', 'name' => $plain($info['name']), 'url' => $href);
		$images = array(isset($view['popup']) ? $view['popup'] : '');

		foreach (isset($view['images']) ? array_slice((array)$view['images'], 0, 4) : array() as $image) {
			$images[] = isset($image['popup']) ? $image['popup'] : '';
		}

		$row['image'] = array_values(array_unique(array_filter($images)));
		$row['description'] = utf8_substr($plain($info['meta_description'] !== '' ? $info['meta_description'] : $info['description']), 0, 500);

		if ($info['manufacturer']) {
			$row['brand'] = array('@type' => 'Brand', 'name' => $plain($info['manufacturer']));
		}

		if ((string)$sku !== '') {
			$row['sku'] = $plain($sku);
		}

		if (preg_match('/^\d{13}$/', (string)$info['ean'])) {
			$row['gtin13'] = $info['ean'];
		}

		if ((int)$info['reviews'] > 0 && (float)$rating > 0) {
			$row['aggregateRating'] = array('@type' => 'AggregateRating', 'ratingValue' => (string)$rating, 'reviewCount' => (int)$info['reviews']);
		}

		$price = (float)$info['special'] > 0 ? (float)$info['special'] : (float)$info['price'];

		if ($price > 0 && $this->model_extension_tiarecolor_theme->showPrice()) {
			$currency = $this->session->data['currency'];
			$row['offers'] = array(
				'@type'         => 'Offer',
				'url'           => $href,
				'price'         => number_format((float)$this->currency->format($this->tax->calculate($price, $info['tax_class_id'], $this->config->get('config_tax')), $currency, '', false), 2, '.', ''),
				'priceCurrency' => $currency,
				'availability'  => 'https://schema.org/' . ((int)$info['quantity'] > 0 ? 'InStock' : 'OutOfStock'),
				'itemCondition' => 'https://schema.org/NewCondition',
				'seller'        => array('@type' => 'Organization', 'name' => (string)$this->config->get('config_name'))
			);
		}

		return isset($row['offers']) || isset($row['aggregateRating']) ? $this->ld($row) : '';
	}

	/** Магазин на головній: назва, логотип, соцмережі, телефон */
	public function organizationLd($tc) {
		$home = rtrim($this->request->server['HTTPS'] ? $this->config->get('config_ssl') : $this->config->get('config_url'), '/') . '/';
		$row = array('@context' => 'https://schema.org', '@type' => 'Organization', 'name' => $tc['store'], 'url' => $home, 'logo' => $home . $tc['assets'] . 'icons/icon-512.png');
		$links = array();

		foreach (array_merge($tc['socials'], $tc['instagram']) as $item) {
			if (preg_match('#^https?://#', $item['href'])) {
				$links[] = html_entity_decode($item['href'], ENT_QUOTES, 'UTF-8');
			}
		}

		if ($links) {
			$row['sameAs'] = array_values(array_unique($links));
		}

		if ($tc['phones']) {
			$row['contactPoint'] = array('@type' => 'ContactPoint', 'telephone' => $tc['phones'][0]['tel'], 'contactType' => 'customer service', 'areaServed' => 'UA', 'availableLanguage' => 'uk');
		}

		return $this->ld($row);
	}

	private function ld($row) {
		return '<script type="application/ld+json">' . json_encode($row, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) . '</script>';
	}

	/* Канонічна адреса там, де її не ставить OpenCart: головна, інфосторінки, контакти, бренди, блог, друга й наступні сторінки списків */
	private function canonical($route, $page, &$data) {
		$routes = array('common/home', 'information/information', 'information/contact', 'information/sitemap', 'product/manufacturer', 'product/category', 'product/manufacturer/info', 'product/special', 'extension/tiarecolor/products', 'extension/tiarecolor/videos', 'blog/latest', 'blog/category', 'account/voucher');

		if (!in_array($route, $routes)) {
			return;
		}

		$links = isset($data['links']) ? (array)$data['links'] : array();

		foreach ($links as $link) {
			if (isset($link['rel']) && $link['rel'] == 'canonical') {
				return;
			}
		}

		$path = (string)parse_url(isset($this->request->server['REQUEST_URI']) ? html_entity_decode($this->request->server['REQUEST_URI'], ENT_QUOTES, 'UTF-8') : '/', PHP_URL_PATH);

		if (strpos($path, 'index.php') !== false) {
			return;
		}

		$home = $this->request->server['HTTPS'] ? $this->config->get('config_ssl') : $this->config->get('config_url');
		$root = (string)parse_url($home, PHP_URL_PATH);
		$path = ltrim(strpos($path, $root) === 0 ? substr($path, strlen($root)) : $path, '/');
		$href = rtrim($home, '/') . '/' . ($page > 1 ? rtrim($path, '/') . '/?page=' . $page : rtrim($path, '/'));

		$links[] = array('href' => htmlspecialchars($href, ENT_QUOTES, 'UTF-8'), 'rel' => 'canonical');
		$data['links'] = $links;
	}

	private function headers() {
		$host = isset($this->request->server['HTTP_HOST']) ? strtolower((string)$this->request->server['HTTP_HOST']) : '';

		// тестова копія не має потрапити в пошук раніше за справжній сайт
		if (preg_match('/(^|\.)touchit\.vinnica\.ua$/', $host)) {
			$this->response->addHeader('X-Robots-Tag: noindex, nofollow');
		}

		$this->response->addHeader('X-Content-Type-Options: nosniff');
		$this->response->addHeader('X-Frame-Options: SAMEORIGIN');
		$this->response->addHeader('Referrer-Policy: strict-origin-when-cross-origin');
	}
}
