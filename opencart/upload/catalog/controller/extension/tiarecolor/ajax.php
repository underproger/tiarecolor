<?php
/**
 * Tiarecolor — AJAX-дії теми (відповідь JSON): кошик, обране, вхід / реєстрація / відновлення пароля.
 * Логіка та сама, що в стандартних контролерах OpenCart (account/login, account/register, account/forgotten,
 * checkout/cart), але без перенаправлень — щоб працювати з модальних вікон макета.
 */
class ControllerExtensionTiarecolorAjax extends Controller {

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

	private function resetCheckout() {
		unset($this->session->data['shipping_method']);
		unset($this->session->data['shipping_methods']);
		unset($this->session->data['payment_method']);
		unset($this->session->data['payment_methods']);
		unset($this->session->data['reward']);
	}

	/* ---------- Кошик: кількість ---------- */
	public function cart_update() {
		$json = array();
		$key = $this->post('key');
		$quantity = max(1, min(999, (int)$this->post('quantity', 1)));

		if ($this->isPost() && $key !== '') {
			$this->cart->update($key, $quantity);
			$this->resetCheckout();
			$json['success'] = true;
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

			if (in_array($product_id, $ids)) {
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

			if (in_array($product_id, $ids)) {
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

		if (!$this->isPost() || $email === '' || $password === '') {
			$json['error'] = 'Вкажіть e-mail і пароль.';
		} else {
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
					$this->afterLogin();
					$json['success'] = true;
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

		$group_id = $this->post('role') == 'master' ? (int)$this->model_extension_tiarecolor_theme->get('master_group_id') : (int)$this->config->get('config_customer_group_id');
		$display = (array)$this->config->get('config_customer_group_display');

		if (!in_array($group_id, array_map('intval', $display))) {
			$group_id = (int)$this->config->get('config_customer_group_id');
		}

		if (!$this->isPost()) {
			$json['error'] = 'Некоректний запит.';
		} elseif (utf8_strlen($firstname) < 1 || utf8_strlen($firstname) > 32) {
			$json['error'] = 'Вкажіть ім’я (до 32 символів).';
		} elseif (utf8_strlen($lastname) < 1 || utf8_strlen($lastname) > 32) {
			$json['error'] = 'Вкажіть прізвище (до 32 символів).';
		} elseif (utf8_strlen($email) > 96 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
			$json['error'] = 'Перевірте e-mail.';
		} elseif ($this->model_account_customer->getTotalCustomersByEmail($email)) {
			$json['error'] = 'Цей e-mail уже зареєстровано. Увійдіть або відновіть пароль.';
		} elseif (utf8_strlen($telephone) < 10 || utf8_strlen($telephone) > 32) {
			$json['error'] = 'Перевірте номер телефону.';
		} elseif (utf8_strlen(html_entity_decode($password, ENT_QUOTES, 'UTF-8')) < 4 || utf8_strlen(html_entity_decode($password, ENT_QUOTES, 'UTF-8')) > 40) {
			$json['error'] = 'Пароль — від 4 до 40 символів.';
		} elseif ($this->config->get('config_account_id') && !$this->post('agree')) {
			$json['error'] = 'Потрібна згода з умовами та політикою конфіденційності.';
		}

		// обов'язкові додаткові поля групи (якщо їх додадуть в адмінці) — реєстрація з вікна неможлива, ведемо на повну форму
		if (!$json) {
			$this->load->model('account/custom_field');

			foreach ($this->model_account_custom_field->getCustomFields($group_id) as $custom_field) {
				if ($custom_field['location'] == 'account' && $custom_field['required']) {
					$json['redirect'] = $this->url->link('account/register', '', true);
				}
			}

			if ($this->config->get('captcha_' . $this->config->get('config_captcha') . '_status') && in_array('register', (array)$this->config->get('config_captcha_page'))) {
				$json['redirect'] = $this->url->link('account/register', '', true);
			}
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
				$json['message'] = 'Дякуємо! Акаунт створено — після перевірки статусу майстра ми надішлемо лист на ' . $email . ', і ви зможете увійти.';
			} else {
				$this->customer->login($email, $password);
				$this->afterLogin();
				$json['redirect'] = $this->url->link('account/account', '', true);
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
		} elseif (utf8_strlen($name) < 2 || utf8_strlen($name) > 32) {
			$json['error'] = 'Вкажіть ім’я.';
		} elseif (utf8_strlen(preg_replace('/\D/', '', $phone)) < 10) {
			$json['error'] = 'Перевірте номер телефону.';
		} elseif (utf8_strlen($message) > 3000) {
			$json['error'] = 'Повідомлення задовге (до 3000 символів).';
		}

		if (!$json) {
			$text  = 'Ім’я: ' . html_entity_decode($name, ENT_QUOTES, 'UTF-8') . "\n";
			$text .= 'Телефон: ' . html_entity_decode($phone, ENT_QUOTES, 'UTF-8') . "\n\n";
			$text .= html_entity_decode($message, ENT_QUOTES, 'UTF-8');

			try {
				$mail = new Mail($this->config->get('config_mail_engine'));
				$mail->parameter = $this->config->get('config_mail_parameter');
				$mail->smtp_hostname = $this->config->get('config_mail_smtp_hostname');
				$mail->smtp_username = $this->config->get('config_mail_smtp_username');
				$mail->smtp_password = html_entity_decode($this->config->get('config_mail_smtp_password'), ENT_QUOTES, 'UTF-8');
				$mail->smtp_port = $this->config->get('config_mail_smtp_port');
				$mail->smtp_timeout = $this->config->get('config_mail_smtp_timeout');

				$mail->setTo($this->config->get('config_email'));
				$mail->setFrom($this->config->get('config_email'));
				$mail->setSender(html_entity_decode($this->config->get('config_name'), ENT_QUOTES, 'UTF-8'));
				$mail->setSubject('Повідомлення з сайту: ' . html_entity_decode($name, ENT_QUOTES, 'UTF-8'));
				$mail->setText($text);
				$mail->send();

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

		if (!$this->isPost() || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
			$json['error'] = 'Перевірте e-mail.';
		} else {
			$customer_info = $this->model_account_customer->getCustomerByEmail($email);

			if (!$customer_info) {
				$json['error'] = 'Акаунт з таким e-mail не знайдено.';
			} elseif (!$customer_info['status']) {
				$json['error'] = 'Акаунт ще не підтверджено.';
			} else {
				$this->model_account_customer->editCode($email, token(40));
				$json['success'] = true;
			}
		}

		$this->json($json);
	}
}
