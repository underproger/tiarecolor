<?php
/**
 * Tiarecolor — налаштування теми (Розширення → Модулі → «Tiarecolor — налаштування теми», або Дизайн → «Тема Tiarecolor»)
 * і заявки майстрів (Покупці → «Заявки майстрів»).
 *
 *   extension/module/tiarecolor          — форма налаштувань (вкладки: контакти, головна, каталог і меню, сторінки, майстри)
 *   extension/module/tiarecolor/masters  — список заявок на статус майстра
 *   extension/module/tiarecolor/approve  — POST: підтвердити (група «Майстер / салон») + лист покупцю
 *   extension/module/tiarecolor/reject   — POST: відхилити з причиною + лист покупцю
 *   extension/module/tiarecolor/delete   — POST: видалити заявку
 *   extension/module/tiarecolor/menu     — подія admin/view/common/column_left/before: пункти меню
 */
class ControllerExtensionModuleTiarecolor extends Controller {
	private $error = array();

	// значення за замовчуванням — ті самі, що й у catalog/model/extension/tiarecolor/theme.php
	private function defaults() {
		return array(
			'phones'        => array(),
			'email'         => '',
			'schedule'      => '',
			'topbar'        => '',
			'messengers'    => array(),
			'socials'       => array(),
			'hero'          => array(),
			'marquee'       => array(),
			'tiles'         => array(),
			'promo'         => array('image' => '', 'href' => '', 'alt' => ''),
			'verify_image'  => '',
			'instagram_tag' => '',
			'instagram'     => array(),
			'home_seo_title' => '',
			'home_seo_text'  => '',
			'free_shipping' => 2000,
			'new_days'      => 60,
			'hits'          => array(),
			'ready'         => array(),
			'menu_promos'   => array(
				array('image' => 'catalog/tiarecolor/menu/banner-hair-type.webp', 'href' => '', 'alt' => 'Готові рішення: підбір за типом волосся'),
				array('image' => 'catalog/tiarecolor/menu/banner-sale.webp', 'href' => '', 'alt' => 'Акції тижня')
			),
			'brand_sizes'   => array(),
			'info'          => array('about' => 1, 'delivery' => 2, 'returns' => 3, 'faq' => 4, 'loyalty' => 5, 'masters' => 6, 'offer' => 7, 'privacy' => 8),
			'master_group_id' => 2,
			'referral_commission' => 10
		);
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
			$settings = array_replace($saved, $this->collect());

			$m->saveSettings($settings);

			$old = isset($saved['referral_commission']) ? (float)$saved['referral_commission'] : null;

			if ($old === null || $old != (float)$settings['referral_commission']) {
				$m->updateMasterCommission($settings['master_group_id'], $settings['referral_commission']);
			}

			$this->session->data['success'] = $this->language->get('text_success');

			$tab = isset($this->request->post['tab']) && preg_match('/^[a-z\-]+$/', $this->request->post['tab']) ? $this->request->post['tab'] : '';

			$this->response->redirect($this->link('extension/module/tiarecolor', $tab ? 'tab=' . $tab : ''));
		}

		$s = array_replace($this->defaults(), $saved);

		if ($this->request->server['REQUEST_METHOD'] == 'POST') {
			// помилка перевірки — показуємо те, що ввели
			$s = array_replace($s, $this->collect());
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

		foreach (array('instagram' => 'Instagram', 'facebook' => 'Facebook', 'tiktok' => 'TikTok', 'youtube' => 'YouTube', 'telegram' => 'Telegram-канал') as $key => $label) {
			$data['socials'][] = array('key' => $key, 'label' => $label, 'value' => isset($s['socials'][$key]) ? $s['socials'][$key] : '');
		}

		// головна
		$data['hero'] = array();

		foreach ((array)$s['hero'] as $slide) {
			$slide = array_replace(array('image' => '', 'title' => '', 'script' => '', 'script_alt' => '', 'text' => '', 'button' => '', 'href' => ''), (array)$slide);
			$slide['thumb'] = $this->thumb($slide['image']);
			$slide['script_thumb'] = $this->thumb($slide['script']);
			$data['hero'][] = $slide;
		}

		$data['marquee'] = implode("\n", (array)$s['marquee']);

		$data['tiles'] = array();

		foreach ((array)$s['tiles'] as $tile) {
			$tile = array_replace(array('category_id' => 0, 'title' => '', 'image' => '', 'light' => 0), (array)$tile);
			$tile['thumb'] = $this->thumb($tile['image']);
			$data['tiles'][] = $tile;
		}

		$promo = array_replace(array('image' => '', 'href' => '', 'alt' => ''), (array)$s['promo']);
		$promo['thumb'] = $this->thumb($promo['image']);
		$data['promo'] = $promo;

		$data['verify_image'] = $s['verify_image'];
		$data['verify_thumb'] = $this->thumb($s['verify_image']);

		$data['instagram_tag'] = $s['instagram_tag'];
		$data['instagram'] = array();

		foreach ((array)$s['instagram'] as $image) {
			$data['instagram'][] = array('image' => $image, 'thumb' => $this->thumb($image));
		}

		$data['home_seo_title'] = $s['home_seo_title'];
		$data['home_seo_text'] = $s['home_seo_text'];

		// каталог і меню
		$data['free_shipping'] = $s['free_shipping'];
		$data['new_days'] = $s['new_days'];

		$data['hits'] = array();

		foreach ((array)$s['hits'] as $product_id) {
			$product = $this->model_catalog_product->getProduct((int)$product_id);

			if ($product) {
				$data['hits'][] = array('product_id' => (int)$product_id, 'name' => $product['name'] . ($product['model'] ? ' (' . $product['model'] . ')' : ''));
			}
		}

		$data['ready'] = array();

		foreach ((array)$s['ready'] as $item) {
			$data['ready'][] = array_replace(array('name' => '', 'tag' => '', 'href' => ''), (array)$item);
		}

		$data['menu_promos'] = array();

		foreach (array_slice(array_values((array)$s['menu_promos']), 0, 2) as $item) {
			$item = array_replace(array('image' => '', 'href' => '', 'alt' => ''), (array)$item);
			$item['thumb'] = $this->thumb($item['image']);
			$data['menu_promos'][] = $item;
		}

		while (count($data['menu_promos']) < 2) {
			$data['menu_promos'][] = array('image' => '', 'href' => '', 'alt' => '', 'thumb' => $data['placeholder']);
		}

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
			'loyalty' => 'Програма лояльності', 'masters' => 'Для майстрів', 'offer' => 'Публічна оферта', 'privacy' => 'Політика конфіденційності'
		);

		$data['info'] = array();

		foreach ($labels as $key => $label) {
			$data['info'][] = array('key' => $key, 'label' => $label, 'value' => isset($s['info'][$key]) ? (int)$s['info'][$key] : 0);
		}

		$data['informations'] = $this->model_catalog_information->getInformations(array('sort' => 'id.title'));

		// майстри
		$data['master_group_id'] = (int)$s['master_group_id'];
		$data['referral_commission'] = $s['referral_commission'];
		$data['customer_groups'] = $this->model_customer_customer_group->getCustomerGroups();

		$data['categories'] = $this->model_catalog_category->getCategories(array('sort' => 'name'));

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

		$out['socials'] = array();

		foreach (array('instagram', 'facebook', 'tiktok', 'youtube', 'telegram') as $key) {
			$value = isset($p['socials'][$key]) ? $str($p['socials'][$key]) : '';

			if ($value !== '') {
				$out['socials'][$key] = $value;
			}
		}

		// головна
		$out['hero'] = array();

		foreach ($rows('hero') as $slide) {
			$slide = (array)$slide;
			$row = array();

			foreach (array('image', 'title', 'script', 'script_alt', 'text', 'button', 'href') as $field) {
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
			'alt'   => isset($promo['alt']) ? $str($promo['alt']) : ''
		);

		$out['verify_image'] = isset($p['verify_image']) ? $str($p['verify_image']) : '';
		$out['instagram_tag'] = isset($p['instagram_tag']) ? $str($p['instagram_tag']) : '';
		$out['instagram'] = array_values(array_filter(array_map($str, $rows('instagram')), 'strlen'));
		$out['home_seo_title'] = isset($p['home_seo_title']) ? $str($p['home_seo_title']) : '';
		$out['home_seo_text'] = isset($p['home_seo_text']) ? $str($p['home_seo_text']) : '';

		// каталог і меню
		$out['free_shipping'] = isset($p['free_shipping']) ? (int)$p['free_shipping'] : 0;
		$out['new_days'] = isset($p['new_days']) ? (int)$p['new_days'] : 0;
		$out['hits'] = array_values(array_unique(array_filter(array_map('intval', $rows('hits')))));

		$out['ready'] = array();

		foreach ($rows('ready') as $item) {
			$item = (array)$item;
			$name = isset($item['name']) ? $str($item['name']) : '';

			if ($name !== '') {
				$out['ready'][] = array(
					'name' => $name,
					// тег іде в адресу пошуку — без HTML-сутностей
					'tag'  => isset($item['tag']) ? html_entity_decode($str($item['tag']), ENT_QUOTES, 'UTF-8') : '',
					'href' => isset($item['href']) ? $str($item['href']) : ''
				);
			}
		}

		$out['menu_promos'] = array();

		foreach (array_slice($rows('menu_promos'), 0, 2) as $item) {
			$item = (array)$item;
			$out['menu_promos'][] = array(
				'image' => isset($item['image']) ? $str($item['image']) : '',
				'href'  => isset($item['href']) ? $str($item['href']) : '',
				'alt'   => isset($item['alt']) ? $str($item['alt']) : ''
			);
		}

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

		// майстри
		$out['master_group_id'] = isset($p['master_group_id']) ? (int)$p['master_group_id'] : 2;
		$out['referral_commission'] = isset($p['referral_commission']) ? round((float)str_replace(',', '.', $p['referral_commission']), 2) : 10;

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

		if (isset($p['new_days']) && (!is_numeric($p['new_days']) || $p['new_days'] < 0 || $p['new_days'] > 3650)) {
			$this->error['new_days'] = $this->language->get('error_days');
		}

		$commission = isset($p['referral_commission']) ? str_replace(',', '.', $p['referral_commission']) : '10';

		if (!is_numeric($commission) || $commission < 0 || $commission > 100) {
			$this->error['referral_commission'] = $this->language->get('error_commission');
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

	/* ====================================================================== Заявки майстрів */
	public function masters() {
		$this->load->language('extension/module/tiarecolor');
		$this->load->model('extension/module/tiarecolor');

		$this->document->setTitle($this->language->get('heading_masters'));

		$m = $this->model_extension_module_tiarecolor;
		$m->createTable();
		$m->migrateLegacy();

		$settings = array_replace($this->defaults(), $m->getSettings());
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
					$files[] = array('name' => $file['name'], 'href' => $this->link('tool/upload/download', 'code=' . urlencode($file['code'])));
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
			$settings = array_replace($this->defaults(), $m->getSettings());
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

	// лист покупцю про рішення
	private function notify($request, $action, $reason) {
		$store = html_entity_decode($this->config->get('config_name'), ENT_QUOTES, 'UTF-8');
		$url = ($this->config->get('config_secure') ? HTTPS_CATALOG : HTTP_CATALOG) . 'index.php?route=extension/tiarecolor/account/verify';
		$name = html_entity_decode($request['firstname'], ENT_QUOTES, 'UTF-8');

		if ($action == 'approve') {
			$subject = $store . ': статус майстра підтверджено';
			$text  = 'Вітаємо, ' . $name . "!\n\n";
			$text .= 'Ваш статус майстра на ' . $store . " підтверджено. Тепер у каталозі й кошику діють ціни майстра, а в кабінеті — реферальна програма та бонуси.\n\n";
			$text .= 'Кабінет: ' . $url . "\n";
		} else {
			$subject = $store . ': заявку на статус майстра відхилено';
			$text  = 'Вітаємо, ' . $name . "!\n\n";
			$text .= "На жаль, заявку на статус майстра відхилено.\n";
			$text .= 'Причина: ' . html_entity_decode($reason, ENT_QUOTES, 'UTF-8') . "\n\n";
			$text .= 'Ви можете виправити дані й подати заявку повторно в кабінеті: ' . $url . "\n";
		}

		try {
			$mail = new Mail($this->config->get('config_mail_engine'));
			$mail->parameter = $this->config->get('config_mail_parameter');
			$mail->smtp_hostname = $this->config->get('config_mail_smtp_hostname');
			$mail->smtp_username = $this->config->get('config_mail_smtp_username');
			$mail->smtp_password = html_entity_decode($this->config->get('config_mail_smtp_password'), ENT_QUOTES, 'UTF-8');
			$mail->smtp_port = $this->config->get('config_mail_smtp_port');
			$mail->smtp_timeout = $this->config->get('config_mail_smtp_timeout');
			$mail->setTo($request['email']);
			$mail->setFrom($this->config->get('config_email'));
			$mail->setSender($store);
			$mail->setSubject($subject);
			$mail->setText($text);
			$mail->send();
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
			$settings = array_replace($this->defaults(), $m->getSettings());
			$wait = $m->getTotalRequests('wait', $settings['master_group_id']);
		} catch (Exception $e) {
			$wait = 0;
		}

		foreach ($data['menus'] as &$menu) {
			if ($menu['id'] == 'menu-design') {
				array_unshift($menu['children'], array('name' => 'Тема Tiarecolor', 'href' => $this->link('extension/module/tiarecolor'), 'children' => array()));
			}

			if ($menu['id'] == 'menu-customer') {
				$menu['children'][] = array(
					'name' => 'Заявки майстрів' . ($wait ? ' <span class="label label-danger">' . $wait . '</span>' : ''),
					'href' => $this->link('extension/module/tiarecolor/masters'),
					'children' => array()
				);
			}
		}

		unset($menu);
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
