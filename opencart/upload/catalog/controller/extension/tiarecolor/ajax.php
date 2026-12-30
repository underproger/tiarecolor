<?php
/**
 * Tiarecolor — AJAX-дії теми (відповідь JSON): кошик, обране, бонуси, підписка, кнопка зв'язку, вхід / реєстрація / відновлення пароля.
 * Помилки: error — загальна (над формою), errors — {поле: текст} (під полями).
 * Логіка та сама, що в стандартних контролерах OpenCart (account/login, account/register, account/forgotten,
 * checkout/cart), але без перенаправлень — щоб працювати з модальних вікон макета.
 */
class ControllerExtensionTiarecolorAjax extends Controller {
	public function __construct($registry) {
		parent::__construct($registry);
		// попередження PHP (наприклад, коли поштовий сервер не відповідає) — лише в журнал: у відповіді на форму вони зламали б JSON
		$this->config->set('config_error_display', 0);
	}


	private function json($json) {
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	private function post($key, $default = '') {
		return isset($this->request->post[$key]) ? $this->request->post[$key] : $default;
	}

	private function isPost() {
		return $this->request->server['REQUEST_METHOD'] == 'POST';
	}

	/* Захист від ботів: приховане поле «website» заповнюють лише вони; з однієї адреси — обмежена кількість спроб */
	private function guard($kind, &$json) {
		if ($this->post('website') !== '') {
			$json['error'] = 'Не вдалося надіслати форму. Оновіть сторінку і спробуйте ще раз.';

			return false;
		}

		$this->load->model('extension/tiarecolor/guard');

		if (!$this->model_extension_tiarecolor_guard->allow($kind)) {
			$json['error'] = 'Забагато спроб. Спробуйте трохи пізніше.';

			return false;
		}

		return true;
	}

	private function theme() {
		$this->load->model('extension/tiarecolor/theme');

		return $this->model_extension_tiarecolor_theme;
	}

	private function length($value) {
		return utf8_strlen(html_entity_decode((string)$value, ENT_QUOTES, 'UTF-8'));
	}

	/* Пароль: від 8 символів, не з самих однакових знаків */
	private function passwordError($password) {
		$plain = html_entity_decode((string)$password, ENT_QUOTES, 'UTF-8');

		if ($plain === '') {
			return 'Придумайте пароль.';
		}

		if (utf8_strlen($plain) < 8) {
			return 'Пароль — від 8 символів, зараз ' . utf8_strlen($plain) . '.';
		}

		if (utf8_strlen($plain) > 40) {
			return 'Пароль — до 40 символів.';
		}

		if (preg_match('/^(.)\1+$/u', $plain) || in_array(utf8_strtolower($plain), array('12345678', '123456789', '1234567890', 'password', 'qwertyui', 'qwerty123'))) {
			return 'Пароль занадто простий — додайте літери й цифри.';
		}

		return '';
	}

	private function resetCheckout() {
		unset($this->session->data['shipping_method']);
		unset($this->session->data['shipping_methods']);
		unset($this->session->data['payment_method']);
		unset($this->session->data['payment_methods']);
		unset($this->session->data['reward']);
	}

	/* Картка товару іншого об'єму: у каталозі об'єм вибирають прямо на картці — фото, ціна й кнопка «купити» стають його */
	public function card() {
		$product_id = isset($this->request->get['product_id']) ? (int)$this->request->get['product_id'] : 0;

		$this->response->addHeader('Content-Type: text/html; charset=utf-8');
		$this->response->addHeader('X-Robots-Tag: noindex');
		$this->response->setOutput($product_id > 0 ? $this->theme()->card($product_id) : '');
	}

	/* ---------- Кошик: кількість ---------- */
	public function cart_update() {
		$json = array();
		$key = $this->post('key');
		$quantity = max(1, min(999, (int)$this->post('quantity', 1)));

		if ($this->isPost() && $key !== '') {
			$error = '';

			// не більше, ніж є на складі (те саме правило, що й для кнопки «Купити»)
			foreach ($this->cart->getProducts() as $product) {
				if ((int)$product['cart_id'] == (int)$key) {
					$this->load->model('extension/tiarecolor/stock');
					$error = $this->model_extension_tiarecolor_stock->refuse($product['product_id'], $quantity, array_column($product['option'], 'product_option_value_id'), $key);
				}
			}

			if ($error === '') {
				$this->cart->update($key, $quantity);
				$this->resetCheckout();
				$json['success'] = true;
			} else {
				$json['error'] = $error;
			}
		} else {
			$json['error'] = 'Не вдалося змінити кількість.';
		}

		$this->json($json);
	}

	/* ---------- Кошик: видалення ---------- */
	public function cart_remove() {
		$json = array();
		$key = $this->post('key');

		if ($this->isPost() && $key !== '') {
			$this->cart->remove($key);
			unset($this->session->data['vouchers'][$key]);
			$this->resetCheckout();
			$json['success'] = true;
		} else {
			$json['error'] = 'Не вдалося видалити товар.';
		}

		$this->json($json);
	}

	/* ---------- Кошик: одне поле для промокоду й коду подарункового сертифіката (разом — через кому); порожнє — скасувати обидва ---------- */
	public function promo() {
		$json = array();

		if (!$this->isPost()) {
			$json['error'] = 'Некоректний запит.';
		} else {
			$this->load->model('extension/total/coupon');
			$this->load->model('extension/total/voucher');

			$found = array();

			foreach (array_slice(array_filter(array_map('trim', explode(',', (string)$this->post('code')))), 0, 5) as $code) {
				if ($this->config->get('total_coupon_status') && $this->model_extension_total_coupon->getCoupon($code)) {
					$found['coupon'] = $code;
				} elseif ($this->config->get('total_voucher_status') && $this->model_extension_total_voucher->getVoucher($code)) {
					$found['voucher'] = $code;
				} else {
					$json['error'] = 'Код «' . $code . '» не діє або його вже використано. Перевірте термін дії й мінімальну суму замовлення.';
				}
			}

			if (!$json) {
				unset($this->session->data['coupon'], $this->session->data['voucher']);

				foreach ($found as $key => $code) {
					$this->session->data[$key] = $code;
				}

				$json['success'] = true;
			}
		}

		$this->json($json);
	}

	/* ---------- Кошик і оформлення: галочка «Використати tiare bonus» ---------- */
	public function bonus() {
		$json = array();

		if (!$this->isPost()) {
			$json['error'] = 'Некоректний запит.';
		} elseif (!$this->customer->isLogged()) {
			$json['redirect'] = $this->url->link('account/login', '', true);
		} else {
			if ($this->post('on')) {
				$this->session->data['tc_bonus'] = 1;
			} else {
				unset($this->session->data['tc_bonus']);
			}

			$json['success'] = true;
		}

		$this->json($json);
	}

	/* ---------- Підписка на розсилку (підвал): гість — у список підписників, покупець — ще й позначка в кабінеті ---------- */
	public function subscribe() {
		$json = array();
		$email = utf8_strtolower(trim((string)$this->post('email')));

		if (!$this->isPost()) {
			$json['error'] = 'Некоректний запит.';
		} elseif ($email === '') {
			$json['error'] = 'Вкажіть e-mail.';
		} elseif (utf8_strlen($email) > 96 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
			$json['error'] = 'Перевірте e-mail.';
		} elseif ($this->guard('subscribe', $json)) {
			$this->load->model('extension/tiarecolor/subscriber');
			$this->model_extension_tiarecolor_subscriber->add($email, $this->request->server['REMOTE_ADDR']);

			$json['success'] = true;
			$json['message'] = 'Дякуємо! Ви підписалися на розсилку.';
		}

		$this->json($json);
	}

	/* ---------- Кнопка зв'язку: питання й відповіді зі сторінки «Часті питання» + контакти менеджера ---------- */
	public function chat() {
		$m = $this->theme();

		if (!$m->get('chat_status')) {
			$this->json(array('error' => 'off'));

			return;
		}

		$hours = $m->workHours();
		$json = array(
			'greeting' => nl2br(htmlspecialchars(html_entity_decode((string)$m->get('chat_greeting'), ENT_QUOTES, 'UTF-8'), ENT_QUOTES, 'UTF-8')),
			'open'     => $hours['open'],
			'note'     => $hours['note'],
			'schedule' => trim(html_entity_decode((string)$m->get('schedule'), ENT_QUOTES, 'UTF-8') . ($hours['off'] ? ' · ' . $hours['off'] : ''), ' ·'),
			'topics'   => array(),
			'items'    => array(),
			'contacts' => array()
		);

		$faq = $m->faq();
		$json['topics'] = $faq['topics'];
		$json['items'] = $faq['items'];

		foreach ((array)$m->get('messengers', array()) as $item) {
			if (!empty($item['key']) && !empty($item['href'])) {
				$json['contacts'][] = array('key' => $item['key'], 'label' => isset($item['label']) ? $item['label'] : ucfirst($item['key']), 'href' => html_entity_decode($item['href'], ENT_QUOTES, 'UTF-8'));
			}
		}

		foreach (array_slice((array)$m->get('instagram_pages'), 0, 1) as $page) {
			if ($page['href'] !== '') {
				$json['contacts'][] = array('key' => 'instagram', 'label' => 'Instagram', 'href' => html_entity_decode($page['href'], ENT_QUOTES, 'UTF-8'));
			}
		}

		foreach (array_slice(array_filter((array)$m->get('phones'), 'trim'), 0, 1) as $phone) {
			$json['contacts'][] = array('key' => 'phone', 'label' => 'Подзвонити', 'href' => 'tel:+' . preg_replace('/\D/', '', $phone));
		}

		// Telegram — основний канал (так просив клієнт)
		usort($json['contacts'], function ($a, $b) {
			return ($a['key'] == 'telegram' ? 0 : 1) - ($b['key'] == 'telegram' ? 0 : 1);
		});

		$this->response->addHeader('X-Robots-Tag: noindex');
		$this->json($json);
	}

	/* ---------- Обране: додати / прибрати (для гостей — у сесії, як у OpenCart) ---------- */
	public function wishlist() {
		$json = array();
		$product_id = (int)$this->post('product_id', 0);

		$this->load->model('catalog/product');

		if (!$this->isPost() || !$product_id || !$this->model_catalog_product->getProduct($product_id)) {
			$json['error'] = 'Товар не знайдено.';
			$this->json($json);

			return;
		}

		if ($this->customer->isLogged()) {
			$this->load->model('account/wishlist');

			$ids = array();

			foreach ($this->model_account_wishlist->getWishlist() as $row) {
				$ids[] = (int)$row['product_id'];
			}

			// remove — кнопка у списку обраного: товар могли вже прибрати в іншій вкладці, і перемикач додав би його назад
			if (in_array($product_id, $ids) || $this->post('remove')) {
				$this->model_account_wishlist->deleteWishlist($product_id);
				$json['active'] = false;
			} else {
				$this->model_account_wishlist->addWishlist($product_id);
				$json['active'] = true;
			}

			$json['total'] = $this->model_account_wishlist->getTotalWishlist();
		} else {
			if (!isset($this->session->data['wishlist']) || !is_array($this->session->data['wishlist'])) {
				$this->session->data['wishlist'] = array();
			}

			$ids = array_map('intval', $this->session->data['wishlist']);

			if (in_array($product_id, $ids) || $this->post('remove')) {
				$ids = array_values(array_diff($ids, array($product_id)));
				$json['active'] = false;
			} else {
				$ids[] = $product_id;
				$json['active'] = true;
				$json['message'] = 'Додано в обране. <a href="' . $this->url->link('account/login', '', true) . '">Увійдіть</a>, щоб зберегти список назавжди.';
			}

			$this->session->data['wishlist'] = array_values(array_unique($ids));
			$json['total'] = count($this->session->data['wishlist']);
		}

		$this->json($json);
	}

	/* ---------- Вхід ---------- */
	public function login() {
		$json = array();

		if ($this->customer->isLogged()) {
			$json['redirect'] = $this->url->link('account/account', '', true);
			$this->json($json);

			return;
		}

		$this->load->model('account/customer');

		$email = trim((string)$this->post('email'));
		$password = (string)$this->post('password');

		if (!$this->isPost()) {
			$json['error'] = 'Некоректний запит.';
		} elseif ($email === '' || $password === '') {
			$json['errors'] = array_filter(array('email' => $email === '' ? 'Вкажіть e-mail.' : '', 'password' => $password === '' ? 'Вкажіть пароль.' : ''));
		} elseif ($this->guard('login', $json)) {
			$login_info = $this->model_account_customer->getLoginAttempts($email);

			if ($login_info && ($login_info['total'] >= $this->config->get('config_login_attempts')) && strtotime('-1 hour') < strtotime($login_info['date_modified'])) {
				$json['error'] = 'Забагато спроб входу. Спробуйте за годину або відновіть пароль.';
			}

			$customer_info = $this->model_account_customer->getCustomerByEmail($email);

			if (!$json && $customer_info && !$customer_info['status']) {
				$json['error'] = 'Акаунт ще не підтверджено. Ми повідомимо на e-mail, щойно перевіримо дані.';
			}

			if (!$json) {
				if (!$this->customer->login($email, $password)) {
					$json['error'] = 'Невірний e-mail або пароль.';
					$this->model_account_customer->addLoginAttempt($email);
				} else {
					$this->model_account_customer->deleteLoginAttempts($email);
					$this->model_extension_tiarecolor_guard->clear('login');
					$this->afterLogin();
					// «Запам'ятати мене»: вхід тримається 30 днів (cookie й термін сеансу — у модифікаторі), інакше — до закриття браузера
					$this->session->data['tc_remember'] = $this->post('remember') !== '' ? 1 : 0;
					$json['success'] = true;

					// сторінка, з якої OpenCart відправив на вхід (кабінет, обране, оформлення…)
					$back = str_replace('&amp;', '&', (string)$this->post('redirect'));

					if ($back && (strpos($back, $this->config->get('config_url')) === 0 || ($this->config->get('config_ssl') && strpos($back, $this->config->get('config_ssl')) === 0))) {
						$json['redirect'] = $back;
					} elseif (!empty($this->session->data['redirect']) && strpos($this->session->data['redirect'], $this->config->get('config_url')) === 0) {
						$json['redirect'] = str_replace('&amp;', '&', $this->session->data['redirect']);
						unset($this->session->data['redirect']);
					} elseif ($this->post('page') == 'login') {
						$json['redirect'] = $this->url->link('account/account', '', true);
					}
				}
			}
		}

		$this->json($json);
	}

	/* Те саме, що робить account/login після входу: адреси за замовчуванням, обране з сесії */
	private function afterLogin() {
		unset($this->session->data['guest']);

		$this->load->model('account/address');

		if ($this->config->get('config_tax_customer') == 'payment') {
			$this->session->data['payment_address'] = $this->model_account_address->getAddress($this->customer->getAddressId());
		}

		if ($this->config->get('config_tax_customer') == 'shipping') {
			$this->session->data['shipping_address'] = $this->model_account_address->getAddress($this->customer->getAddressId());
		}

		if (!empty($this->session->data['wishlist']) && is_array($this->session->data['wishlist'])) {
			$this->load->model('account/wishlist');

			foreach ($this->session->data['wishlist'] as $key => $product_id) {
				$this->model_account_wishlist->addWishlist($product_id);
				unset($this->session->data['wishlist'][$key]);
			}
		}
	}

	/* ---------- Реєстрація: покупець або майстер (група з підтвердженням) ---------- */
	public function register() {
		$json = array();

		if ($this->customer->isLogged()) {
			$json['redirect'] = $this->url->link('account/account', '', true);
			$this->json($json);

			return;
		}

		$this->load->model('account/customer');
		$this->load->model('account/customer_group');
		$this->load->model('extension/tiarecolor/theme');

		$p = $this->request->post;
		$firstname = trim((string)$this->post('firstname'));
		$lastname = trim((string)$this->post('lastname'));
		$email = trim((string)$this->post('email'));
		$telephone = trim((string)$this->post('telephone'));
		$password = (string)$this->post('password');

		// «Майстер / салон» — теж роздрібна група: ціни майстра відкриваються лише після перевірки документів
		// (кабінет → «Статус і верифікація» → адмін підтверджує в Покупці → «Заявки майстрів»)
		$as_master = $this->post('role') == 'master';
		$group_id = (int)$this->config->get('config_customer_group_id');

		if (!$this->isPost()) {
			$json['error'] = 'Некоректний запит.';
		} else {
			$errors = array();
			$phone = $this->theme()->phone($telephone);

			if (utf8_strlen($firstname) < 1 || utf8_strlen($firstname) > 32) {
				$errors['firstname'] = $firstname === '' ? 'Вкажіть ім’я.' : 'Ім’я — до 32 символів.';
			}

			if (utf8_strlen($lastname) < 1 || utf8_strlen($lastname) > 32) {
				$errors['lastname'] = $lastname === '' ? 'Вкажіть прізвище.' : 'Прізвище — до 32 символів.';
			}

			if ($phone === '') {
				$errors['telephone'] = $telephone === '' ? 'Вкажіть телефон.' : 'Перевірте номер: потрібно 10 цифр, наприклад 067 123 45 67.';
			}

			if (utf8_strlen($email) > 96 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
				$errors['email'] = $email === '' ? 'Вкажіть e-mail.' : 'Перевірте e-mail: має бути адреса на зразок name@gmail.com.';
			}

			if ($error = $this->passwordError($password)) {
				$errors['password'] = $error;
			}

			if ($this->config->get('config_account_id') && !$this->post('agree')) {
				$errors['agree'] = 'Потрібна згода з умовами та політикою конфіденційності.';
			}

			if ($errors) {
				$json['errors'] = $errors;
			} elseif ($this->guard('register', $json) && $this->model_account_customer->getTotalCustomersByEmail($email)) {
				$json['errors'] = array('email' => 'Цей e-mail уже зареєстровано. Увійдіть або відновіть пароль.');
			}

			$telephone = $phone;
		}

		if (!$json) {
			$this->model_account_customer->addCustomer(array(
				'customer_group_id' => $group_id,
				'firstname' => $firstname,
				'lastname'  => $lastname,
				'email'     => $email,
				'telephone' => $telephone,
				'password'  => $password,
				'newsletter' => 0
			));

			$this->model_account_customer->deleteLoginAttempts($email);

			$group = $this->model_account_customer_group->getCustomerGroup($group_id);

			if ($group && $group['approval']) {
				$json['message'] = 'Дякуємо! Акаунт створено — після перевірки ми надішлемо лист на ' . $email . ', і ви зможете увійти.' . ($as_master ? ' Документи майстра можна буде надіслати з кабінету.' : '');
			} else {
				$this->customer->login($email, $password);
				$this->afterLogin();

				if ($as_master) {
					// одразу до форми з документами; до підтвердження — роздрібні ціни
					$this->session->data['tc_master_welcome'] = true;
					$json['redirect'] = $this->url->link('extension/tiarecolor/account/verify', '', true);
				} else {
					$json['redirect'] = $this->url->link('account/account', '', true);
				}
			}
		}

		$this->json($json);
	}

	/* ---------- Кабінет: потрібен вхід ---------- */
	private function needLogin(&$json) {
		if (!$this->customer->isLogged()) {
			$json['redirect'] = $this->url->link('account/login', '', true);

			return true;
		}

		if (!$this->isPost()) {
			$json['error'] = 'Некоректний запит.';

			return true;
		}

		return false;
	}

	/* ---------- Особисті дані ---------- */
	public function profile() {
		$json = array();

		if (!$this->needLogin($json)) {
			$this->load->model('account/customer');

			$data = array(
				'firstname' => trim((string)$this->post('firstname')),
				'lastname'  => trim((string)$this->post('lastname')),
				'email'     => trim((string)$this->post('email')),
				'telephone' => trim((string)$this->post('telephone'))
			);
			$errors = array();
			$phone = $this->theme()->phone($data['telephone']);

			if (utf8_strlen($data['firstname']) < 1 || utf8_strlen($data['firstname']) > 32) {
				$errors['firstname'] = 'Вкажіть ім’я (до 32 символів).';
			}

			if (utf8_strlen($data['lastname']) < 1 || utf8_strlen($data['lastname']) > 32) {
				$errors['lastname'] = 'Вкажіть прізвище (до 32 символів).';
			}

			if (utf8_strlen($data['email']) > 96 || !filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
				$errors['email'] = 'Перевірте e-mail.';
			} elseif (utf8_strtolower($this->customer->getEmail()) != utf8_strtolower($data['email']) && $this->model_account_customer->getTotalCustomersByEmail($data['email'])) {
				$errors['email'] = 'Цей e-mail уже використовує інший акаунт.';
			}

			if ($data['telephone'] !== '' && $phone === '') {
				$errors['telephone'] = 'Перевірте номер телефону.';
			}

			$data['telephone'] = $phone;

			if ($errors) {
				$json['errors'] = $errors;
			}

			if (!$json) {
				$this->model_account_customer->editNewsletter($this->post('newsletter') ? 1 : 0);

				$info = $this->model_account_customer->getCustomer($this->customer->getId());
				$data['custom_field'] = $info['custom_field'] ? json_decode($info['custom_field'], true) : array();

				// editCustomer записує custom_field['account'] — зберігаємо наші поля (заявка майстра) окремим запитом
				$this->model_account_customer->editCustomer($this->customer->getId(), $data);
				$this->db->query("UPDATE " . DB_PREFIX . "customer SET custom_field = '" . $this->db->escape($info['custom_field']) . "' WHERE customer_id = '" . (int)$this->customer->getId() . "'");

				$json['success'] = true;
				// ім'я в меню кабінету — одразу нове
				$json['name'] = html_entity_decode(trim($data['firstname'] . ' ' . $data['lastname']), ENT_QUOTES, 'UTF-8');
				$json['initials'] = utf8_strtoupper(utf8_substr($data['firstname'], 0, 1) . utf8_substr($data['lastname'], 0, 1));
			}
		}

		$this->json($json);
	}

	/* ---------- Зміна пароля ---------- */
	public function password() {
		$json = array();

		if (!$this->needLogin($json)) {
			$password = (string)$this->post('password');
			$confirm = (string)$this->post('password2');
			$error = $this->passwordError($password);

			if ($error !== '') {
				$json['errors'] = array('password' => $error);
			} elseif ($password !== $confirm) {
				$json['errors'] = array('password2' => 'Паролі не збігаються.');
			} else {
				$this->load->model('account/customer');

				$this->model_account_customer->editPassword($this->customer->getEmail(), $password);

				$json['success'] = true;
			}
		}

		$this->json($json);
	}

	/* Адреси в кабінеті змінились: оформлення підставить основну, а не введене під час попередньої спроби */
	private function forgetDelivery() {
		foreach (array('firstname', 'lastname', 'telephone', 'shipping', 'city', 'city_ref', 'branch', 'branch_ref', 'locker', 'locker_ref', 'address') as $key) {
			unset($this->session->data['tc_checkout'][$key]);
		}

		unset($this->session->data['shipping_address'], $this->session->data['payment_address']);
	}

	/* ---------- Адреси: збереження (нова / редагування) ---------- */
	public function address_save() {
		$json = array();

		if (!$this->needLogin($json)) {
			$this->load->model('account/address');

			$address_id = (int)$this->post('address_id', 0);
			$recipient = trim(preg_replace('/\s+/u', ' ', (string)$this->post('recipient')));
			$phone = trim((string)$this->post('phone'));
			$city = trim((string)$this->post('city'));
			$branch = trim((string)$this->post('branch'));

			$errors = array();
			$phone = $this->theme()->phone($phone);
			$parts = explode(' ', $recipient, 2);

			if (count($parts) < 2) {
				$errors['recipient'] = 'Вкажіть отримувача: ім’я та прізвище.';
			} elseif (utf8_strlen($parts[0]) > 32 || utf8_strlen($parts[1]) > 32) {
				$errors['recipient'] = 'Ім’я та прізвище — до 32 символів кожне.';
			}

			if ($phone === '') {
				$errors['phone'] = 'Перевірте телефон отримувача.';
			}

			if (utf8_strlen($city) < 2 || utf8_strlen($city) > 128 || !preg_match('/\p{L}{2}/u', $city)) {
				$errors['city'] = 'Вкажіть місто.';
			}

			if (utf8_strlen($branch) < 1 || utf8_strlen($branch) > 128) {
				$errors['branch'] = 'Вкажіть відділення Нової пошти або адресу.';
			}

			if ($errors) {
				$json['errors'] = $errors;
			} elseif ($address_id && !$this->model_account_address->getAddress($address_id)) {
				$json['error'] = 'Адресу не знайдено.';
			}

			if (!$json) {
				// телефон отримувача зберігаємо в полі «Адреса 2» (окремого поля для телефону в адресі OpenCart немає)
				$data = array(
					'firstname' => $parts[0], 'lastname' => $parts[1],
					'company' => '', 'address_1' => $branch, 'address_2' => $phone, 'postcode' => '', 'city' => $city,
					'country_id' => (int)$this->config->get('config_country_id'), 'zone_id' => (int)$this->config->get('config_zone_id'),
					'custom_field' => array(), 'default' => $this->post('is_main') ? 1 : 0
				);

				if ($address_id) {
					$this->model_account_address->editAddress($address_id, $data);
				} else {
					$address_id = $this->model_account_address->addAddress($this->customer->getId(), $data);
				}

				// перша адреса — основна
				if (!$this->customer->getAddressId()) {
					$this->load->model('account/customer');
					$this->model_account_customer->editAddressId($this->customer->getId(), $address_id);
				}

				$this->forgetDelivery();

				$json['redirect'] = $this->url->link('account/address', '', true);
			}
		}

		$this->json($json);
	}

	public function address_delete() {
		$json = array();

		if (!$this->needLogin($json)) {
			$this->load->model('account/address');

			$address_id = (int)$this->post('address_id', 0);

			if (!$this->model_account_address->getAddress($address_id)) {
				$json['error'] = 'Адресу не знайдено.';
			} else {
				$this->model_account_address->deleteAddress($address_id);

				// основну видалили — основною стає перша з решти
				if ((int)$this->customer->getAddressId() == $address_id || !$this->customer->getAddressId()) {
					$rest = $this->model_account_address->getAddresses();
					$this->load->model('account/customer');
					$this->model_account_customer->editAddressId($this->customer->getId(), $rest ? (int)key($rest) : 0);
				}

				$this->forgetDelivery();

				$json['success'] = true;
			}
		}

		$this->json($json);
	}

	public function address_default() {
		$json = array();

		if (!$this->needLogin($json)) {
			$this->load->model('account/address');

			$address_id = (int)$this->post('address_id', 0);

			if (!$this->model_account_address->getAddress($address_id)) {
				$json['error'] = 'Адресу не знайдено.';
			} else {
				$this->load->model('account/customer');
				$this->model_account_customer->editAddressId($this->customer->getId(), $address_id);
				$this->forgetDelivery();

				$json['success'] = true;
			}
		}

		$this->json($json);
	}

	/* ---------- Повторити замовлення: усі товари з опціями → кошик ---------- */
	public function reorder() {
		$json = array();

		if (!$this->needLogin($json)) {
			$this->load->model('account/order');
			$this->load->model('catalog/product');

			$order_id = (int)$this->post('order_id', 0);
			$order = $this->model_account_order->getOrder($order_id);
			$added = $gone = $less = $full = 0;
			$sell = (bool)$this->config->get('config_stock_checkout');   // чи можна замовити те, чого немає на складі
			$have = array();   // скільки кожного товару вже в кошику

			foreach ($this->cart->getProducts() as $item) {
				$have[(int)$item['product_id']] = (isset($have[(int)$item['product_id']]) ? $have[(int)$item['product_id']] : 0) + (int)$item['quantity'];

				foreach ($item['option'] as $option) {
					$key = 'v' . (int)$option['product_option_value_id'];
					$have[$key] = (isset($have[$key]) ? $have[$key] : 0) + (int)$item['quantity'];
				}
			}

			if ($order) {
				foreach ($this->model_account_order->getOrderProducts($order_id) as $product) {
					$info = $this->model_catalog_product->getProduct($product['product_id']);
					$quantity = (int)$product['quantity'];
					$in = isset($have[(int)$product['product_id']]) ? $have[(int)$product['product_id']] : 0;
					$stock = $info ? (int)$info['quantity'] - $in : 0;

					$options = $values = $chosen = array();

					foreach ($this->model_account_order->getOrderOptions($order_id, $product['order_product_id']) as $option) {
						if ($option['type'] == 'select' || $option['type'] == 'radio' || $option['type'] == 'image') {
							$options[$option['product_option_id']] = $option['product_option_value_id'];
							$values[] = (int)$option['product_option_value_id'];
						} elseif ($option['type'] == 'checkbox') {
							$options[$option['product_option_id']][] = $option['product_option_value_id'];
							$values[] = (int)$option['product_option_value_id'];
						} elseif (in_array($option['type'], array('text', 'textarea', 'date', 'datetime', 'time'))) {
							$options[$option['product_option_id']] = $option['value'];
						}
					}

					// варіант (об'єм, відтінок) могли прибрати з товару, або тепер його треба обрати
					$exists = true;

					foreach ($info ? $this->model_catalog_product->getProductOptions($product['product_id']) : array() as $option) {
						if ($option['required'] && !isset($options[$option['product_option_id']])) {
							$exists = false;
						}

						foreach ((array)$option['product_option_value'] as $value) {
							if (in_array((int)$value['product_option_value_id'], $values)) {
								$key = 'v' . (int)$value['product_option_value_id'];
								$values = array_diff($values, array((int)$value['product_option_value_id']));
								$chosen[] = $key;

								if ($value['subtract']) {
									$stock = min($stock, (int)$value['quantity'] - (isset($have[$key]) ? $have[$key] : 0));
								}
							}
						}
					}

					// товару чи варіанта вже немає в продажу або в наявності; товар без ціни замовити не можна
					if (!$info || (float)$info['price'] <= 0 || !$exists || $values || (!$sell && $stock < max(1, (int)$info['minimum'] - $in))) {
						if ($info && (float)$info['price'] > 0 && $exists && !$values && $in > 0) {
							$full++;   // усе, що є, вже в кошику
						} else {
							$gone++;
						}

						continue;
					}

					if (!$sell && $stock < $quantity) {
						$quantity = $stock;
						$less++;
					}

					$this->cart->add($product['product_id'], $quantity, $options);
					$have[(int)$product['product_id']] = $in + $quantity;

					foreach ($chosen as $key) {
						$have[$key] = (isset($have[$key]) ? $have[$key] : 0) + $quantity;
					}

					$added++;
				}
			}

			if ($added) {
				$this->resetCheckout();
				$json['redirect'] = $this->url->link('checkout/cart');

				if ($gone || $less || $full) {
					$this->session->data['tc_reorder_note'] = ($gone ? 'Частини товарів із замовлення №' . $order_id . ' зараз немає в наявності — решту додано в кошик.' : 'Товари із замовлення №' . $order_id . ' додано в кошик.') . ($less || $full ? ' Деяких залишилось менше, ніж ви замовляли, — перевірте кількість.' : '');
				}
			} elseif ($full) {
				$this->session->data['tc_reorder_note'] = 'Усе, що є в наявності із замовлення №' . $order_id . ', уже в кошику.';
				$json['redirect'] = $this->url->link('checkout/cart');
			} else {
				$json['error'] = 'Товарів із цього замовлення зараз немає в наявності.';
			}
		}

		$this->json($json);
	}

	/* ---------- Форма «Напишіть нам» (контакти): лист на e-mail магазину ---------- */
	public function contact() {
		$json = array();

		$name = trim((string)$this->post('name'));
		$phone = trim((string)$this->post('phone'));
		$message = trim((string)$this->post('message'));

		if (!$this->isPost()) {
			$json['error'] = 'Некоректний запит.';
		} elseif ($this->post('website') !== '') {
			// приховане поле заповнюють лише боти — відповідаємо «успіхом», лист не надсилаємо
			$json['success'] = true;
		} else {
			$errors = array();
			$phone = $this->theme()->phone($phone);

			if (utf8_strlen($name) < 2 || utf8_strlen($name) > 32) {
				$errors['name'] = 'Вкажіть ім’я (від 2 до 32 символів).';
			}

			if ($phone === '') {
				$errors['phone'] = 'Перевірте номер телефону.';
			}

			if (utf8_strlen($message) > 3000) {
				$errors['message'] = 'Повідомлення задовге (до 3000 символів).';
			}

			if ($errors) {
				$json['errors'] = $errors;
			} else {
				$this->guard('contact', $json);
			}
		}

		if (!$json) {
			require_once(DIR_SYSTEM . 'library/tiarecolor/mail.php');

			$this->load->model('extension/tiarecolor/theme');

			$m = TiarecolorMail::styles();
			$e = function ($value) {
				return htmlspecialchars(html_entity_decode($value, ENT_QUOTES, 'UTF-8'), ENT_QUOTES, 'UTF-8');
			};
			$tel = preg_replace('/[^\d+]/', '', html_entity_decode($phone, ENT_QUOTES, 'UTF-8'));
			$body  = '<p style="' . $m['label'] . '">Форма «Контакти» · ' . date('d.m.Y H:i') . '</p>';
			$body .= '<h1 class="tc-h1" style="' . $m['h1'] . '">Повідомлення з сайту</h1>';
			$body .= TiarecolorMail::rows(array(
				'Ім’я'    => '<b>' . $e($name) . '</b>',
				'Телефон' => '<a href="tel:' . $tel . '" style="' . $m['link'] . '">' . $e($phone) . '</a>'
			));

			if ($message !== '') {
				$body .= '<p style="' . $m['h2'] . '">Повідомлення</p><p style="' . $m['p'] . '">' . nl2br($e($message), false) . '</p>';
			}

			$body .= '<p style="margin:26px 0 6px;text-align:center;"><a class="tc-btn" href="tel:' . $tel . '" style="' . $m['btn'] . '">Зателефонувати</a></p>';

			try {
				TiarecolorMail::send($this->config, $this->config->get('config_email'), 'Повідомлення з сайту: ' . html_entity_decode($name, ENT_QUOTES, 'UTF-8'), TiarecolorMail::layout($this->model_extension_tiarecolor_theme->mailBrand(), 'Повідомлення з сайту', $body));

				$json['success'] = true;
			} catch (\Exception $e) {
				$this->log->write('Tiarecolor contact form: ' . $e->getMessage());
				$json['error'] = 'Не вдалося надіслати повідомлення. Зателефонуйте нам, будь ласка.';
			}
		}

		$this->json($json);
	}

	/* ---------- Відновлення пароля: лист з посиланням (стандартна подія mail/forgotten) ---------- */
	public function forgotten() {
		$json = array();

		$this->load->model('account/customer');

		$email = trim((string)$this->post('email'));

		if (!$this->isPost()) {
			$json['error'] = 'Некоректний запит.';
		} elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
			$json['errors'] = array('email' => $email === '' ? 'Вкажіть e-mail.' : 'Перевірте e-mail.');
		} elseif ($this->guard('forgotten', $json)) {
			$customer_info = $this->model_account_customer->getCustomerByEmail($email);

			// чи є такий акаунт — не кажемо: інакше формою можна перевіряти, хто тут зареєстрований
			if ($customer_info && $customer_info['status']) {
				$this->model_account_customer->editCode($email, token(40));
			}

			$json['success'] = true;
		}

		$this->json($json);
	}
}
