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

			if (utf8_strlen($data['firstname']) < 1 || utf8_strlen($data['firstname']) > 32) {
				$json['error'] = 'Вкажіть ім’я.';
			} elseif (utf8_strlen($data['lastname']) < 1 || utf8_strlen($data['lastname']) > 32) {
				$json['error'] = 'Вкажіть прізвище.';
			} elseif (utf8_strlen($data['email']) > 96 || !filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
				$json['error'] = 'Перевірте e-mail.';
			} elseif (utf8_strtolower($this->customer->getEmail()) != utf8_strtolower($data['email']) && $this->model_account_customer->getTotalCustomersByEmail($data['email'])) {
				$json['error'] = 'Цей e-mail уже використовує інший акаунт.';
			} elseif ($data['telephone'] !== '' && utf8_strlen(preg_replace('/\D/', '', $data['telephone'])) < 10) {
				$json['error'] = 'Перевірте номер телефону.';
			}

			if (!$json) {
				$info = $this->model_account_customer->getCustomer($this->customer->getId());
				$data['custom_field'] = $info['custom_field'] ? json_decode($info['custom_field'], true) : array();

				// editCustomer записує custom_field['account'] — зберігаємо наші поля (заявка майстра) окремим запитом
				$this->model_account_customer->editCustomer($this->customer->getId(), $data);
				$this->db->query("UPDATE " . DB_PREFIX . "customer SET custom_field = '" . $this->db->escape($info['custom_field']) . "' WHERE customer_id = '" . (int)$this->customer->getId() . "'");

				$json['success'] = true;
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
			$length = utf8_strlen(html_entity_decode($password, ENT_QUOTES, 'UTF-8'));

			if ($length < 4 || $length > 40) {
				$json['error'] = 'Пароль — від 4 до 40 символів.';
			} elseif ($password !== $confirm) {
				$json['error'] = 'Паролі не збігаються.';
			} else {
				$this->load->model('account/customer');

				$this->model_account_customer->editPassword($this->customer->getEmail(), $password);

				$json['success'] = true;
			}
		}

		$this->json($json);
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

			if (utf8_strlen($recipient) < 3) {
				$json['error'] = 'Вкажіть отримувача: ім’я та прізвище.';
			} elseif (utf8_strlen(preg_replace('/\D/', '', $phone)) < 10) {
				$json['error'] = 'Перевірте телефон отримувача.';
			} elseif (utf8_strlen($city) < 2) {
				$json['error'] = 'Вкажіть місто.';
			} elseif (utf8_strlen($branch) < 1 || utf8_strlen($branch) > 128) {
				$json['error'] = 'Вкажіть відділення Нової пошти або адресу.';
			} elseif ($address_id && !$this->model_account_address->getAddress($address_id)) {
				$json['error'] = 'Адресу не знайдено.';
			}

			if (!$json) {
				$parts = explode(' ', $recipient, 2);

				// телефон отримувача зберігаємо в полі «Адреса 2» (окремого поля для телефону в адресі OpenCart немає)
				$data = array(
					'firstname' => utf8_substr($parts[0], 0, 32), 'lastname' => isset($parts[1]) ? utf8_substr($parts[1], 0, 32) : '',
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

				unset($this->session->data['shipping_address'], $this->session->data['payment_address']);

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
			$added = 0;

			if ($order) {
				foreach ($this->model_account_order->getOrderProducts($order_id) as $product) {
					if (!$this->model_catalog_product->getProduct($product['product_id'])) {
						continue;
					}

					$options = array();

					foreach ($this->model_account_order->getOrderOptions($order_id, $product['order_product_id']) as $option) {
						if ($option['type'] == 'select' || $option['type'] == 'radio' || $option['type'] == 'image') {
							$options[$option['product_option_id']] = $option['product_option_value_id'];
						} elseif ($option['type'] == 'checkbox') {
							$options[$option['product_option_id']][] = $option['product_option_value_id'];
						} elseif (in_array($option['type'], array('text', 'textarea', 'date', 'datetime', 'time'))) {
							$options[$option['product_option_id']] = $option['value'];
						}
					}

					$this->cart->add($product['product_id'], $product['quantity'], $options);
					$added++;
				}
			}

			if ($added) {
				$this->resetCheckout();
				$json['redirect'] = $this->url->link('checkout/cart');
			} else {
				$json['error'] = 'Товарів із цього замовлення вже немає в продажу.';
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
