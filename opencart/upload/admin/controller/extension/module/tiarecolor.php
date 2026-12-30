<?php
/**
 * Tiarecolor — налаштування теми (Розширення → Модулі → «Tiarecolor — налаштування теми», або Дизайн → «Тема Tiarecolor»)
 * і заявки майстрів (Покупці → «Заявки майстрів»).
 *
 *   extension/module/tiarecolor          — форма налаштувань (вкладки: контакти, головна, каталог і меню, сторінки, майстри)
 *   extension/module/tiarecolor/update   — POST: виконати оновлення даних, що прийшли з новими файлами (system/library/tiarecolor/updates.php)
 *   extension/module/tiarecolor/masters  — список заявок на статус майстра
 *   extension/module/tiarecolor/approve  — POST: підтвердити (група «Майстер / салон») + лист покупцю
 *   extension/module/tiarecolor/reject   — POST: відхилити з причиною + лист покупцю
 *   extension/module/tiarecolor/delete   — POST: видалити заявку
 *   extension/module/tiarecolor/page     — вміст інформаційної сторінки з вёрстки (поля замість HTML), &key=about|delivery|…
 *   extension/module/tiarecolor/videos, video, videoupload, videodelete — відео на сайті (admin/controller/extension/tiarecolor/video.php)
 *   extension/module/tiarecolor/referrals, subscribers, document — зведення рефералів, підписники, перегляд документів майстра (…/people.php)
 *   extension/module/tiarecolor/search   — «Пошук на сайті»: статистика запитів і словник (…/search.php)
 *   extension/module/tiarecolor/menu     — подія admin/view/common/column_left/before: пункти меню
 *   extension/module/tiarecolor/infonotice — подія admin/view/catalog/information_form/after: підказка, де редагувати вміст
 */
class ControllerExtensionModuleTiarecolor extends Controller {
	private $error = array();

	// значення за замовчуванням і приведення старих форматів — system/library/tiarecolor/settings.php (спільне з вітриною)
	private function upgrade($saved) {
		require_once(DIR_SYSTEM . 'library/tiarecolor/settings.php');

		return TiarecolorSettings::upgrade($saved);
	}

	private function token() {
		return 'user_token=' . $this->session->data['user_token'];
	}

	private function link($route, $args = '') {
		return $this->url->link($route, $this->token() . ($args ? '&' . $args : ''), true);
	}

	/* ====================================================================== Форма налаштувань */
	public function index() {
		$this->load->language('extension/module/tiarecolor');
		$this->load->model('extension/module/tiarecolor');

		$this->document->setTitle($this->language->get('heading_title'));

		$m = $this->model_extension_module_tiarecolor;
		$saved = $m->getSettings();

		if ($this->request->server['REQUEST_METHOD'] == 'POST' && $this->validate()) {
			$settings = $this->upgrade(array_replace($saved, $this->collect()));

			$m->saveSettings($settings);

			$old = isset($saved['referral_commission']) ? (float)$saved['referral_commission'] : null;

			if ($old === null || $old != (float)$settings['referral_commission']) {
				$m->updateCommission($settings['referral_commission']);
			}

			$this->session->data['success'] = $this->language->get('text_success');

			$tab = isset($this->request->post['tab']) && preg_match('/^[a-z\-]+$/', $this->request->post['tab']) ? $this->request->post['tab'] : '';

			$this->response->redirect($this->link('extension/module/tiarecolor', $tab ? 'tab=' . $tab : ''));
		}

		$s = $this->upgrade($saved);

		if ($this->request->server['REQUEST_METHOD'] == 'POST') {
			// помилка перевірки — показуємо те, що ввели
			$s = $this->upgrade(array_replace($saved, $this->collect()));
		}

		$data = $this->formData($s);

		$data['error_warning'] = isset($this->error['warning']) ? $this->error['warning'] : '';
		$data['errors'] = $this->error;

		if (isset($this->session->data['success'])) {
			$data['success'] = $this->session->data['success'];
			unset($this->session->data['success']);
		} else {
			$data['success'] = '';
		}

		if (isset($this->session->data['tc_update_error'])) {
			$data['error_warning'] = $this->session->data['tc_update_error'];
			unset($this->session->data['tc_update_error']);
		}

		$updates = $this->updates();
		$updates->forgetInstalls();
		$data['updates'] = $updates->pending();
		$data['update'] = $this->link('extension/module/tiarecolor/update');

		$data['tab'] = isset($this->request->get['tab']) && preg_match('/^[a-z\-]+$/', $this->request->get['tab']) ? $this->request->get['tab'] : (isset($this->request->post['tab']) ? preg_replace('/[^a-z\-]/', '', $this->request->post['tab']) : '');

		$data['breadcrumbs'] = array(
			array('text' => $this->language->get('text_home'), 'href' => $this->link('common/dashboard')),
			array('text' => $this->language->get('text_extension'), 'href' => $this->link('marketplace/extension', 'type=module')),
			array('text' => $this->language->get('heading_title'), 'href' => $this->link('extension/module/tiarecolor'))
		);

		$data['action'] = $this->link('extension/module/tiarecolor');
		$data['cancel'] = $this->link('marketplace/extension', 'type=module');
		$data['masters'] = $this->link('extension/module/tiarecolor/masters');
		$data['user_token'] = $this->session->data['user_token'];
		$data['catalog'] = $this->request->server['HTTPS'] ? HTTPS_CATALOG : HTTP_CATALOG;

		$data['summernote'] = $this->language->get('summernote');

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('extension/module/tiarecolor', $data));
	}

	/* Оновлення даних, що прийшли з новою версією файлів: system/library/tiarecolor/updates */
	private function updates() {
		require_once(DIR_SYSTEM . 'library/tiarecolor/updates.php');

		return new TiarecolorUpdates($this->registry);
	}

	public function update() {
		$this->load->language('extension/module/tiarecolor');

		if ($this->request->server['REQUEST_METHOD'] == 'POST') {
			if (!$this->user->hasPermission('modify', 'extension/module/tiarecolor')) {
				$this->session->data['tc_update_error'] = $this->language->get('error_permission');
			} else {
				@set_time_limit(300);
				$updates = $this->updates();
				$this->load->model('extension/module/tiarecolor');
				$this->model_extension_module_tiarecolor->productTable();

				try {
					foreach ($updates->pending() as $number => $title) {
						$updates->run($number);
						$this->session->data['success'] = 'Дані оновлено: ' . $title . '.';
					}
				} catch (Exception $e) {
					$this->log->write('Tiarecolor, оновлення даних №' . $number . ': ' . $e->getMessage());
					$this->session->data['tc_update_error'] = 'Оновлення №' . $number . ' не виконано, дані лишилися як були. Причину записано в Система → Обслуговування → Журнал помилок.';
				}

				$this->cache->delete('product');
				$this->cache->delete('seopro');
			}
		}

		$this->response->redirect($this->link('extension/module/tiarecolor'));
	}

	private function thumb($path) {
		$this->load->model('tool/image');

		if ($path && is_file(DIR_IMAGE . $path)) {
			if (strtolower(pathinfo($path, PATHINFO_EXTENSION)) == 'svg') {
				return ($this->request->server['HTTPS'] ? HTTPS_CATALOG : HTTP_CATALOG) . 'image/' . $path;
			}

			return $this->model_tool_image->resize($path, 100, 100);
		}

		return $this->model_tool_image->resize('no_image.png', 100, 100);
	}

	private function formData($s) {
		$this->load->model('tool/image');
		$this->load->model('catalog/category');
		$this->load->model('catalog/information');
		$this->load->model('catalog/manufacturer');
		$this->load->model('catalog/product');
		$this->load->model('customer/customer_group');

		$data = array();
		$data['placeholder'] = $this->model_tool_image->resize('no_image.png', 100, 100);

		// контакти
		$data['phones'] = array_values(array_pad((array)$s['phones'], 3, ''));
		$data['email'] = $s['email'];
		$data['schedule'] = $s['schedule'];
		$data['topbar'] = $s['topbar'];

		$messengers = array();

		foreach ((array)$s['messengers'] as $item) {
			if (!empty($item['key'])) {
				$messengers[$item['key']] = isset($item['value']) ? $item['value'] : '';
			}
		}

		$data['messengers'] = array();

		foreach (array('telegram' => 'Telegram', 'viber' => 'Viber', 'whatsapp' => 'WhatsApp') as $key => $label) {
			$data['messengers'][] = array('key' => $key, 'label' => $label, 'value' => isset($messengers[$key]) ? $messengers[$key] : '');
		}

		$data['socials'] = array();

		foreach (array('facebook' => 'Facebook', 'tiktok' => 'TikTok', 'youtube' => 'YouTube', 'telegram' => 'Telegram-канал') as $key => $label) {
			$data['socials'][] = array('key' => $key, 'label' => $label, 'value' => isset($s['socials'][$key]) ? $s['socials'][$key] : '');
		}

		// сторінки Instagram: нік + посилання, завжди є порожній рядок для ще однієї
		$data['instagram_pages'] = array_merge(array_values((array)$s['instagram_pages']), array(array('tag' => '', 'href' => '')));

		// кнопка зв'язку (часті питання + месенджери)
		foreach (array('chat_status', 'chat_title', 'chat_greeting', 'chat_from', 'chat_to') as $key) {
			$data[$key] = $s[$key];
		}

		$data['chat_days'] = array();

		foreach (array(1 => 'пн', 'вт', 'ср', 'чт', 'пт', 'сб', 'нд') as $day => $label) {
			$data['chat_days'][] = array('day' => $day, 'label' => $label, 'on' => in_array($day, (array)$s['chat_days']));
		}

		$data['faq_edit'] = $this->link('extension/module/tiarecolor/page', 'key=faq');

		// головна
		$data['hero'] = array();

		foreach ((array)$s['hero'] as $slide) {
			$slide = array_replace(array('image' => '', 'title' => '', 'script' => '', 'text' => '', 'button' => '', 'href' => ''), (array)$slide);
			$slide['thumb'] = $this->thumb($slide['image']);
			$slide['text'] = TiarecolorSettings::unlines($slide['text']);
			$data['hero'][] = $slide;
		}

		$data['marquee'] = implode("\n", (array)$s['marquee']);

		$data['tiles'] = array();

		foreach ((array)$s['tiles'] as $tile) {
			$tile = array_replace(array('category_id' => 0, 'title' => '', 'image' => '', 'light' => 0), (array)$tile);
			$tile['thumb'] = $this->thumb($tile['image']);
			$data['tiles'][] = $tile;
		}

		$promo = $s['promo'];
		$promo['thumb'] = $this->thumb($promo['image']);
		$data['promo'] = $promo;

		$verify = $s['verify'];
		$verify['thumb'] = $this->thumb($verify['image']);
		$verify['title'] = TiarecolorSettings::unlines($verify['title']);
		$verify['text'] = TiarecolorSettings::unlines($verify['text']);
		$data['verify'] = $verify;

		$data['instagram'] = array();

		foreach ((array)$s['instagram'] as $photo) {
			$photo['thumb'] = $this->thumb($photo['image']);
			$data['instagram'][] = $photo;
		}

		$data['instagram_names'] = array();

		foreach (array_values((array)$s['instagram_pages']) as $i => $page) {
			$data['instagram_names'][$i] = $page['tag'] !== '' ? $page['tag'] : 'Сторінка ' . ($i + 1);
		}

		$data['home_seo_title'] = $s['home_seo_title'];
		$data['home_seo_text'] = $s['home_seo_text'];

		// каталог і меню
		$data['free_shipping'] = $s['free_shipping'];
		$data['free_shipping_master'] = $s['free_shipping_master'];
		$data['new_days'] = $s['new_days'];
		$data['hide_empty'] = (int)$s['hide_empty'];
		$data['volumes_one'] = (int)$s['volumes_one'];
		$data['search_synonyms'] = $s['search_synonyms'];
		$data['search_popular'] = $s['search_popular'];
		$data['search_stats'] = $this->link('extension/module/tiarecolor/search');
		$data['reviews_buyers'] = (int)$s['reviews_buyers'];

		$data['hits'] = array();

		foreach ((array)$s['hits'] as $product_id) {
			$product = $this->model_catalog_product->getProduct((int)$product_id);

			if ($product) {
				$data['hits'][] = array('product_id' => (int)$product_id, 'name' => $product['name'] . ($product['model'] ? ' (' . $product['model'] . ')' : ''));
			}
		}

		$data['ready'] = array();
		$data['ready_group_names'] = array();

		foreach ((array)$s['ready'] as $item) {
			$item = array_replace(array('group' => '', 'name' => '', 'tag' => '', 'href' => ''), (array)$item);
			$data['ready'][] = $item;
			$data['ready_group_names'][$item['group']] = true;
		}

		$data['ready_groups'] = array();

		foreach ((array)$s['ready_groups'] as $group) {
			$group['thumb'] = $this->thumb($group['image']);
			$data['ready_groups'][] = $group;
			$data['ready_group_names'][$group['name']] = true;
		}

		unset($data['ready_group_names']['']);
		$data['ready_group_names'] = array_keys($data['ready_group_names']);

		// картки праворуч у трьох великих меню
		$panels = array(
			'menu_promos'    => array('Банери в меню «Каталог товарів»', 'Дві картки праворуч у великому меню каталогу: фон 664×336 (текст ліворуч — лишайте там світле тло) і текст поверх. Будь-яке поле можна лишити порожнім. Посилання порожнє — перша картка веде на перше «Готове рішення», друга — на «Акції».', 'Готові рішення', 'Підбір за типом волосся', '40%', 'Обрати'),
			'ready_promos'   => array('Картки в меню «Готові рішення»', 'Без фону — однотонні картки (перша бежева, друга рожева), з фоном 664×336 — як у каталозі. Посилання порожнє — перша веде на «Хіти продажу», друга — на подарункові сертифікати.', 'Бестселери', 'Хіти продажу цього місяця', '', 'Дивитись'),
			'masters_promos' => array('Картки в меню «Для майстрів»', 'Як у «Готових рішеннях». У бургер-меню (телефон) картки стають рядками «надзаголовок · велике число». Посилання порожнє — перша веде в розділ «Для майстрів», друга — на «Навчання».', "Великі об'єми", 'Шампуні та кондиціонери', '5–10 л', 'Детальніше')
		);
		$data['promo_panels'] = array();

		foreach ($panels as $key => $info) {
			$items = array();

			foreach (array_slice(array_values((array)$s[$key]), 0, 2) as $item) {
				$item['thumb'] = $this->thumb($item['image']);
				$item['title'] = TiarecolorSettings::unlines($item['title']);
				$items[] = $item;
			}

			while (count($items) < 2) {
				$items[] = array('image' => '', 'label' => '', 'title' => '', 'accent' => '', 'button' => '', 'href' => '', 'thumb' => $data['placeholder']);
			}

			$data['promo_panels'][] = array('key' => $key, 'legend' => $info[0], 'hint' => $info[1], 'ph' => array_slice($info, 2), 'items' => $items);
		}

		$data['masters_category'] = $s['masters_category'];
		$data['learn_href'] = $s['learn_href'];

		$data['brands'] = array();

		foreach ($this->model_catalog_manufacturer->getManufacturers(array('sort' => 'name')) as $brand) {
			$size = isset($s['brand_sizes'][$brand['manufacturer_id']]) ? (array)$s['brand_sizes'][$brand['manufacturer_id']] : array();

			$data['brands'][] = array(
				'manufacturer_id' => $brand['manufacturer_id'],
				'name'  => $brand['name'],
				'thumb' => $this->thumb($brand['image']),
				'w'     => isset($size[0]) ? $size[0] : (isset($size['w']) ? $size['w'] : ''),
				'h'     => isset($size[1]) ? $size[1] : (isset($size['h']) ? $size['h'] : '')
			);
		}

		// сторінки
		$labels = array(
			'about' => 'Про компанію', 'delivery' => 'Доставка і оплата', 'returns' => 'Обмін і повернення', 'faq' => 'Часті питання',
			'loyalty' => 'Система лояльності', 'masters' => 'Для майстрів', 'offer' => 'Публічна оферта', 'privacy' => 'Політика конфіденційності'
		);

		$data['info'] = array();

		foreach ($labels as $key => $label) {
			$data['info'][] = array('key' => $key, 'label' => $label, 'value' => isset($s['info'][$key]) ? (int)$s['info'][$key] : 0, 'edit' => $this->link('extension/module/tiarecolor/page', 'key=' . $key));
		}

		$data['informations'] = $this->model_catalog_information->getInformations(array('sort' => 'id.title'));

		// накопичувальна знижка
		$data['discount_status'] = (int)$s['discount_status'];
		$data['discount_skip_special'] = (int)$s['discount_skip_special'];
		$data['discount_statuses'] = array_map('intval', (array)$s['discount_statuses']);

		foreach (array('discount_retail', 'discount_master') as $key) {
			$data[$key] = array();

			foreach (array_pad(array_values((array)$s[$key]), 6, array('', '', '')) as $level) {
				$data[$key][] = array('from' => isset($level[0]) ? $level[0] : '', 'percent' => isset($level[1]) ? $level[1] : '', 'name' => isset($level[2]) ? $level[2] : '');
			}
		}

		$this->load->model('localisation/order_status');
		$data['order_statuses'] = $this->model_localisation_order_status->getOrderStatuses();
		$data['level_total_status'] = (int)$this->config->get('total_tiarecolor_level_status');
		$data['level_total_link'] = $this->link('marketplace/extension', 'type=total');

		// майстри
		$data['master_group_id'] = (int)$s['master_group_id'];
		$data['referral_commission'] = $s['referral_commission'];
		$data['referral_for'] = $s['referral_for'];
		$data['referrals'] = $this->link('extension/module/tiarecolor/referrals');
		$data['master_min_order'] = $s['master_min_order'];
		$data['customer_groups'] = $this->model_customer_customer_group->getCustomerGroups();

		$data['categories'] = $this->model_catalog_category->getCategories(array('sort' => 'name'));
		$data['root_categories'] = array();

		foreach ($data['categories'] as $category) {
			if (strpos($category['name'], '&gt;') === false) {
				$data['root_categories'][] = $category;
			}
		}

		try {
			$this->model_extension_module_tiarecolor->createTable();
			$this->model_extension_module_tiarecolor->migrateLegacy();
			$data['requests_wait'] = $this->model_extension_module_tiarecolor->getTotalRequests('wait', $s['master_group_id']);
		} catch (Exception $e) {
			$data['requests_wait'] = 0;
		}

		return $data;
	}

	// з POST у формат налаштувань теми
	private function collect() {
		$p = isset($this->request->post['tc']) && is_array($this->request->post['tc']) ? $this->request->post['tc'] : array();
		$str = function ($value) {
			return is_scalar($value) ? trim((string)$value) : '';
		};
		$rows = function ($key) use ($p) {
			return isset($p[$key]) && is_array($p[$key]) ? array_values($p[$key]) : array();
		};

		$out = array();

		$out['phones'] = array_values(array_filter(array_map($str, $rows('phones')), 'strlen'));
		$out['email'] = $str(isset($p['email']) ? $p['email'] : '');
		$out['schedule'] = $str(isset($p['schedule']) ? $p['schedule'] : '');
		$out['topbar'] = $str(isset($p['topbar']) ? $p['topbar'] : '');

		// месенджери: вводиться нік / номер, посилання складаємо самі
		$out['messengers'] = array();
		$labels = array('telegram' => 'Telegram', 'viber' => 'Viber', 'whatsapp' => 'WhatsApp');

		foreach ($labels as $key => $label) {
			$value = isset($p['messengers'][$key]) ? $str($p['messengers'][$key]) : '';

			if ($value === '') {
				continue;
			}

			$digits = preg_replace('/\D/', '', $value);

			if ($key == 'telegram') {
				$href = preg_match('#^https?://#i', $value) ? $value : 'https://t.me/' . ltrim($value, '@');
			} elseif ($key == 'viber') {
				$href = 'viber://chat?number=%2B' . $digits;
			} else {
				$href = 'https://wa.me/' . $digits;
			}

			$out['messengers'][] = array('key' => $key, 'label' => $label, 'value' => $value, 'href' => $href);
		}

		$out['instagram_pages'] = array();

		foreach ($rows('instagram_pages') as $page) {
			$page = (array)$page;
			$tag = isset($page['tag']) ? $str($page['tag']) : '';
			$href = isset($page['href']) ? $str($page['href']) : '';

			// досить чогось одного: з ніка складається посилання, з посилання — нік
			if ($href === '' && preg_match('/^@?([A-Za-z0-9._]{2,30})$/', $tag, $m)) {
				$href = 'https://www.instagram.com/' . $m[1] . '/';
			} elseif ($tag === '' && preg_match('#instagram\.com/([A-Za-z0-9._]{2,30})#', $href, $m)) {
				$tag = '@' . $m[1];
			}

			if ($href !== '' && !preg_match('#^https?://#i', $href)) {
				$href = 'https://' . ltrim($href, '/');
			}

			if ($href !== '') {
				$out['instagram_pages'][] = array('tag' => $tag, 'href' => $href);
			}
		}

		$out['socials'] = $out['instagram_pages'] ? array('instagram' => $out['instagram_pages'][0]['href']) : array();

		foreach (array('facebook', 'tiktok', 'youtube', 'telegram') as $key) {
			$value = isset($p['socials'][$key]) ? $str($p['socials'][$key]) : '';

			if ($value !== '') {
				$out['socials'][$key] = $value;
			}
		}

		// кнопка зв'язку
		$out['chat_status'] = !empty($p['chat_status']) ? 1 : 0;
		$out['chat_title'] = isset($p['chat_title']) ? $str($p['chat_title']) : '';
		$out['chat_greeting'] = isset($p['chat_greeting']) ? $str($p['chat_greeting']) : '';
		$out['chat_from'] = isset($p['chat_from']) ? $str($p['chat_from']) : '';
		$out['chat_to'] = isset($p['chat_to']) ? $str($p['chat_to']) : '';
		$out['chat_days'] = isset($p['chat_days']) && is_array($p['chat_days']) ? array_map('intval', $p['chat_days']) : array();

		// головна
		$out['hero'] = array();

		foreach ($rows('hero') as $slide) {
			$slide = (array)$slide;
			$row = array();

			foreach (array('image', 'title', 'script', 'text', 'button', 'href') as $field) {
				$row[$field] = isset($slide[$field]) ? $str($slide[$field]) : '';
			}

			if ($row['image'] !== '' || $row['title'] !== '') {
				$out['hero'][] = $row;
			}
		}

		$marquee = isset($p['marquee']) ? $str($p['marquee']) : '';
		$out['marquee'] = array_values(array_filter(array_map('trim', preg_split('/\r?\n/', $marquee)), 'strlen'));

		$out['tiles'] = array();

		foreach ($rows('tiles') as $tile) {
			$tile = (array)$tile;
			$row = array(
				'category_id' => isset($tile['category_id']) ? (int)$tile['category_id'] : 0,
				'title'       => isset($tile['title']) ? $str($tile['title']) : '',
				'image'       => isset($tile['image']) ? $str($tile['image']) : '',
				'light'       => !empty($tile['light']) ? 1 : 0
			);

			if ($row['image'] !== '' || $row['category_id'] || $row['title'] !== '') {
				$out['tiles'][] = $row;
			}
		}

		$promo = isset($p['promo']) && is_array($p['promo']) ? $p['promo'] : array();
		$out['promo'] = array(
			'image' => isset($promo['image']) ? $str($promo['image']) : '',
			'href'  => isset($promo['href']) ? $str($promo['href']) : '',
			'alt'   => isset($promo['alt']) ? $str($promo['alt']) : '',
			'badge' => isset($promo['badge']) ? $str($promo['badge']) : ''
		);

		$verify = isset($p['verify']) && is_array($p['verify']) ? $p['verify'] : array();
		$out['verify'] = array();

		foreach (array('image', 'title', 'text', 'button', 'href') as $field) {
			$out['verify'][$field] = isset($verify[$field]) ? $str($verify[$field]) : '';
		}
		$out['instagram'] = array();

		foreach ($rows('instagram') as $photo) {
			$photo = (array)$photo;
			$image = isset($photo['image']) ? $str($photo['image']) : '';

			if ($image !== '') {
				$out['instagram'][] = array('image' => $image, 'page' => isset($photo['page']) ? (int)$photo['page'] : 0, 'href' => isset($photo['href']) ? $str($photo['href']) : '');
			}
		}

		$out['home_seo_title'] = isset($p['home_seo_title']) ? $str($p['home_seo_title']) : '';
		$out['home_seo_text'] = isset($p['home_seo_text']) ? $str($p['home_seo_text']) : '';

		// каталог і меню
		$out['free_shipping'] = isset($p['free_shipping']) ? (int)$p['free_shipping'] : 0;
		$out['free_shipping_master'] = isset($p['free_shipping_master']) ? (int)$p['free_shipping_master'] : 0;
		$out['hide_empty'] = !empty($p['hide_empty']) ? 1 : 0;
		$out['volumes_one'] = !empty($p['volumes_one']) ? 1 : 0;
		$out['reviews_buyers'] = !empty($p['reviews_buyers']) ? 1 : 0;
		$out['search_synonyms'] = isset($p['search_synonyms']) ? $str($p['search_synonyms']) : '';
		$out['search_popular'] = isset($p['search_popular']) ? $str($p['search_popular']) : '';
		$out['new_days'] = isset($p['new_days']) ? (int)$p['new_days'] : 0;
		$out['hits'] = array_values(array_unique(array_filter(array_map('intval', $rows('hits')))));

		$out['ready'] = array();

		foreach ($rows('ready') as $item) {
			$item = (array)$item;
			$name = isset($item['name']) ? $str($item['name']) : '';

			if ($name !== '') {
				$out['ready'][] = array(
					'group' => isset($item['group']) ? $str($item['group']) : '',
					'name' => $name,
					// тег іде в адресу пошуку — без HTML-сутностей
					'tag'  => isset($item['tag']) ? html_entity_decode($str($item['tag']), ENT_QUOTES, 'UTF-8') : '',
					'href' => isset($item['href']) ? $str($item['href']) : ''
				);
			}
		}

		foreach (array('menu_promos', 'ready_promos', 'masters_promos') as $key) {
			$out[$key] = array();

			foreach (array_slice($rows($key), 0, 2) as $item) {
				$item = (array)$item;
				$row = array();

				foreach (array('image', 'label', 'title', 'accent', 'button', 'href') as $field) {
					$row[$field] = isset($item[$field]) ? $str($item[$field]) : '';
				}

				$out[$key][] = $row;
			}
		}

		$out['ready_groups'] = array();

		foreach ($rows('ready_groups') as $group) {
			$group = (array)$group;
			$name = isset($group['name']) ? $str($group['name']) : '';

			if ($name !== '') {
				$out['ready_groups'][] = array('name' => $name, 'image' => isset($group['image']) ? $str($group['image']) : '', 'href' => isset($group['href']) ? $str($group['href']) : '');
			}
		}

		$out['masters_category'] = isset($p['masters_category']) ? (int)$p['masters_category'] : 0;
		$out['learn_href'] = isset($p['learn_href']) ? $str($p['learn_href']) : '';

		$out['brand_sizes'] = array();

		if (isset($p['brand_sizes']) && is_array($p['brand_sizes'])) {
			foreach ($p['brand_sizes'] as $manufacturer_id => $size) {
				$w = isset($size['w']) ? (int)$size['w'] : 0;
				$h = isset($size['h']) ? (int)$size['h'] : 0;

				if ($w > 0 && $h > 0) {
					$out['brand_sizes'][(int)$manufacturer_id] = array($w, $h);
				}
			}
		}

		// сторінки
		$out['info'] = array();

		if (isset($p['info']) && is_array($p['info'])) {
			foreach ($p['info'] as $key => $information_id) {
				if (preg_match('/^[a-z_]+$/', $key) && (int)$information_id) {
					$out['info'][$key] = (int)$information_id;
				}
			}
		}

		// рівні: [[від суми, %, назва], …] за зростанням суми; порожні рядки й 0 % відкидаються
		$levels = function ($key) use ($rows) {
			$out = array();

			foreach ($rows($key) as $level) {
				$from = isset($level['from']) ? (float)str_replace(array(' ', "\xc2\xa0", ','), array('', '', '.'), $level['from']) : 0;
				$percent = isset($level['percent']) ? (float)str_replace(',', '.', $level['percent']) : 0;

				$name = isset($level['name']) ? utf8_substr(trim((string)$level['name']), 0, 40) : '';

				if ($percent > 0 && isset($level['from']) && trim($level['from']) !== '') {
					$out[] = $name !== '' ? array($from, min(100, $percent), $name) : array($from, min(100, $percent));
				}
			}

			usort($out, function ($a, $b) {
				return $a[0] < $b[0] ? -1 : ($a[0] > $b[0] ? 1 : 0);
			});

			return $out;
		};

		// накопичувальна знижка
		$out['discount_status'] = !empty($p['discount_status']) ? 1 : 0;
		$out['discount_skip_special'] = !empty($p['discount_skip_special']) ? 1 : 0;
		$out['discount_retail'] = $levels('discount_retail');
		$out['discount_master'] = $levels('discount_master');
		$out['discount_statuses'] = array();

		foreach (isset($p['discount_statuses']) && is_array($p['discount_statuses']) ? $p['discount_statuses'] : array() as $status_id) {
			if ((int)$status_id) {
				$out['discount_statuses'][] = (int)$status_id;
			}
		}

		// майстри
		$out['master_group_id'] = isset($p['master_group_id']) ? (int)$p['master_group_id'] : 2;
		$out['referral_commission'] = isset($p['referral_commission']) ? round((float)str_replace(',', '.', $p['referral_commission']), 2) : 10;
		$out['referral_for'] = isset($p['referral_for']) && $p['referral_for'] == 'all' ? 'all' : 'masters';
		$out['master_min_order'] = isset($p['master_min_order']) ? max(0, (int)preg_replace('/[^\d]/', '', $p['master_min_order'])) : 3000;

		return $out;
	}

	protected function validate() {
		if (!$this->user->hasPermission('modify', 'extension/module/tiarecolor')) {
			$this->error['warning'] = $this->language->get('error_permission');

			return false;
		}

		$p = isset($this->request->post['tc']) && is_array($this->request->post['tc']) ? $this->request->post['tc'] : array();

		$email = isset($p['email']) ? trim($p['email']) : '';

		if ($email !== '' && !filter_var(html_entity_decode($email, ENT_QUOTES, 'UTF-8'), FILTER_VALIDATE_EMAIL)) {
			$this->error['email'] = $this->language->get('error_email');
		}

		if (isset($p['free_shipping']) && (!is_numeric($p['free_shipping']) || $p['free_shipping'] < 0)) {
			$this->error['free_shipping'] = $this->language->get('error_number');
		}

		if (isset($p['free_shipping_master']) && (!is_numeric($p['free_shipping_master']) || $p['free_shipping_master'] < 0)) {
			$this->error['free_shipping_master'] = $this->language->get('error_number');
		}

		foreach (array('chat_from', 'chat_to') as $key) {
			if (isset($p[$key]) && !preg_match('/^([01]?\d|2[0-3]):[0-5]\d$/', trim((string)$p[$key]))) {
				$this->error['chat_time'] = 'Час — у форматі 09:00.';
			}
		}

		if (isset($p['new_days']) && (!is_numeric($p['new_days']) || $p['new_days'] < 0 || $p['new_days'] > 3650)) {
			$this->error['new_days'] = $this->language->get('error_days');
		}

		$commission = isset($p['referral_commission']) ? str_replace(',', '.', $p['referral_commission']) : '10';

		if (!is_numeric($commission) || $commission < 0 || $commission > 100) {
			$this->error['referral_commission'] = $this->language->get('error_commission');
		}

		if (!empty($p['discount_status']) && empty($p['discount_statuses'])) {
			$this->error['discount_statuses'] = 'Оберіть хоча б один статус — інакше жодне замовлення не рахується оплаченим і знижка не діє.';
		}

		if (!empty($p['hero']) && is_array($p['hero'])) {
			foreach ($p['hero'] as $slide) {
				if (empty($slide['image']) && !empty($slide['title'])) {
					$this->error['hero'] = $this->language->get('error_hero_image');
				}
			}
		}

		if ($this->error && !isset($this->error['warning'])) {
			$this->error['warning'] = $this->language->get('error_form');
		}

		return !$this->error;
	}

	/* ====================================================================== Інформаційні сторінки з вёрстки: вміст полями */
	private function pages() {
		require_once(DIR_SYSTEM . 'library/tiarecolor/pages.php');

		return TiarecolorPages::labels();
	}

	public function page() {
		$this->load->language('extension/module/tiarecolor');
		$this->load->model('extension/module/tiarecolor');

		$labels = $this->pages();
		$key = isset($this->request->get['key']) ? (string)$this->request->get['key'] : '';

		if (!isset($labels[$key])) {
			$this->response->redirect($this->link('extension/module/tiarecolor', 'tab=tab-pages'));
		}

		$m = $this->model_extension_module_tiarecolor;
		$fields = TiarecolorPages::schema($key);
		$error = '';

		if ($this->request->server['REQUEST_METHOD'] == 'POST') {
			if (!$this->user->hasPermission('modify', 'extension/module/tiarecolor')) {
				$error = $this->language->get('error_permission');
			} elseif (!empty($this->request->post['reset'])) {
				$m->deletePage($key);
				$this->session->data['success'] = 'Вміст сторінки повернуто до варіанта з макета.';
				$this->response->redirect($this->link('extension/module/tiarecolor/page', 'key=' . $key));
			} else {
				$m->savePage($key, TiarecolorPages::normalize($fields, isset($this->request->post['p']) ? $this->request->post['p'] : array()));
				$this->session->data['success'] = 'Сторінку збережено.';
				$this->response->redirect($this->link('extension/module/tiarecolor/page', 'key=' . $key));
			}
		}

		$saved = $m->getPage($key);
		$values = $saved ? $saved['data'] : TiarecolorPages::defaults($key);

		if ($error && isset($this->request->post['p'])) {
			$values = TiarecolorPages::normalize($fields, $this->request->post['p']);
		}

		$this->document->setTitle($labels[$key] . ' — вміст сторінки');

		$settings = $this->upgrade($m->getSettings());
		$information_id = isset($settings['info'][$key]) ? (int)$settings['info'][$key] : 0;

		$this->load->model('catalog/information');
		$information = $information_id ? $this->model_catalog_information->getInformation($information_id) : array();

		$data['heading_title'] = $labels[$key];
		$data['error_warning'] = $error;
		$data['success'] = '';

		if (isset($this->session->data['success'])) {
			$data['success'] = $this->session->data['success'];
			unset($this->session->data['success']);
		}

		$data['saved'] = $saved ? date('d.m.Y H:i', strtotime($saved['date_modified'])) : '';
		$data['information'] = '';

		if ($information) {
			$descriptions = $this->model_catalog_information->getInformationDescriptions($information_id);
			$language_id = (int)$this->config->get('config_language_id');
			$first = reset($descriptions);
			$data['information'] = isset($descriptions[$language_id]['title']) ? $descriptions[$language_id]['title'] : ($first ? $first['title'] : '#' . $information_id);
		}

		$data['information_edit'] = $information ? $this->link('catalog/information/edit', 'information_id=' . $information_id) : '';
		$data['view'] = $information ? ($this->request->server['HTTPS'] ? HTTPS_CATALOG : HTTP_CATALOG) . 'index.php?route=information/information&information_id=' . $information_id : '';
		$data['pages'] = array();

		foreach ($labels as $k => $label) {
			$data['pages'][] = array('key' => $k, 'label' => $label, 'href' => $this->link('extension/module/tiarecolor/page', 'key=' . $k), 'active' => $k == $key);
		}

		$this->load->model('tool/image');
		$this->pageTopics = array();

		if ($key == 'faq' && !empty($values['topics'])) {
			foreach ($values['topics'] as $topic) {
				if (isset($topic['name']) && $topic['name'] !== '') {
					$this->pageTopics[] = $topic['name'];
				}
			}
		}

		$data['form'] = $this->pageFields($fields, $values, 'p', 0);
		$data['sprite'] = $this->pageSprite();
		$data['placeholder'] = $this->model_tool_image->resize('no_image.png', 100, 100);
		$data['summernote'] = $this->language->get('summernote');
		$data['levels'] = $key == 'loyalty' ? $this->link('extension/module/tiarecolor', 'tab=tab-masters') : '';
		$data['tokens'] = in_array($key, array('about', 'delivery', 'faq', 'loyalty', 'masters', 'returns'));

		$data['breadcrumbs'] = array(
			array('text' => $this->language->get('text_home'), 'href' => $this->link('common/dashboard')),
			array('text' => $this->language->get('heading_title'), 'href' => $this->link('extension/module/tiarecolor', 'tab=tab-pages')),
			array('text' => $labels[$key], 'href' => $this->link('extension/module/tiarecolor/page', 'key=' . $key))
		);

		$data['action'] = $this->link('extension/module/tiarecolor/page', 'key=' . $key);
		$data['back'] = $this->link('extension/module/tiarecolor', 'tab=tab-pages');
		$data['user_token'] = $this->session->data['user_token'];

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('extension/module/tiarecolor_page', $data));
	}

	private $pageTopics = array();

	/* Поля сторінки → HTML форми. $name — префікс імені (p, p[sections][0]…); $depth — рівень вкладеності списків. */
	private function pageFields($fields, $values, $name, $depth) {
		$html = '';

		foreach ($fields as $field) {
			$html .= $this->pageField($field, isset($values[$field['key']]) ? $values[$field['key']] : null, $name . '[' . $field['key'] . ']', $depth);
		}

		return $html;
	}

	private function pageField($field, $value, $name, $depth) {
		$e = function ($text) {
			return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
		};
		// значення вже закодовані OpenCart (як після відправки форми) — у value / textarea виводимо як є
		$raw = is_string($value) ? str_replace(array('<', '>'), array('&lt;', '&gt;'), $value) : '';
		$id = 'tcp-' . trim(preg_replace('/[^a-zA-Z0-9_]+/', '-', $name), '-');
		$help = !empty($field['help']) ? '<p class="help-block">' . $e($field['help']) . '</p>' : '';
		$placeholder = !empty($field['placeholder']) ? ' placeholder="' . $e($field['placeholder']) . '"' : '';

		if ($field['type'] == 'list') {
			$rows = is_array($value) ? $value : array();
			$level = $depth + 1;
			$items = '';

			foreach (array_values($rows) as $i => $row) {
				$items .= $this->pageItem($field, (array)$row, $name . '[' . $i . ']', $level, $i + 1);
			}

			$template = $this->pageItem($field, array(), $name . '[__I' . $level . '__]', $level, '');

			return '<fieldset class="tcp-list tcp-list--' . $level . '" data-list="' . $level . '">'
				. '<legend>' . $e($field['label']) . '</legend>' . $help
				. '<div class="tcp-items" data-items>' . $items . '</div>'
				. '<template data-tpl>' . $template . '</template>'
				. '<button type="button" class="btn btn-default btn-sm" data-add><i class="fa fa-plus"></i> ' . $e(!empty($field['item']) ? $field['item'] : 'Додати') . '</button>'
				. '</fieldset>';
		}

		switch ($field['type']) {
			case 'textarea':
				$control = '<textarea name="' . $name . '" id="' . $id . '" rows="3" class="form-control"' . $placeholder . '>' . $raw . '</textarea>';
				$help = '<p class="help-block">Enter — новий рядок.' . (!empty($field['help']) ? ' ' . $e($field['help']) : '') . '</p>';
				break;
			case 'rich':
				$control = '<textarea name="' . $name . '" id="' . $id . '" class="form-control" data-rich>' . $raw . '</textarea>';
				break;
			case 'image':
				$path = html_entity_decode((string)$value, ENT_QUOTES, 'UTF-8');
				$control = '<a href="" id="thumb-' . $id . '" data-toggle="image" class="img-thumbnail"><img src="' . $e($this->thumb($path)) . '" alt="" title="" data-placeholder="' . $e($this->model_tool_image->resize('no_image.png', 100, 100)) . '"></a>'
					. '<input type="hidden" name="' . $name . '" value="' . $e($path) . '" id="' . $id . '">';
				break;
			case 'icon':
				require_once(DIR_SYSTEM . 'library/tiarecolor/pages.php');
				$control = '<div class="tcp-icon"><span class="tcp-icon__preview"><svg aria-hidden="true"><use href="#i-' . $e((string)$value) . '"></use></svg></span>'
					. '<select name="' . $name . '" id="' . $id . '" class="form-control" data-icon><option value="">— без іконки —</option>';

				foreach (TiarecolorPages::icons() as $icon => $label) {
					$control .= '<option value="' . $e($icon) . '"' . ($icon === $value ? ' selected' : '') . '>' . $e($label) . '</option>';
				}

				$control .= '</select></div>';
				break;
			case 'topic':
				$control = '<select name="' . $name . '" id="' . $id . '" class="form-control" data-topic data-value="' . $raw . '"><option value="">—</option>';

				foreach ($this->pageTopics as $topic) {
					$control .= '<option value="' . $topic . '"' . ($topic === $value ? ' selected' : '') . '>' . $topic . '</option>';
				}

				$control .= '</select>';
				break;
			case 'link':
				$control = '<input type="text" name="' . $name . '" value="' . $raw . '" id="' . $id . '" class="form-control" placeholder="katalog або https://…">';
				$help = '<p class="help-block">Адреса сторінки сайту без домену (як у «SEO URL»: katalog, verifikatsiia) або повне посилання.' . (!empty($field['help']) ? ' ' . $e($field['help']) : '') . '</p>';
				break;
			default:
				$control = '<input type="text" name="' . $name . '" value="' . $raw . '" id="' . $id . '" class="form-control"' . $placeholder . ($field['key'] == 'name' && strpos($name, '[topics]') !== false ? ' data-topic-name' : '') . '>';
		}

		return '<div class="form-group"><label class="col-sm-2 control-label" for="' . $id . '">' . $e($field['label']) . '</label><div class="col-sm-10">' . $control . $help . '</div></div>';
	}

	private function pageItem($field, $row, $name, $level, $number) {
		return '<div class="panel panel-default tcp-item" data-item>'
			. '<div class="panel-heading"><span class="tcp-item__title">' . htmlspecialchars($field['item'], ENT_QUOTES, 'UTF-8') . ' <b data-num>' . $number . '</b></span>'
			. '<span class="tcp-item__tools">'
			. '<button type="button" class="btn btn-default btn-xs" data-up title="Вище"><i class="fa fa-arrow-up"></i></button> '
			. '<button type="button" class="btn btn-default btn-xs" data-down title="Нижче"><i class="fa fa-arrow-down"></i></button> '
			. '<button type="button" class="btn btn-danger btn-xs" data-remove title="Видалити"><i class="fa fa-trash-o"></i></button>'
			. '</span></div>'
			. '<div class="panel-body">' . $this->pageFields($field['fields'], $row, $name, $level) . '</div></div>';
	}

	/* Іконки для перегляду поруч зі списком: символи зі спрайтів теми на вітрині */
	private function pageSprite() {
		$theme = DIR_CATALOG . 'view/theme/tiarecolor/';
		$svg = (is_file($theme . 'assets/sprite-extra.svg') ? file_get_contents($theme . 'assets/sprite-extra.svg') : '')
			. (is_file($theme . 'template/common/header.twig') ? file_get_contents($theme . 'template/common/header.twig') : '');
		$out = '';

		foreach (array_keys(TiarecolorPages::icons()) as $icon) {
			if (preg_match('#<symbol[^>]*\bid="i-' . preg_quote($icon, '#') . '".*?</symbol>#s', $svg, $symbol)) {
				$out .= $symbol[0];
			}
		}

		return '<svg xmlns="http://www.w3.org/2000/svg" style="display:none">' . $out . '</svg>';
	}

	/* view/catalog/information_form/after — у статтях, вміст яких береться з полів теми, підказка над формою */
	public function infonotice(&$route, &$args, &$output) {
		if (!isset($this->request->get['information_id'])) {
			return;
		}

		$this->load->model('extension/module/tiarecolor');

		$settings = $this->upgrade($this->model_extension_module_tiarecolor->getSettings());
		$key = array_search((int)$this->request->get['information_id'], array_map('intval', (array)$settings['info']), true);
		$labels = $this->pages();

		if ($key === false || !isset($labels[$key])) {
			return;
		}

		$notice = '<div class="alert alert-info"><i class="fa fa-info-circle"></i> Вміст сторінки «' . htmlspecialchars($labels[$key], ENT_QUOTES, 'UTF-8') . '» на сайті береться з полів теми, а не з «Опису» нижче: '
			. '<a href="' . $this->link('extension/module/tiarecolor/page', 'key=' . $key) . '"><b>редагувати вміст</b></a>. Тут лишаються назва, SEO URL, мета-теги й статус.</div>';

		$output = preg_replace('#(<div class="panel-body">)#', '$1' . $notice, $output, 1);
	}

	/* ====================================================================== Блог: поля теми й підказки у формах (події admin/view/blog/…/after) */
	public function blognotice(&$route, &$args, &$output) {
		$tips = array(
			'blog/article_form' => '<b>Як оформити статтю (тема Tiarecolor) — HTML не потрібен, пишіть у полі «Текст статті»:</b><ul style="margin:6px 0 4px 18px;padding:0">'
				. '<li>розділи — «Стиль» → «Заголовок 2»: з них будується зміст ліворуч;</li>'
				. '<li>таблиця — кнопка «Таблиця», перший рядок стає шапкою;</li>'
				. '<li>фото — кнопка «Картинка» окремим абзацом; підпис — наступним абзацом курсивом;</li>'
				. '<li>цитата — «Стиль» → «Цитата», автор — останнім рядком «— Ім’я»;</li>'
				. '<li>абзац, що починається з «Порада:» (або «Важливо:», «Увага:», «Примітка:»), стає виділеним блоком;</li>'
				. '<li>відео — кнопка «Відео» (YouTube, Vimeo).</li></ul>'
				. 'Шрифти, розміри й кольори тема прибирає сама — текст можна вставляти з Word чи Google Docs. '
				. '«Підзаголовок», «Теги» й «Кнопка під статтею» — окремі поля нижче (мета-теги — лише для пошуковиків); обкладинка — «Зображення статті», '
				. 'рубрика — «Головна категорія», «Рекомендовані товари» й «Рекомендовані статті» — блоки «Товари зі статті» й «Читайте також».',
			'blog/category_form' => '<b>Рубрика блогу (тема Tiarecolor):</b> назва — заголовок сторінки й кнопка-рубрика над статтями, «Опис» — підзаголовок під заголовком.'
				. ' Над статтями показуються рубрики верхнього рівня в порядку сортування.',
			'blog/setting' => '<b>Для теми Tiarecolor:</b> «Назва» — заголовок сторінки блогу, «Підзаголовок сторінки» — текст під ним (мета-теги — лише для пошуковиків).'
				. ' «Кількість статей на вітрині» — 10: перша стаття велика, далі сітка 3×3. Відгуки до статей тема не показує.'
		);

		if (!isset($tips[$route])) {
			return;
		}

		$notice = '<div class="alert alert-info"><i class="fa fa-info-circle"></i> ' . $tips[$route] . '</div>';
		$output = preg_replace('#(<div class="panel-body">)#', '$1' . $notice, $output, 1);

		if ($route == 'blog/article_form') {
			$output = $this->articleFields($output);
		} elseif ($route == 'blog/setting') {
			$output = $this->blogSubField($output);
		}
	}

	/* ====================================================================== Великі форми: понад max_input_vars полів (admin/view/javascript/tiarecolor/forms.js) */
	// view/common/header/before
	public function adminhead(&$route, &$data) {
		$file = 'view/javascript/tiarecolor/forms.js';
		$data['scripts'][] = $file . '?v=' . (int)@filemtime(DIR_APPLICATION . $file);

		// панель стану й список замовлень: заодно перевіряємо незавершені онлайн-оплати (сповіщення сервісу могло не дійти)
		$page = isset($this->request->get['route']) ? $this->request->get['route'] : '';

		if ($this->config->get('payment_tiarecolor_card_service') && in_array($page, array('sale/order', 'common/dashboard'))) {
			require_once(DIR_SYSTEM . 'library/tiarecolor/pay.php');

			$file = 'view/javascript/tiarecolor/pending.js';
			$url = ($this->request->server['HTTPS'] ? HTTPS_CATALOG : HTTP_CATALOG) . 'index.php?route=extension/payment/tiarecolor_card/pending&key=' . TiarecolorPay::sign($this->config, 0);
			$data['scripts'][] = $file . '?v=' . (int)@filemtime(DIR_APPLICATION . $file) . '&u=' . rawurlencode($url);
		}
	}

	// controller/*/before — поле tc_packed (JSON з пар «назва, значення») → звичайний POST
	public function unpack(&$route, &$args) {
		if (!isset($this->request->post['tc_packed'])) {
			return null;
		}

		$pairs = json_decode(htmlspecialchars_decode((string)$this->request->post['tc_packed'], ENT_COMPAT), true);
		unset($this->request->post['tc_packed']);

		if (!is_array($pairs)) {
			return null;
		}

		$post = array();

		foreach ($pairs as $pair) {
			if (!is_array($pair) || count($pair) != 2 || !is_string($pair[0]) || !preg_match('/^([^\[]+)((?:\[[^\]]*\])*)$/', $pair[0], $m)) {
				continue;
			}

			preg_match_all('/\[([^\]]*)\]/', $m[2], $keys);
			$name = strtr($m[1], '. ', '__');

			if (!isset($post[$name])) {
				$post[$name] = null;
			}

			$ref = &$post[$name];

			foreach ($keys[1] as $key) {
				if (!is_array($ref)) {
					$ref = array();
				}

				if ($key === '') {
					$ref[] = null;
					end($ref);
					$key = key($ref);
				} elseif (!isset($ref[$key])) {
					$ref[$key] = null;
				}

				$ref = &$ref[$key];
			}

			$ref = (string)$pair[1];
			unset($ref);
		}

		$this->request->post = array_merge($this->request->post, $this->request->clean($post));

		return null;
	}

	/* ====================================================================== Товар: поля теми (admin/controller/extension/tiarecolor/product.php) */
	// view/catalog/product_form/before
	public function productformbefore(&$route, &$data) {
		$this->sub('product', 'before', array(&$route, &$data));
	}

	// view/catalog/product_form/after
	public function productform(&$route, &$args, &$output) {
		$this->sub('product', 'form', array(&$route, &$args, &$output));
	}

	// model/catalog/product/{add,edit,delete}Product/after
	public function productsave(&$route, &$args, &$output) {
		$this->sub('product', 'save', array(&$route, &$args, &$output));
		$this->seosave($route, $args, $output);
	}

	// model/catalog/{category,manufacturer,information}/{add,edit}…/after, model/blog/category/{add,edit}Category/after; товари й статті блогу — з productsave і blogsave.
	// Порожня SEO-адреса складається з назви: сторінка одразу має ЧПУ, у вкладку SEO можна не заходити. Заповнена адреса не змінюється.
	public function seosave(&$route, &$args, &$output) {
		if (!preg_match('#(catalog|blog)/(product|category|manufacturer|information|article)/(add|edit)(Product|Category|Manufacturer|Information|Article)$#', $route, $m)) {
			return;
		}

		$add = $m[3] == 'add';
		$id = $add ? (int)$output : (isset($args[0]) ? (int)$args[0] : 0);
		$data = $add ? (isset($args[0]) ? $args[0] : array()) : (isset($args[1]) ? $args[1] : array());

		if (!$id || !is_array($data)) {
			return;
		}

		$language_id = (int)$this->config->get('config_language_id');
		$text = isset($data[$m[2] . '_description']) && is_array($data[$m[2] . '_description']) ? $data[$m[2] . '_description'] : array();
		$text = isset($text[$language_id]) ? $text[$language_id] : (array)reset($text);
		$name = $m[2] == 'manufacturer' && isset($data['name']) ? $data['name'] : (isset($text['name']) ? $text['name'] : (isset($text['title']) ? $text['title'] : ''));
		$query = ($m[1] == 'blog' && $m[2] == 'category' ? 'blog_category' : $m[2]) . '_id=' . $id;

		if ($this->db->query("SELECT 1 FROM `" . DB_PREFIX . "seo_url` WHERE query = '" . $this->db->escape($query) . "' AND keyword <> '' LIMIT 1")->num_rows) {
			return;
		}

		require_once DIR_SYSTEM . 'library/tiarecolor/prose.php';

		$slug = TiarecolorProse::slug(html_entity_decode((string)$name, ENT_QUOTES, 'UTF-8'));

		if ($slug === '') {
			return;
		}

		$slug = $query == 'blog_category_id=' . $id ? 'blog-' . $slug : $slug;   // рубрики блогу не збігаються з категоріями товарів
		$keyword = $slug;

		for ($n = 2; $this->db->query("SELECT 1 FROM `" . DB_PREFIX . "seo_url` WHERE keyword = '" . $this->db->escape($keyword) . "' LIMIT 1")->num_rows; $n++) {
			$keyword = $slug . '-' . $n;
		}

		$this->db->query("DELETE FROM `" . DB_PREFIX . "seo_url` WHERE query = '" . $this->db->escape($query) . "' AND store_id = '0' AND language_id = '" . $language_id . "'");
		$this->db->query("INSERT INTO `" . DB_PREFIX . "seo_url` SET store_id = '0', language_id = '" . $language_id . "', query = '" . $this->db->escape($query) . "', keyword = '" . $this->db->escape($keyword) . "'");
		$this->cache->delete('seopro');
	}

	/* ====================================================================== Окремі сторінки: відео, реферали, підписники, документи майстрів */
	public function videos() {
		$this->sub('video', 'index');
	}

	public function excelprices() {
		$this->sub('goods', 'prices');
	}

	public function excelrate() {
		$this->sub('goods', 'rate');
	}

	public function excelphotos() {
		$this->sub('goods', 'photos');
	}

	public function video() {
		$this->sub('video', 'form');
	}

	public function videoupload() {
		$this->sub('video', 'upload');
	}

	public function videodelete() {
		$this->sub('video', 'delete');
	}

	public function referrals() {
		$this->sub('people', 'referrals');
	}

	public function subscribers() {
		$this->sub('people', 'subscribers');
	}

	public function document() {
		$this->sub('people', 'document');
	}

	/* «Пошук на сайті»: що шукають і чого не знаходять */
	public function search() {
		$this->sub('search', 'index');
	}

	/* «Нова Пошта»: підказки міст і відділень, накладна зі сторінки замовлення */
	public function npfind() {
		$this->sub('order', 'find');
	}

	public function orderdoc() {
		$this->sub('order', 'create');
	}

	public function orderdocremove() {
		$this->sub('order', 'remove');
	}

	public function orderdocpdf() {
		$this->sub('order', 'pdf');
	}

	// ці контролери — частини модуля: права перевіряються за маршрутом extension/module/tiarecolor
	private function sub($name, $method, $args = array()) {
		static $loaded = array();

		if (!isset($loaded[$name])) {
			require_once(DIR_APPLICATION . 'controller/extension/tiarecolor/' . $name . '.php');
			$class = 'ControllerExtensionTiarecolor' . ucfirst($name);
			$loaded[$name] = new $class($this->registry);
		}

		return call_user_func_array(array($loaded[$name], $method), $args);
	}

	/* Поля теми у формі статті: «Підзаголовок» під назвою; «Теги» й «Кнопка під статтею» під текстом */
	private function articleFields($output) {
		$saved = array();
		$article_id = isset($this->request->get['article_id']) ? (int)$this->request->get['article_id'] : 0;

		if ($article_id && $this->articleTable()) {
			foreach ($this->db->query("SELECT * FROM `" . DB_PREFIX . "tiarecolor_article` WHERE `article_id` = '" . $article_id . "'")->rows as $row) {
				$saved[(int)$row['language_id']] = $row;
			}
		}

		$post = isset($this->request->post['article_description']) ? (array)$this->request->post['article_description'] : array();

		// значення вже в HTML-сутностях (як усі поля форм OpenCart) — виводимо без повторного кодування
		$value = function ($language_id, $key) use ($saved, $post) {
			if (isset($post[$language_id]['tc_' . $key])) {
				return (string)$post[$language_id]['tc_' . $key];
			}

			return isset($saved[$language_id][$key]) ? (string)$saved[$language_id][$key] : '';
		};

		$output = preg_replace_callback('#(name="article_description\[(\d+)\]\[name\]".*?)(<div class="form-group">)#s', function ($m) use ($value) {
			$l = (int)$m[2];

			return $m[1] . '<div class="form-group">
                    <label class="col-sm-2 control-label" for="input-tc-lead' . $l . '">Підзаголовок</label>
                    <div class="col-sm-10">
                      <textarea name="article_description[' . $l . '][tc_lead]" rows="3" placeholder="Одне-два речення про що стаття" id="input-tc-lead' . $l . '" class="form-control">' . $value($l, 'lead') . '</textarea>
                      <p class="help-block">Текст під назвою статті й анонс у картці блогу. На мета-теги не впливає.</p>
                    </div>
                  </div>
' . $m[3];
		}, $output);

		$output = preg_replace_callback('#(name="article_description\[(\d+)\]\[description\]".*?</textarea>\s*</div>\s*</div>)#s', function ($m) use ($value) {
			$l = (int)$m[2];

			return $m[1] . '
                  <div class="form-group">
                    <label class="col-sm-2 control-label" for="input-tc-tags' . $l . '">Теги</label>
                    <div class="col-sm-10">
                      <input type="text" name="article_description[' . $l . '][tc_tags]" value="' . $value($l, 'tags') . '" placeholder="окисник, фарбування, сивина" id="input-tc-tags' . $l . '" class="form-control" />
                      <p class="help-block">Через кому. Показуються внизу статті й ведуть на пошук товарів.</p>
                    </div>
                  </div>
                  <div class="form-group">
                    <label class="col-sm-2 control-label" for="input-tc-cta-text' . $l . '">Кнопка під статтею</label>
                    <div class="col-sm-5">
                      <input type="text" name="article_description[' . $l . '][tc_cta_text]" value="' . $value($l, 'cta_text') . '" placeholder="Текст: Підібрати окисник у каталозі" id="input-tc-cta-text' . $l . '" class="form-control" />
                    </div>
                    <div class="col-sm-5">
                      <input type="text" name="article_description[' . $l . '][tc_cta_link]" value="' . $value($l, 'cta_link') . '" placeholder="Посилання: /okysnyky або https://…" class="form-control" />
                    </div>
                    <div class="col-sm-10 col-sm-offset-2"><p class="help-block">Чорна кнопка після тексту статті. Без посилання кнопки немає.</p></div>
                  </div>';
		}, $output);

		return $output;
	}

	/* Блог → Налаштування: «Підзаголовок сторінки» (configblog_tc_sub, зберігається разом з налаштуваннями блогу) */
	private function blogSubField($output) {
		$sub = isset($this->request->post['configblog_tc_sub']) ? (string)$this->request->post['configblog_tc_sub'] : (string)$this->config->get('configblog_tc_sub');

		$field = '<div class="form-group">
                  <label class="col-sm-2 control-label" for="input-tc-sub">Підзаголовок сторінки</label>
                  <div class="col-sm-10">
                    <textarea name="configblog_tc_sub" rows="3" placeholder="Текст під заголовком сторінки блогу" id="input-tc-sub" class="form-control">' . $sub . '</textarea>
                    <p class="help-block">Тема Tiarecolor: текст під заголовком сторінки блогу. На мета-теги не впливає.</p>
                  </div>
                </div>
				';

		return preg_replace('#(<div class="form-group">\s*<label class="col-sm-2 control-label" for="input-meta-description">)#', $field . '$1', $output, 1);
	}

	/* Збереження полів теми (події admin/model/blog/article/addArticle|editArticle|deleteArticle/after) */
	public function blogsave(&$route, &$args, &$output) {
		$this->seosave($route, $args, $output);

		if (!$this->articleTable()) {
			return;
		}

		if (strpos($route, 'deleteArticle') !== false) {
			$this->db->query("DELETE FROM `" . DB_PREFIX . "tiarecolor_article` WHERE `article_id` = '" . (int)$args[0] . "'");

			return;
		}

		if (strpos($route, 'addArticle') !== false) {
			$article_id = (int)$output;
			$data = isset($args[0]) ? $args[0] : array();
		} else {
			$article_id = isset($args[0]) ? (int)$args[0] : 0;
			$data = isset($args[1]) ? $args[1] : array();
		}

		if (!$article_id || empty($data['article_description'])) {
			return;
		}

		foreach ((array)$data['article_description'] as $language_id => $value) {
			// форма без полів теми (наприклад, збережена до оновлення файлів) — нічого не стираємо
			if (!is_array($value) || !array_key_exists('tc_lead', $value)) {
				continue;
			}

			$field = function ($key, $limit) use ($value) {
				return $this->db->escape(utf8_substr(trim(isset($value['tc_' . $key]) ? (string)$value['tc_' . $key] : ''), 0, $limit));
			};

			$this->db->query("REPLACE INTO `" . DB_PREFIX . "tiarecolor_article` SET `article_id` = '" . $article_id . "', `language_id` = '" . (int)$language_id . "', `lead` = '" . $field('lead', 2000) . "', `tags` = '" . $field('tags', 500) . "', `cta_text` = '" . $field('cta_text', 255) . "', `cta_link` = '" . $field('cta_link', 500) . "'");
		}
	}

	private function articleTable() {
		static $exists = null;

		if ($exists === null) {
			$exists = (bool)$this->db->query("SHOW TABLES LIKE '" . DB_PREFIX . "tiarecolor_article'")->num_rows;
		}

		return $exists;
	}

	/* ====================================================================== Каталог → «Товари в Excel» */
	public function excel() {
		$this->load->language('extension/module/tiarecolor');
		$this->document->setTitle('Товари в Excel');

		require_once(DIR_SYSTEM . 'library/tiarecolor/xlsx.php');

		$data['report'] = null;
		$data['error'] = '';
		$data['zip'] = TiarecolorXlsx::available();

		if ($this->request->server['REQUEST_METHOD'] == 'POST') {
			$file = isset($this->request->files['file']) ? $this->request->files['file'] : null;
			$name = $file ? (string)$file['name'] : '';
			$ext = utf8_strtolower(pathinfo($name, PATHINFO_EXTENSION));

			if (!$this->user->hasPermission('modify', 'extension/module/tiarecolor')) {
				$data['error'] = 'Немає прав на зміну товарів (Система → Користувачі → Групи користувачів → «extension/module/tiarecolor»).';
			} elseif (!$file || $file['error'] == UPLOAD_ERR_NO_FILE) {
				$data['error'] = 'Виберіть файл.';
			} elseif ($file['error'] != UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
				$data['error'] = 'Файл не завантажився (код ' . (int)$file['error'] . '). Можливо, він завеликий для налаштувань хостингу.';
			} elseif (!in_array($ext, array('xlsx', 'csv'), true)) {
				$data['error'] = 'Потрібен файл .xlsx (Excel) або .csv. Старий формат .xls збережіть як «Книга Excel (*.xlsx)».';
			} elseif ($ext == 'xlsx' && !$data['zip']) {
				$data['error'] = 'На хостингу немає PHP-розширення zip — збережіть таблицю як CSV (UTF-8) або попросіть хостинг увімкнути zip.';
			} else {
				try {
					@set_time_limit(300);
					$rows = $ext == 'csv' ? TiarecolorXlsx::readCsv($file['tmp_name']) : TiarecolorXlsx::read($file['tmp_name']);
					$this->load->model('extension/module/tiarecolor_excel');
					$data['report'] = $this->model_extension_module_tiarecolor_excel->import($rows, !empty($this->request->post['dry']), array(
						'quantity' => isset($this->request->post['quantity']) ? max(0, (int)$this->request->post['quantity']) : 0,
						'fresh'    => !empty($this->request->post['fresh'])
					));
					$data['report']['file'] = $name;
					$data['report']['new_more'] = max(0, count($data['report']['new']) - 60);

					foreach (array_slice($data['report']['new'], 0, 60) as $i => $row) {
						$data['report']['new'][$i]['href'] = $this->link('catalog/product/edit', 'product_id=' . $row['product_id']);
					}

					$data['report']['new'] = array_slice($data['report']['new'], 0, 60);
					$data['report']['more'] = max(0, count($data['report']['errors']) + count($data['report']['warnings']) - 300);
					$data['report']['errors'] = array_slice($data['report']['errors'], 0, 150);
					$data['report']['warnings'] = array_slice($data['report']['warnings'], 0, 150);
				} catch (Exception $e) {
					$data['error'] = $e->getMessage();
				}
			}
		}

		$this->load->model('extension/module/tiarecolor_excel');
		$data['columns'] = array();

		foreach (ModelExtensionModuleTiarecolorExcel::$columns as $key => $column) {
			$data['columns'][$key] = $column[0];
		}

		$data['goods'] = $this->sub('goods', 'data');
		$data['post'] = array('quantity' => isset($this->request->post['quantity']) ? (int)$this->request->post['quantity'] : 100, 'fresh' => !empty($this->request->post['fresh']), 'dry' => $this->request->server['REQUEST_METHOD'] != 'POST' || !empty($this->request->post['dry']));
		$data['prices_url'] = str_replace('&amp;', '&', $this->link('extension/module/tiarecolor/excelprices'));
		$data['rate_url'] = str_replace('&amp;', '&', $this->link('extension/module/tiarecolor/excelrate'));
		$data['photos_url'] = str_replace('&amp;', '&', $this->link('extension/module/tiarecolor/excelphotos'));
		$data['chunk'] = 1048576;

		// частина файлу має пролазити в обмеження хостингу
		foreach (array('upload_max_filesize', 'post_max_size') as $limit) {
			if (preg_match('/^(\d+)\s*([kmg]?)/i', (string)ini_get($limit), $m) && $m[1] > 0) {
				$data['chunk'] = min($data['chunk'], max(131072, (int)($m[1] * array('' => 1, 'k' => 1024, 'm' => 1048576, 'g' => 1073741824)[strtolower($m[2])] * 0.8)));
			}
		}

		$data['total'] = (int)$this->db->query("SELECT COUNT(*) AS total FROM `" . DB_PREFIX . "product`")->row['total'];
		$data['export'] = $this->link('extension/module/tiarecolor/excelexport');
		$data['action'] = $this->link('extension/module/tiarecolor/excel');
		$data['products'] = $this->link('catalog/product');
		$data['can_modify'] = $this->user->hasPermission('modify', 'extension/module/tiarecolor');

		$data['breadcrumbs'] = array(
			array('text' => $this->language->get('text_home'), 'href' => $this->link('common/dashboard')),
			array('text' => 'Товари в Excel', 'href' => $this->link('extension/module/tiarecolor/excel'))
		);

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('extension/module/tiarecolor_excel', $data));
	}

	public function excelexport() {
		require_once(DIR_SYSTEM . 'library/tiarecolor/xlsx.php');

		if (!TiarecolorXlsx::available()) {
			$this->response->redirect($this->link('extension/module/tiarecolor/excel'));

			return;
		}

		$this->load->model('extension/module/tiarecolor_excel');

		$file = tempnam(DIR_CACHE, 'tcx');

		try {
			@set_time_limit(300);
			$this->model_extension_module_tiarecolor_excel->export($file);
			$content = file_get_contents($file);
		} finally {
			@unlink($file);
		}

		$this->response->addHeader('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
		$this->response->addHeader('Content-Disposition: attachment; filename="tiarecolor-tovary-' . date('Y-m-d') . '.xlsx"');
		$this->response->addHeader('Content-Length: ' . strlen($content));
		$this->response->addHeader('Cache-Control: no-store');
		$this->response->setOutput($content);
	}

	/* ====================================================================== Заявки майстрів */
	public function masters() {
		$this->load->language('extension/module/tiarecolor');
		$this->load->model('extension/module/tiarecolor');

		$this->document->setTitle($this->language->get('heading_masters'));

		$m = $this->model_extension_module_tiarecolor;
		$m->createTable();
		$m->migrateLegacy();

		$settings = $this->upgrade($m->getSettings());
		$master_group_id = (int)$settings['master_group_id'];

		$filter = isset($this->request->get['filter_status']) && in_array($this->request->get['filter_status'], array('wait', 'rejected', 'ok', 'all')) ? $this->request->get['filter_status'] : 'wait';
		$page = isset($this->request->get['page']) ? max(1, (int)$this->request->get['page']) : 1;
		$limit = 20;

		$data['filters'] = array();

		foreach (array('wait' => 'На перевірці', 'rejected' => 'Відхилені', 'ok' => 'Підтверджені', 'all' => 'Усі') as $key => $label) {
			$data['filters'][] = array(
				'key'    => $key,
				'label'  => $label,
				'total'  => $m->getTotalRequests($key, $master_group_id),
				'href'   => $this->link('extension/module/tiarecolor/masters', 'filter_status=' . $key),
				'active' => $key == $filter
			);
		}

		$data['requests'] = array();

		foreach ($m->getRequests($filter, $master_group_id, ($page - 1) * $limit, $limit) as $row) {
			$request = json_decode($row['data'], true);
			$request = is_array($request) ? $request : array();

			$files = array();

			foreach (isset($request['files']) ? (array)$request['files'] : array() as $file) {
				if (!empty($file['code'])) {
					$files[] = array(
						'name'     => $file['name'],
						'image'    => (bool)preg_match('/\.(jpe?g|png)$/i', html_entity_decode($file['name'], ENT_QUOTES, 'UTF-8')),
						'href'     => $this->link('extension/module/tiarecolor/document', 'code=' . urlencode($file['code'])),
						'download' => $this->link('tool/upload/download', 'code=' . urlencode($file['code']))
					);
				}
			}

			$status = $row['customer_group_id'] == $master_group_id ? 'ok' : $row['status'];

			$data['requests'][] = array(
				'customer_id' => $row['customer_id'],
				'customer'    => trim($row['firstname'] . ' ' . $row['lastname']),
				'customer_href' => $this->link('customer/customer/edit', 'customer_id=' . $row['customer_id']),
				'email'       => $row['email'],
				'name'        => isset($request['name']) ? $request['name'] : '',
				'phone'       => isset($request['phone']) ? $request['phone'] : $row['telephone'],
				'salon'       => isset($request['salon']) ? $request['salon'] : '',
				'address'     => isset($request['address']) ? $request['address'] : '',
				'files'       => $files,
				'group'       => $row['customer_group'],
				'status'      => $status,
				'reason'      => $row['reason'],
				'date_added'  => date('d.m.Y H:i', strtotime($row['date_added'])),
				'date_modified' => date('d.m.Y H:i', strtotime($row['date_modified']))
			);
		}

		$total = $m->getTotalRequests($filter, $master_group_id);

		$pagination = new Pagination();
		$pagination->total = $total;
		$pagination->page = $page;
		$pagination->limit = $limit;
		$pagination->url = $this->link('extension/module/tiarecolor/masters', 'filter_status=' . $filter . '&page={page}');

		$data['pagination'] = $pagination->render();
		$data['results'] = sprintf($this->language->get('text_pagination'), ($total) ? (($page - 1) * $limit) + 1 : 0, ((($page - 1) * $limit) > ($total - $limit)) ? $total : ((($page - 1) * $limit) + $limit), $total, ceil($total / $limit));

		$data['approve'] = $this->link('extension/module/tiarecolor/approve');
		$data['reject'] = $this->link('extension/module/tiarecolor/reject');
		$data['delete'] = $this->link('extension/module/tiarecolor/delete');
		$data['settings'] = $this->link('extension/module/tiarecolor', 'tab=tab-masters');
		$data['master_group'] = '';

		$this->load->model('customer/customer_group');
		$group = $this->model_customer_customer_group->getCustomerGroup($master_group_id);
		$data['master_group'] = $group ? $group['name'] : '';

		$data['breadcrumbs'] = array(
			array('text' => $this->language->get('text_home'), 'href' => $this->link('common/dashboard')),
			array('text' => $this->language->get('heading_masters'), 'href' => $this->link('extension/module/tiarecolor/masters'))
		);

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('extension/module/tiarecolor_masters', $data));
	}

	private function decide($action) {
		$this->load->language('extension/module/tiarecolor');
		$this->load->model('extension/module/tiarecolor');

		$json = array();
		$customer_id = isset($this->request->post['customer_id']) ? (int)$this->request->post['customer_id'] : 0;

		if (!$this->user->hasPermission('modify', 'extension/module/tiarecolor')) {
			$json['error'] = $this->language->get('error_permission');
		} elseif ($this->request->server['REQUEST_METHOD'] != 'POST' || !$customer_id) {
			$json['error'] = $this->language->get('error_request');
		}

		$m = $this->model_extension_module_tiarecolor;
		$request = !$json ? $m->getRequest($customer_id) : array();

		if (!$json && !$request) {
			$json['error'] = $this->language->get('error_request');
		}

		$reason = isset($this->request->post['reason']) ? trim($this->request->post['reason']) : '';

		if (!$json && $action == 'reject' && utf8_strlen($reason) < 3) {
			$json['error'] = $this->language->get('error_reason');
		}

		if (!$json) {
			$settings = $this->upgrade($m->getSettings());
			$notify = !empty($this->request->post['notify']);

			if ($action == 'approve') {
				$m->approve($customer_id, $settings['master_group_id']);
				$json['success'] = $this->language->get('text_approved');

				if ($notify) {
					$this->notify($request, 'approve', '');
				}
			} elseif ($action == 'reject') {
				$m->reject($customer_id, $reason, (int)$this->config->get('config_customer_group_id') ?: 1);
				$json['success'] = $this->language->get('text_rejected');

				if ($notify) {
					$this->notify($request, 'reject', $reason);
				}
			} else {
				$m->deleteRequest($customer_id);
				$json['success'] = $this->language->get('text_deleted');
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function approve() {
		$this->decide('approve');
	}

	public function reject() {
		$this->decide('reject');
	}

	public function delete() {
		$this->decide('delete');
	}

	// лист покупцю про рішення (оформлення сайту — system/library/tiarecolor/mail.php)
	private function notify($request, $action, $reason) {
		require_once(DIR_SYSTEM . 'library/tiarecolor/mail.php');

		$m = TiarecolorMail::styles();
		$settings = $this->upgrade($this->model_extension_module_tiarecolor->getSettings());
		$brand = TiarecolorMail::brand($settings, $this->config->get('config_name'), $this->config->get('config_secure') ? HTTPS_CATALOG : HTTP_CATALOG);
		$url = $brand['url'] . 'index.php?route=extension/tiarecolor/account/verify';
		$e = function ($value) {
			return htmlspecialchars(html_entity_decode($value, ENT_QUOTES, 'UTF-8'), ENT_QUOTES, 'UTF-8');
		};
		$name = $e($request['firstname']);

		if ($action == 'approve') {
			$subject = 'Статус майстра підтверджено';
			$body  = '<p style="' . $m['label'] . '">Верифікація майстра</p>';
			$body .= '<h1 class="tc-h1" style="' . $m['h1'] . '">Статус майстра підтверджено</h1>';
			$body .= '<p style="' . $m['p'] . '">' . $name . ', вітаємо! Тепер у каталозі й кошику діють ціни майстра' . (!empty($settings['discount_status']) ? ', а в кабінеті — накопичувальна знижка для майстрів' : '') . '.</p>';
			$body .= '<p style="margin:26px 0 6px;text-align:center;"><a class="tc-btn" href="' . $e($brand['links']['account']) . '" style="' . $m['btn'] . '">Перейти в кабінет</a></p>';
		} else {
			$subject = 'Заявку на статус майстра відхилено';
			$body  = '<p style="' . $m['label'] . '">Верифікація майстра</p>';
			$body .= '<h1 class="tc-h1" style="' . $m['h1'] . '">Заявку відхилено</h1>';
			$body .= '<p style="' . $m['p'] . '">' . $name . ', на жаль, ми не змогли підтвердити статус майстра.</p>';
			$body .= '<div style="' . $m['note'] . '"><b>Причина:</b><br>' . nl2br($e($reason), false) . '</div>';
			$body .= '<p style="' . $m['p'] . '">Виправте дані й подайте заявку повторно — це займе кілька хвилин.</p>';
			$body .= '<p style="margin:26px 0 6px;text-align:center;"><a class="tc-btn" href="' . $e($url) . '" style="' . $m['btn'] . '">Подати заявку повторно</a></p>';
		}

		try {
			TiarecolorMail::send($this->config, $request['email'], $subject, TiarecolorMail::layout($brand, $subject, $body, $action == 'approve' ? 'Ціни майстра вже діють у каталозі та кошику.' : 'Подайте заявку повторно з виправленими даними.'));
		} catch (Exception $e) {
			$this->log->write('Tiarecolor: лист покупцю не надіслано — ' . $e->getMessage());
		}
	}

	/* ====================================================================== Меню адмінки (подія) */
	public function menu(&$route, &$data) {
		if (!$this->user->hasPermission('access', 'extension/module/tiarecolor') || empty($data['menus'])) {
			return;
		}

		$wait = 0;

		try {
			$this->load->model('extension/module/tiarecolor');
			$m = $this->model_extension_module_tiarecolor;
			$this->orderEvent();
			$settings = $this->upgrade($m->getSettings());
			$wait = $m->getTotalRequests('wait', $settings['master_group_id']);
		} catch (Exception $e) {
			$wait = 0;
		}

		foreach ($data['menus'] as &$menu) {
			if ($menu['id'] == 'menu-catalog') {
				$menu['children'][] = array('name' => 'Товари в Excel', 'href' => $this->link('extension/module/tiarecolor/excel'), 'children' => array());
				$menu['children'][] = array('name' => 'Відео', 'href' => $this->link('extension/module/tiarecolor/videos'), 'children' => array());
				$menu['children'][] = array('name' => 'Пошук на сайті', 'href' => $this->link('extension/module/tiarecolor/search'), 'children' => array());
			}

			if ($menu['id'] == 'menu-design') {
				array_unshift($menu['children'], array('name' => 'Тема Tiarecolor', 'href' => $this->link('extension/module/tiarecolor'), 'children' => array()));
			}

			if ($menu['id'] == 'menu-customer') {
				$menu['children'][] = array(
					'name' => 'Заявки майстрів' . ($wait ? ' <span class="label label-danger">' . $wait . '</span>' : ''),
					'href' => $this->link('extension/module/tiarecolor/masters'),
					'children' => array()
				);
				$menu['children'][] = array('name' => 'Реферальна програма', 'href' => $this->link('extension/module/tiarecolor/referrals'), 'children' => array());
				$menu['children'][] = array('name' => 'Підписники розсилки', 'href' => $this->link('extension/module/tiarecolor/subscribers'), 'children' => array());
			}

			// налаштування оплати й доставки — без пошуку в «Розширеннях»
			if ($menu['id'] == 'menu-system') {
				foreach (array('extension/shipping/tiarecolor_np' => 'Нова Пошта', 'extension/payment/tiarecolor_card' => 'Онлайн-оплата') as $page => $name) {
					if ($this->user->hasPermission('access', $page)) {
						array_unshift($menu['children'], array('name' => $name, 'href' => $this->link($page), 'children' => array()));
					}
				}
			}
		}

		unset($menu);
	}

	/* Файли оновили, а update-17.sql не виконали: подія для сторінки замовлення додається сама, перше ж відкриття вже з панелями */
	private function orderEvent() {
		if (!isset($this->request->get['route']) || strpos($this->request->get['route'], 'sale/order') !== 0) {
			return;
		}

		if (!$this->db->query("SELECT 1 FROM `" . DB_PREFIX . "event` WHERE action = 'extension/tiarecolor/order/panel' LIMIT 1")->num_rows) {
			$this->db->query("INSERT INTO `" . DB_PREFIX . "event` SET code = 'tiarecolor_admin', `trigger` = 'admin/view/sale/order_info/after', action = 'extension/tiarecolor/order/panel', status = '1', sort_order = '0'");
			$this->event->register('view/sale/order_info/after', new Action('extension/tiarecolor/order/panel'));
		}
	}

	/* ====================================================================== Встановлення */
	public function install() {
		$this->load->model('extension/module/tiarecolor');
		$this->load->model('setting/setting');

		$this->model_extension_module_tiarecolor->createTable();
		$this->model_extension_module_tiarecolor->addEvents();
		$this->model_setting_setting->editSetting('module_tiarecolor', array('module_tiarecolor_status' => 1));
	}

	public function uninstall() {
		// налаштування теми (code tiarecolor_theme) і заявки лишаються — тема продовжує працювати
		$this->load->model('extension/module/tiarecolor');
		$this->model_extension_module_tiarecolor->deleteEvents();
	}
}
