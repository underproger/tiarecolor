<?php
/**
 * Tiarecolor — оформлення замовлення на одній сторінці (макет checkout.html).
 *   index.php?route=extension/tiarecolor/checkout          — сторінка (ЧПУ /oformlennia)
 *   index.php?route=extension/tiarecolor/checkout/confirm  — POST: перевірка, створення замовлення, форма оплати (JSON)
 * Доставка й оплата — будь-які увімкнені розширення OpenCart/ocStore (доставка tiarecolor_np, оплата bank_transfer тощо).
 * Замовлення створюється так само, як у стандартному checkout/confirm; далі — контролер розширення оплати
 * (його кнопка #button-confirm натискається автоматично), він веде на checkout/success.
 */
class ControllerExtensionTiarecolorCheckout extends Controller {
	public function __construct($registry) {
		parent::__construct($registry);
		// попередження PHP (наприклад, коли поштовий сервер не відповідає) — лише в журнал: у відповіді на форму вони зламали б JSON
		$this->config->set('config_error_display', 0);
	}


	public function index() {
		if ($redirect = $this->accepted() ?: $this->cartRedirect()) {
			$this->response->redirect($redirect);

			return;
		}

		$this->load->model('extension/tiarecolor/theme');
		$this->load->language('checkout/checkout');

		$m = $this->model_extension_tiarecolor_theme;

		$this->document->setTitle('Оформлення замовлення');

		if (method_exists($this->document, 'setRobots')) {
			$this->document->setRobots('noindex,nofollow');
		}

		$data['breadcrumbs'] = array(
			array('text' => 'Головна', 'href' => $this->url->link('common/home')),
			array('text' => 'Кошик', 'href' => $this->url->link('checkout/cart')),
			array('text' => 'Оформлення замовлення', 'href' => $this->url->link('extension/tiarecolor/checkout', '', true))
		);

		// сторінка з особистими даними: браузер і проміжні кеші її не зберігають
		$this->response->addHeader('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
		$this->response->addHeader('Pragma: no-cache');

		// контакти: збережене з попередньої спроби → дані покупця
		$saved = $this->savedForm();
		$customer = array('firstname' => '', 'lastname' => '', 'telephone' => '', 'email' => '', 'city' => '', 'city_ref' => '', 'branch' => '', 'branch_ref' => '', 'locker' => '', 'locker_ref' => '', 'address' => '', 'comment' => '', 'shipping' => '', 'payment' => '');

		if ($this->customer->isLogged()) {
			$customer['firstname'] = $this->customer->getFirstName();
			$customer['lastname'] = $this->customer->getLastName();
			$customer['telephone'] = $this->customer->getTelephone();
			$customer['email'] = $this->customer->getEmail();

			// збережені адреси з кабінету: основна підставляється одразу, інші — кнопками
			$data['addresses'] = $this->addresses();

			foreach ($data['addresses'] as $address) {
				if ($address['main']) {
					$customer = array_merge($customer, $address['fields']);
				}
			}
		} else {
			$data['addresses'] = array();
		}

		$data['customer'] = array_merge($customer, array_intersect_key($saved, $customer));
		$data['logged'] = $this->customer->isLogged();
		$data['login_href'] = $this->url->link('account/login', '', true);

		$this->setShippingDefaults();

		$data['shipping_methods'] = $this->shippingOptions();
		$data['payment_methods'] = $this->paymentOptions();

		if ($data['shipping_methods'] && !in_array($data['customer']['shipping'], array_column($data['shipping_methods'], 'code'))) {
			$data['customer']['shipping'] = $data['shipping_methods'][0]['code'];
		}

		// збережений спосіб міг зникнути (наприклад, після списання бонусів платити вже нічого)
		if ($data['payment_methods'] && !in_array($data['customer']['payment'], array_column($data['payment_methods'], 'code'))) {
			$data['customer']['payment'] = $data['payment_methods'][0]['code'];
		}

		// списки міст і відділень «Нової Пошти»; без них поля лишаються звичайними
		$this->load->model('extension/shipping/tiarecolor_np');
		$data['np_lists'] = $this->model_extension_shipping_tiarecolor_np->lists();
		$data['np_price'] = $this->model_extension_shipping_tiarecolor_np->priced();

		$data['summary'] = $m->cartSummary();
		$data['cities'] = array('Київ', 'Львів', 'Одеса', 'Вінниця');
		$data['action'] = $this->url->link('extension/tiarecolor/checkout/confirm', '', true);
		$data['cart'] = $this->url->link('checkout/cart');

		$data['agree'] = '';

		if ($this->config->get('config_checkout_id')) {
			$this->load->model('catalog/information');

			if ($this->model_catalog_information->getInformation($this->config->get('config_checkout_id'))) {
				$data['agree'] = $this->url->link('information/information', 'information_id=' . $this->config->get('config_checkout_id'));
			}
		}

		$info = $m->get('info');
		$data['returns'] = isset($info['returns']) ? $this->url->link('information/information', 'information_id=' . (int)$info['returns']) : '';
		$data['privacy'] = isset($info['privacy']) ? $this->url->link('information/information', 'information_id=' . (int)$info['privacy']) : '';

		$data['column_left'] = $this->load->controller('common/column_left');
		$data['column_right'] = $this->load->controller('common/column_right');
		$data['content_top'] = $this->load->controller('common/content_top');
		$data['content_bottom'] = $this->load->controller('common/content_bottom');
		$data['footer'] = $this->load->controller('common/footer');
		$data['header'] = $this->load->controller('common/header');

		$this->response->setOutput($this->load->view('extension/tiarecolor/checkout', $data));
	}

	/* ---------- Підтвердження: перевірка, створення замовлення, форма оплати ---------- */
	public function confirm() {
		$json = array();

		if ($redirect = $this->accepted() ?: $this->cartRedirect()) {
			$json['redirect'] = $redirect;
			$this->json($json);

			return;
		}

		if ($this->request->server['REQUEST_METHOD'] != 'POST') {
			$json['error']['warning'] = 'Некоректний запит.';
			$this->json($json);

			return;
		}

		$p = function ($key) {
			return isset($this->request->post[$key]) ? trim((string)$this->request->post[$key]) : '';
		};

		$form = array(
			'firstname' => $p('firstname'), 'lastname' => $p('lastname'), 'telephone' => $p('telephone'), 'email' => $p('email'),
			'shipping' => $p('shipping'), 'payment' => $p('payment'), 'city' => $p('city'), 'branch' => $p('branch'),
			'locker' => $p('locker'), 'address' => $p('address'), 'comment' => $p('comment'),
			// коди обраного зі списків «Нової Пошти»
			'city_ref' => $p('city_ref'), 'branch_ref' => $p('branch_ref'), 'locker_ref' => $p('locker_ref')
		);
		$delivery = array();

		$this->load->model('extension/tiarecolor/theme');

		// оплата бонусами: поки це замовлення створюється, друге (з іншого пристрою) чекає й побачить уже новий баланс
		$lock = $this->customer->isLogged() && !empty($this->session->data['tc_bonus']) ? "'" . md5('tcbonus-' . DB_DATABASE . '-' . (int)$this->customer->getId()) . "'" : '';

		if ($lock && !(int)$this->db->query("SELECT GET_LOCK(" . $lock . ", 10) AS ok")->row['ok']) {
			$json['error']['warning'] = 'Ще одне ваше замовлення саме оформлюється. Спробуйте за кілька секунд.';
			$this->json($json);

			return;
		}

		// введене зберігається лише на випадок невдалої спроби (помилка, оплата не пройшла) — для цього ж покупця і цього ж незавершеного замовлення
		$this->session->data['tc_checkout'] = $form + array('customer_id' => (int)$this->customer->getId(), 'order_id' => 0);

		if (utf8_strlen($form['firstname']) < 1 || utf8_strlen($form['firstname']) > 32) {
			$json['error']['firstname'] = 'Вкажіть ім’я.';
		}

		if (utf8_strlen($form['lastname']) < 1 || utf8_strlen($form['lastname']) > 32) {
			$json['error']['lastname'] = 'Вкажіть прізвище.';
		}

		$phone = $this->model_extension_tiarecolor_theme->phone($form['telephone']);

		if ($phone === '') {
			$json['error']['telephone'] = $form['telephone'] === '' ? 'Вкажіть телефон.' : 'Перевірте номер: потрібно 10 цифр, наприклад 067 123 45 67.';
		} else {
			$form['telephone'] = $phone;
		}

		if (utf8_strlen($form['email']) > 96 || !filter_var($form['email'], FILTER_VALIDATE_EMAIL)) {
			$json['error']['email'] = 'Перевірте e-mail.';
		}

		$this->setShippingDefaults();

		// доставка
		$shipping = null;

		if ($this->cart->hasShipping()) {
			foreach ($this->shippingOptions() as $option) {
				if ($option['code'] == $form['shipping']) {
					$shipping = $option;
				}
			}

			if (!$shipping) {
				$json['error']['shipping'] = 'Оберіть спосіб доставки.';
			} else {
				if (utf8_strlen($form['city']) < 2 || !preg_match('/\p{L}{2}/u', $form['city'])) {
					$json['error']['city'] = 'Вкажіть місто.';
				}

				if ($shipping['kind'] == 'branch' && utf8_strlen($form['branch']) < 1) {
					$json['error']['branch'] = 'Вкажіть номер або адресу відділення.';
				} elseif ($shipping['kind'] == 'locker' && utf8_strlen($form['locker']) < 1) {
					$json['error']['locker'] = 'Вкажіть номер поштомату.';
				} elseif (($shipping['kind'] == 'courier' || $shipping['kind'] == 'other') && utf8_strlen($form['address']) < 3) {
					$json['error']['address'] = 'Вкажіть адресу доставки.';
				} elseif (($shipping['kind'] == 'courier' || $shipping['kind'] == 'other') && utf8_strlen(html_entity_decode($form['address'], ENT_QUOTES, 'UTF-8')) > 120) {
					// довша адреса обрізалася б у замовленні — і губився б номер будинку чи квартири
					$json['error']['address'] = 'Адреса задовга — до 120 символів.';
				}

				// «Нова Пошта»: місто й відділення мають існувати; у замовлення йдуть їхні точні назви
				if ($shipping['np'] && empty($json['error']['city']) && empty($json['error']['branch']) && empty($json['error']['locker']) && empty($json['error']['address'])) {
					$this->load->model('extension/shipping/tiarecolor_np');

					$checked = $this->model_extension_shipping_tiarecolor_np->check($form, $shipping['kind']);

					if ($checked['errors']) {
						$json['error'] = (isset($json['error']) ? $json['error'] : array()) + $checked['errors'];
					} else {
						$form['city'] = $checked['city'];
						$form[$shipping['kind'] == 'courier' ? 'address' : $shipping['kind']] = $checked['address'];
						$delivery = $checked['delivery'];
					}
				}
			}
		}

		if ($this->config->get('config_checkout_id') && empty($this->request->post['agree'])) {
			$json['error']['agree'] = 'Поставте галочку: потрібна згода з офертою та політикою конфіденційності.';
		}

		if (!$json) {
			// адреса для доставки/оплати: місто + відділення / поштомат / вулиця
			$address = $this->baseAddress();
			$address['firstname'] = $form['firstname'];
			$address['lastname'] = $form['lastname'];
			$address['city'] = $form['city'];
			// область покупець не вводить: з налаштувань магазину вона потрапляла в кожну адресу («Одеса, Київ, Україна»)
			$address['zone'] = $address['zone_code'] = '';

			if ($shipping) {
				$address['address_1'] = $this->addressLine($form, $shipping['kind']);
			}

			$this->session->data['shipping_address'] = $address;
			$this->session->data['payment_address'] = $address;

			if ($shipping) {
				$this->session->data['shipping_method'] = $shipping['quote'];
			} else {
				unset($this->session->data['shipping_method'], $this->session->data['shipping_address']);
			}
		}

		// поки сторінка була відкрита, сума могла змінитися: кошик доповнили в іншій вкладці, бонуси пішли на інше замовлення,
		// закінчилась акція чи промокод. Покупець спершу бачить нову суму, а вже потім підтверджує
		if (!$json && isset($this->request->post['total']) && is_numeric($this->request->post['total'])) {
			$summary = $this->model_extension_tiarecolor_theme->cartSummary();

			if (abs((float)$this->request->post['total'] - $summary['goods_value']) > 0.009) {
				$json['error']['warning'] = 'Сума замовлення змінилася: тепер ' . $summary['goods_total'] . '. Перевірте підсумок і підтвердьте ще раз.';
				$json['refresh'] = true;
			}
		}

		if (!$json) {
			// оплата — після доставки (від неї залежить сума)
			$payment = null;

			foreach ($this->paymentOptions() as $option) {
				if ($option['code'] == $form['payment']) {
					$payment = $option;
				}
			}

			if (!$payment) {
				$json['error']['payment'] = 'Оберіть спосіб оплати.';
			} else {
				$this->session->data['payment_method'] = $payment['method'];
			}
		}

		if (!$json) {
			$this->session->data['comment'] = strip_tags($form['comment']);

			if (!$this->customer->isLogged()) {
				$this->session->data['guest'] = array(
					'customer_group_id' => (int)$this->config->get('config_customer_group_id'),
					'firstname' => $form['firstname'],
					'lastname' => $form['lastname'],
					'email' => $form['email'],
					'telephone' => $form['telephone'],
					'custom_field' => array()
				);
			}

			$order_id = $this->addOrder($form);
			$this->rememberAddress($form, $shipping);

			if ($shipping && $shipping['np']) {
				$this->model_extension_shipping_tiarecolor_np->saveDelivery($order_id, $delivery);
			}

			$this->session->data['order_id'] = $order_id;
			$this->session->data['tc_checkout']['order_id'] = $order_id;

			// форма / кнопка розширення оплати (bank_transfer, LiqPay, WayForPay…)
			$json['payment'] = $this->load->controller('extension/payment/' . $this->session->data['payment_method']['code']);
			$json['order_id'] = $order_id;
		}

		if ($lock) {
			$this->db->query("SELECT RELEASE_LOCK(" . $lock . ")");
		}

		$this->json($json);
	}

	/* ---------- Допоміжне ---------- */
	/* Збережені адреси покупця → поля форми. Адреса в кабінеті — один рядок («Відділення №12», «Поштомат 5432» або вулиця), телефон отримувача — в «Адреса 2» */
	private function addresses() {
		$this->load->model('account/address');

		$main = (int)$this->customer->getAddressId();
		$out = array();

		foreach ($this->model_account_address->getAddresses() as $row) {
			$text = html_entity_decode($row['address_1'], ENT_QUOTES, 'UTF-8');

			if (preg_match('/поштомат|почтомат/iu', $text)) {
				$kind = 'locker';
			} elseif (!preg_match('/відділ|отдел|пункт\s*№/iu', $text) && preg_match('/(^|[\s,.])(вул|ул|просп|пр-т|бульв|б-р|пров|пл|шосе|буд|кв)([.\s]|$)/iu', $text)) {
				$kind = 'courier';
			} else {
				$kind = 'branch';
			}

			$field = array('branch' => 'branch', 'locker' => 'locker', 'courier' => 'address');
			$fields = array('city' => $row['city'], $field[$kind] => preg_replace('/^(Відділення|Поштомат):\s*/u', '', $row['address_1']), 'shipping' => 'tiarecolor_np.' . $kind);

			// отримувач адреси (може бути не власник акаунта)
			foreach (array('firstname' => 'firstname', 'lastname' => 'lastname', 'address_2' => 'telephone') as $from => $to) {
				if (trim($row[$from]) !== '') {
					$fields[$to] = $row[$from];
				}
			}

			$plain = array();

			foreach ($fields as $key => $value) {
				$plain[$key] = html_entity_decode($value, ENT_QUOTES, 'UTF-8');
			}

			$out[] = array(
				'main'   => (int)$row['address_id'] == $main,
				'title'  => $row['city'] . ', ' . $row['address_1'],
				'fields' => $fields,
				'json'   => htmlspecialchars(json_encode($plain, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8')
			);
		}

		return $out;
	}

	// «Відділення №12, вул. Сяйво, 13» зі списку — як є; вписане вручну («12») — з поясненням, що це
	private function addressLine($form, $kind) {
		$labels = array('branch' => 'Відділення', 'locker' => 'Поштомат');

		if (!isset($labels[$kind])) {
			return $form['address'];
		}

		// обране зі списку або вписане зі словом «Відділення…» лишаємо як є, до самого номера додаємо підпис
		return preg_match('/^\s*(відд|поштомат|пункт|мобільне)|(відділення|пункт|поштомат)[^№]*№/iu', $form[$kind]) ? $form[$kind] : $labels[$kind] . ': ' . $form[$kind];
	}

	/* Перша покупка без збережених адрес: адресу запам'ятовуємо в кабінеті — наступного разу вона підставиться */
	private function rememberAddress($form, $shipping) {
		if (!$this->customer->isLogged() || !$shipping) {
			return;
		}

		$this->load->model('account/address');

		if ($this->model_account_address->getTotalAddresses()) {
			return;
		}

		$text = $this->addressLine($form, $shipping['kind']);

		$this->model_account_address->addAddress($this->customer->getId(), array(
			'firstname' => $form['firstname'], 'lastname' => $form['lastname'], 'company' => '', 'address_1' => utf8_substr($text, 0, 128), 'address_2' => $form['telephone'],
			'postcode' => '', 'city' => $form['city'], 'country_id' => (int)$this->config->get('config_country_id'), 'zone_id' => (int)$this->config->get('config_zone_id'),
			'custom_field' => array(), 'default' => 1
		));
	}

	/**
	 * Дані форми з попередньої спроби. Не показуються, якщо в браузері вже інший покупець (вихід / вхід в інший акаунт),
	 * якщо замовлення з ними вже оформлене (має статус) або збережені старим кодом без прив'язки — щоб наступний відвідувач
	 * не побачив чужі ім'я, телефон і e-mail.
	 */
	private function savedForm() {
		$saved = isset($this->session->data['tc_checkout']) ? (array)$this->session->data['tc_checkout'] : array();

		if (!$saved) {
			return array();
		}

		$stale = !isset($saved['customer_id']) || (int)$saved['customer_id'] !== (int)$this->customer->getId();

		if (!$stale && !empty($saved['order_id'])) {
			$query = $this->db->query("SELECT order_status_id FROM `" . DB_PREFIX . "order` WHERE order_id = '" . (int)$saved['order_id'] . "'");
			$stale = !$query->num_rows || (int)$query->row['order_status_id'] > 0;
		}

		if ($stale) {
			unset($this->session->data['tc_checkout']);

			return array();
		}

		return $saved;
	}

	private function json($json) {
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/* Замовлення вже прийнято, а сторінка «Дякуємо» не відкрилася: обірвався зв'язок після «Підтвердити» або покупець повернувся зі сторінки оплати.
	   Ведемо на неї: друге таке саме замовлення не потрібне */
	private function accepted() {
		$success = $this->url->link('checkout/success', '', true);

		// кошик ще повний, але саме ці товари вже замовлено (оплата за реквізитами: кошик очищає сторінка «Дякуємо»)
		if (!empty($this->session->data['order_id'])) {
			$order_id = (int)$this->session->data['order_id'];

			if ($this->db->query("SELECT 1 FROM `" . DB_PREFIX . "order` WHERE order_id = '" . $order_id . "' AND order_status_id > '0'")->num_rows) {
				$recent = $this->db->query("SELECT 1 FROM `" . DB_PREFIX . "order` WHERE order_id = '" . $order_id . "' AND date_added > DATE_SUB(NOW(), INTERVAL 30 MINUTE)")->num_rows;
				$count = function ($rows) {
					$out = array();

					foreach ($rows as $row) {
						$out[(int)$row['product_id']] = (isset($out[(int)$row['product_id']]) ? $out[(int)$row['product_id']] : 0) + (int)$row['quantity'];
					}

					ksort($out);

					return $out;
				};

				if ($recent && $count($this->cart->getProducts()) == $count($this->db->query("SELECT product_id, quantity FROM `" . DB_PREFIX . "order_product` WHERE order_id = '" . $order_id . "'")->rows)) {
					return $success;
				}

				unset($this->session->data['order_id']);   // у кошику інші товари або минуло понад пів години: це нове замовлення
			}
		}

		// кошик порожній: онлайн-оплата очищає його одразу
		if (!$this->cart->hasProducts() && empty($this->session->data['vouchers']) && !empty($this->session->data['tc_last_order'])) {
			$order_id = (int)$this->session->data['tc_last_order'];
			$this->load->model('extension/payment/tiarecolor_card');

			if ($this->model_extension_payment_tiarecolor_card->payLink($order_id) || $this->db->query("SELECT 1 FROM `" . DB_PREFIX . "order` WHERE order_id = '" . $order_id . "' AND date_added > DATE_SUB(NOW(), INTERVAL 30 MINUTE)")->num_rows) {
				return $success;
			}
		}

		return '';
	}

	private function cartRedirect() {
		if ((!$this->cart->hasProducts() && empty($this->session->data['vouchers'])) || (!$this->cart->hasStock() && !$this->config->get('config_stock_checkout'))) {
			return $this->url->link('checkout/cart');
		}

		$products = $this->cart->getProducts();
		$this->load->model('extension/tiarecolor/stock');

		// товар без ціни замовити не можна: ціну підкаже менеджер
		if ($this->model_extension_tiarecolor_stock->cartPriceless()) {
			return $this->url->link('checkout/cart');
		}

		foreach ($products as $product) {
			$product_total = 0;

			foreach ($products as $product_2) {
				if ($product_2['product_id'] == $product['product_id']) {
					$product_total += $product_2['quantity'];
				}
			}

			if ($product['minimum'] > $product_total) {
				return $this->url->link('checkout/cart');
			}
		}

		return '';
	}

	/* Країна й область магазину — для розрахунку доставки/оплати (геозони) */
	private function baseAddress() {
		$this->load->model('localisation/country');
		$this->load->model('localisation/zone');

		$country_id = (int)$this->config->get('config_country_id');
		$zone_id = (int)$this->config->get('config_zone_id');
		$country = $this->model_localisation_country->getCountry($country_id);
		$zone = $this->model_localisation_zone->getZone($zone_id);

		return array(
			'address_id' => 0, 'firstname' => '', 'lastname' => '', 'company' => '', 'address_1' => '', 'address_2' => '', 'postcode' => '', 'city' => '',
			'country_id' => $country_id, 'country' => $country ? $country['name'] : '', 'iso_code_2' => $country ? $country['iso_code_2'] : '',
			'iso_code_3' => $country ? $country['iso_code_3'] : '', 'address_format' => $country ? $country['address_format'] : '',
			'zone_id' => $zone_id, 'zone' => $zone ? $zone['name'] : '', 'zone_code' => $zone ? $zone['code'] : '', 'custom_field' => array()
		);
	}

	private function setShippingDefaults() {
		if (!isset($this->session->data['shipping_address'])) {
			$this->session->data['shipping_address'] = $this->baseAddress();
		}

		if (!isset($this->session->data['payment_address'])) {
			$this->session->data['payment_address'] = $this->baseAddress();
		}
	}

	/* Варіанти доставки з усіх увімкнених розширень; kind визначає поля (відділення / поштомат / кур'єр / інше) */
	private function shippingOptions() {
		$options = array();

		if (!$this->cart->hasShipping()) {
			return $options;
		}

		$this->load->model('setting/extension');

		$methods = array();

		foreach ($this->model_setting_extension->getExtensions('shipping') as $result) {
			if ($this->config->get('shipping_' . $result['code'] . '_status')) {
				$this->load->model('extension/shipping/' . $result['code']);

				$quote = $this->{'model_extension_shipping_' . $result['code']}->getQuote($this->session->data['shipping_address']);

				if ($quote && empty($quote['error'])) {
					$methods[] = $quote;
				}
			}
		}

		usort($methods, function ($a, $b) {
			return (int)$a['sort_order'] - (int)$b['sort_order'];
		});

		foreach ($methods as $method) {
			foreach ($method['quote'] as $quote) {
				$kind = 'other';

				if (isset($quote['kind'])) {
					$kind = $quote['kind'];
				}

				$options[] = array(
					'code'  => $quote['code'],
					'title' => $quote['title'],
					'text'  => $quote['text'],
					'kind'  => $kind,
					'np'    => strpos($quote['code'], 'tiarecolor_np.') === 0,
					'quote' => $quote
				);
			}
		}

		return $options;
	}

	private function paymentOptions() {
		$this->load->model('extension/tiarecolor/theme');

		$result_totals = $this->model_extension_tiarecolor_theme->cartTotals();
		$total = $result_totals['total'];

		$this->load->model('setting/extension');

		$recurring = $this->cart->hasRecurringProducts();
		$methods = array();

		foreach ($this->model_setting_extension->getExtensions('payment') as $result) {
			if ($this->config->get('payment_' . $result['code'] . '_status')) {
				$this->load->model('extension/payment/' . $result['code']);

				$method = $this->{'model_extension_payment_' . $result['code']}->getMethod($this->session->data['payment_address'], $total);

				if ($method) {
					if ($recurring) {
						if (property_exists($this->{'model_extension_payment_' . $result['code']}, 'recurringPayments') && $this->{'model_extension_payment_' . $result['code']}->recurringPayments()) {
							$methods[] = $method;
						}
					} else {
						$methods[] = $method;
					}
				}
			}
		}

		usort($methods, function ($a, $b) {
			return (int)$a['sort_order'] - (int)$b['sort_order'];
		});

		// логотип у рядку способу оплати (як у макеті). Онлайн-оплата — два рядки: картка і Apple Pay / Google Pay (обидва ведуть у той самий модуль)
		$online = array('tiarecolor_card', 'liqpay', 'mono', 'plata', 'wayforpay', 'fondy', 'portmone', 'platon', 'paypal');
		$options = array();

		foreach ($methods as $method) {
			$code = $method['code'];
			$logo = '';

			// платити нічого (усе оплачено бонусами) — лишається тільки безкоштовне оформлення
			if ($total <= 0 && $code != 'free_checkout') {
				continue;
			}

			foreach ($online as $prefix) {
				if (strpos($code, $prefix) === 0) {
					$logo = 'visa-mc';
				}
			}

			$options[] = array('code' => $code, 'title' => $method['title'], 'terms' => isset($method['terms']) ? $method['terms'] : '', 'logo' => $logo, 'method' => $method);

			if ($logo) {
				$options[] = array('code' => $code . '#wallet', 'title' => 'Apple Pay / Google Pay', 'terms' => '', 'logo' => 'apple-gpay', 'method' => array_merge($method, array('title' => 'Apple Pay / Google Pay')));
			}
		}

		return $options;
	}

	/* Те саме, що checkout/confirm: дані замовлення з кошика й сесії → model checkout/order → addOrder */
	private function addOrder($form) {
		$this->load->model('extension/tiarecolor/theme');

		$result = $this->model_extension_tiarecolor_theme->cartTotals();

		$order_data = array();
		$order_data['totals'] = $result['totals'];
		$order_data['invoice_prefix'] = $this->config->get('config_invoice_prefix');
		$order_data['store_id'] = $this->config->get('config_store_id');
		$order_data['store_name'] = $this->config->get('config_name');

		if ($order_data['store_id']) {
			$order_data['store_url'] = $this->config->get('config_url');
		} else {
			$order_data['store_url'] = $this->request->server['HTTPS'] ? HTTPS_SERVER : HTTP_SERVER;
		}

		$this->load->model('account/customer');

		if ($this->customer->isLogged()) {
			$customer_info = $this->model_account_customer->getCustomer($this->customer->getId());

			$order_data['customer_id'] = $this->customer->getId();
			$order_data['customer_group_id'] = $customer_info['customer_group_id'];
			$order_data['custom_field'] = json_decode($customer_info['custom_field'], true);
		} else {
			$order_data['customer_id'] = 0;
			$order_data['customer_group_id'] = $this->session->data['guest']['customer_group_id'];
			$order_data['custom_field'] = array();
		}

		// контакти — з форми (покупець міг вказати інший телефон для цього замовлення)
		$order_data['firstname'] = $form['firstname'];
		$order_data['lastname'] = $form['lastname'];
		$order_data['email'] = $form['email'];
		$order_data['telephone'] = $form['telephone'];

		$pa = $this->session->data['payment_address'];

		foreach (array('firstname', 'lastname', 'company', 'address_1', 'address_2', 'city', 'postcode', 'zone', 'zone_id', 'country', 'country_id', 'address_format') as $key) {
			$order_data['payment_' . $key] = isset($pa[$key]) ? $pa[$key] : '';
		}

		$order_data['payment_custom_field'] = array();
		$order_data['payment_method'] = $this->session->data['payment_method']['title'];
		$order_data['payment_code'] = $this->session->data['payment_method']['code'];

		if ($this->cart->hasShipping()) {
			$sa = $this->session->data['shipping_address'];

			foreach (array('firstname', 'lastname', 'company', 'address_1', 'address_2', 'city', 'postcode', 'zone', 'zone_id', 'country', 'country_id', 'address_format') as $key) {
				$order_data['shipping_' . $key] = isset($sa[$key]) ? $sa[$key] : '';
			}

			$order_data['shipping_custom_field'] = array();
			$order_data['shipping_method'] = $this->session->data['shipping_method']['title'];
			$order_data['shipping_code'] = $this->session->data['shipping_method']['code'];
		} else {
			foreach (array('firstname', 'lastname', 'company', 'address_1', 'address_2', 'city', 'postcode', 'zone', 'zone_id', 'country', 'country_id', 'address_format', 'method', 'code') as $key) {
				$order_data['shipping_' . $key] = '';
			}

			$order_data['shipping_custom_field'] = array();
		}

		$order_data['products'] = array();

		foreach ($this->cart->getProducts() as $product) {
			$option_data = array();
			$units = $product['option'] ? $this->model_extension_tiarecolor_theme->units($product['product_id']) : array();

			foreach ($product['option'] as $option) {
				// у замовленні «Модель» — штрихкод саме обраного відтінку: за ним менеджер збирає посилку
				if (!empty($units[(int)$option['option_value_id']]['ean'])) {
					$product['model'] = $units[(int)$option['option_value_id']]['ean'];
				}

				$option_data[] = array(
					'product_option_id'       => $option['product_option_id'],
					'product_option_value_id' => $option['product_option_value_id'],
					'option_id'               => $option['option_id'],
					'option_value_id'         => $option['option_value_id'],
					'name'                    => $option['name'],
					'value'                   => $option['value'],
					'type'                    => $option['type']
				);
			}

			$order_data['products'][] = array(
				'product_id' => $product['product_id'],
				'name'       => $product['name'],
				'model'      => $product['model'],
				'option'     => $option_data,
				'download'   => $product['download'],
				'quantity'   => $product['quantity'],
				'subtract'   => $product['subtract'],
				'price'      => $product['price'],
				'total'      => $product['total'],
				'tax'        => $this->tax->getTax($product['price'], $product['tax_class_id']),
				'reward'     => $product['reward']
			);
		}

		$order_data['vouchers'] = array();

		if (!empty($this->session->data['vouchers'])) {
			foreach ($this->session->data['vouchers'] as $voucher) {
				$order_data['vouchers'][] = array(
					'description'      => $voucher['description'],
					'code'             => token(10),
					'to_name'          => $voucher['to_name'],
					'to_email'         => $voucher['to_email'],
					'from_name'        => $voucher['from_name'],
					'from_email'       => $voucher['from_email'],
					'voucher_theme_id' => $voucher['voucher_theme_id'],
					'message'          => $voucher['message'],
					'amount'           => $voucher['amount']
				);
			}
		}

		$order_data['comment'] = $this->session->data['comment'];
		$order_data['total'] = $result['total'];

		$order_data['affiliate_id'] = 0;
		$order_data['commission'] = 0;
		$order_data['marketing_id'] = 0;
		$order_data['tracking'] = '';

		if (isset($this->request->cookie['tracking'])) {
			$order_data['tracking'] = $this->request->cookie['tracking'];

			$affiliate_info = $this->model_account_customer->getAffiliateByTracking($this->request->cookie['tracking']);

			// власна покупка за своїм же посиланням — не запрошення: ані з акаунта, ані гостем з тією самою поштою
			if ($affiliate_info) {
				$owner = $this->model_account_customer->getCustomer($affiliate_info['customer_id']);

				if ((int)$affiliate_info['customer_id'] == (int)$this->customer->getId() || ($owner && utf8_strtolower($owner['email']) == utf8_strtolower($form['email']))) {
					$affiliate_info = array();
				}
			}

			if ($affiliate_info) {
				$order_data['affiliate_id'] = $affiliate_info['customer_id'];
				$order_data['commission'] = round($this->cart->getSubTotal() / 100 * $affiliate_info['commission']);   // бонуси — цілі гривні
			}

			$this->load->model('checkout/marketing');

			$marketing_info = $this->model_checkout_marketing->getMarketingByCode($this->request->cookie['tracking']);

			if ($marketing_info) {
				$order_data['marketing_id'] = $marketing_info['marketing_id'];
			}
		}

		$order_data['language_id'] = $this->config->get('config_language_id');
		$order_data['currency_id'] = $this->currency->getId($this->session->data['currency']);
		$order_data['currency_code'] = $this->session->data['currency'];
		$order_data['currency_value'] = $this->currency->getValue($this->session->data['currency']);
		$order_data['ip'] = $this->request->server['REMOTE_ADDR'];

		if (!empty($this->request->server['HTTP_X_FORWARDED_FOR'])) {
			$order_data['forwarded_ip'] = $this->request->server['HTTP_X_FORWARDED_FOR'];
		} elseif (!empty($this->request->server['HTTP_CLIENT_IP'])) {
			$order_data['forwarded_ip'] = $this->request->server['HTTP_CLIENT_IP'];
		} else {
			$order_data['forwarded_ip'] = '';
		}

		$order_data['user_agent'] = isset($this->request->server['HTTP_USER_AGENT']) ? $this->request->server['HTTP_USER_AGENT'] : '';
		$order_data['accept_language'] = isset($this->request->server['HTTP_ACCEPT_LANGUAGE']) ? $this->request->server['HTTP_ACCEPT_LANGUAGE'] : '';

		$this->load->model('checkout/order');

		// повторна спроба (наприклад, оплата не пройшла) — оновлюємо те саме незавершене замовлення
		if (!empty($this->session->data['order_id'])) {
			$existing = $this->model_checkout_order->getOrder($this->session->data['order_id']);

			if ($existing && !$existing['order_status_id']) {
				$this->model_checkout_order->editOrder($this->session->data['order_id'], $order_data);

				return (int)$this->session->data['order_id'];
			}
		}

		return (int)$this->model_checkout_order->addOrder($order_data);
	}
}
