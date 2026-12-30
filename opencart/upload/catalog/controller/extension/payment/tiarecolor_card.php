<?php
/**
 * Tiarecolor — «Оплата карткою онлайн», Apple Pay і Google Pay (mono або LiqPay; без ключів — посилання надсилає менеджер).
 *
 *  index    — кнопка підтвердження, яку натискає сторінка оформлення
 *  confirm  — замовлення отримує статус «Очікує оплати»; далі go або сторінка «Дякуємо»
 *  go       — перехід на сторінку оплати (посилання з листа, кабінету, «Дякуємо», від менеджера)
 *  back     — повернення покупця з оплати: перевіряє результат у сервісу й показує «Дякуємо»
 *  mono, liqpay — сповіщення сервісів (адреси передаються з кожним платежем, у кабінеті сервісу нічого вписувати не треба)
 *  sync     — JSON для сторінки «Дякуємо» й адмінки: перевірити стан зараз
 *  pending  — перевірити всі незавершені оплати (адмінка, планувальник хостингу)
 *
 * go, back, sync і pending працюють лише з підписом в адресі.
 */
class ControllerExtensionPaymentTiarecolorCard extends Controller {
	private function model() {
		$this->load->model('extension/payment/tiarecolor_card');

		return $this->model_extension_payment_tiarecolor_card;
	}

	public function index() {
		return '<input type="button" value="Підтвердити" id="button-confirm" class="btn btn--dark">'
			. '<script>$("#button-confirm").on("click", function () {'
			. '$.ajax({ url: "index.php?route=extension/payment/tiarecolor_card/confirm", type: "post", dataType: "json", cache: false, success: function (json) { if (json.redirect) location = json.redirect; } });'
			. '});</script>';
	}

	public function confirm() {
		$json = array();

		if (isset($this->session->data['payment_method']['code'], $this->session->data['order_id']) && $this->session->data['payment_method']['code'] == 'tiarecolor_card') {
			// лист про замовлення не повинен зламати JSON, якщо поштовий сервер не відповідає
			$this->config->set('config_error_display', 0);
			$this->load->model('checkout/order');

			$order_id = (int)$this->session->data['order_id'];
			$online = $this->model()->online();

			$this->model_checkout_order->addOrderHistory($order_id, $this->model()->waitStatus(), $online ? '' : trim((string)$this->config->get('payment_tiarecolor_card_text')), true);

			if ($online) {
				// замовлення вже прийняте: кошик очищаємо тут, бо покупець може заплатити й не повернутися на сайт
				$this->finish($order_id);
				$json['redirect'] = $this->model()->link('go', $order_id);
			} else {
				$json['redirect'] = str_replace('&amp;', '&', $this->url->link('checkout/success'));
			}
		}

		$this->json($json);
	}

	// те саме прибирання сесії, що й у checkout/success
	private function finish($order_id) {
		$this->remember($order_id);
		$this->cart->clear();

		foreach (array('shipping_method', 'shipping_methods', 'payment_method', 'payment_methods', 'guest', 'comment', 'order_id', 'coupon', 'reward', 'voucher', 'vouchers', 'totals', 'tc_bonus', 'tc_checkout') as $key) {
			unset($this->session->data[$key]);
		}
	}

	// «Дякуємо» показує саме це замовлення
	private function remember($order_id) {
		$this->session->data['tc_last_order'] = $this->session->data['last_order_id'] = $order_id;
	}

	public function go() {
		if (!$order_id = $this->signed()) {
			return;
		}

		if ($this->preview($order_id)) {
			return;
		}

		$start = $this->model()->start($order_id);

		if (isset($start['url'])) {
			$this->response->redirect($start['url']);

			return;
		}

		if (isset($start['action'])) {
			$fields = '';

			foreach ($start['fields'] as $name => $value) {
				$fields .= '<input type="hidden" name="' . $name . '" value="' . htmlspecialchars($value, ENT_QUOTES, 'UTF-8') . '">';
			}

			$this->response->addHeader('Cache-Control: no-store');
			$this->response->setOutput('<!DOCTYPE html><html lang="uk"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex"><title>Перехід до оплати</title>'
				. '<style>body{margin:0;min-height:100vh;display:grid;place-items:center;font:16px/1.5 system-ui,sans-serif;color:#222;text-align:center}button{margin-top:16px;padding:14px 34px;border:0;border-radius:999px;background:#222;color:#fff;font:inherit;font-weight:700;cursor:pointer}</style></head>'
				. '<body><form id="pay" method="post" action="' . htmlspecialchars($start['action'], ENT_QUOTES, 'UTF-8') . '" accept-charset="utf-8">' . $fields . '<div>Переходимо на захищену сторінку оплати…</div><button type="submit">Перейти до оплати</button></form>'
				. '<script>document.getElementById("pay").submit();</script></body></html>');

			return;
		}

		$this->remember($order_id);

		if (isset($start['error'])) {
			$this->session->data['tc_pay_error'] = $start['error'];
		}

		$this->response->redirect($this->url->link('checkout/success', '', true));
	}

	public function back() {
		if (!$order_id = $this->signed()) {
			return;
		}

		// повернення запитом POST з іншого сайту приходить без cookie сесії: нову не заводимо (інакше покупець вийшов би з акаунта), а переходимо сюди ж через GET
		if ($this->request->server['REQUEST_METHOD'] == 'POST') {
			header_remove('Set-Cookie');
			$this->response->redirect($this->model()->link('back', $order_id), 303);

			return;
		}

		$this->model()->sync($order_id);
		$this->remember($order_id);
		$this->response->redirect($this->url->link('checkout/success', '', true));
	}

	public function sync() {
		$json = array('status' => '');

		if ($order_id = $this->signed(true)) {
			$this->model()->sync($order_id, !empty($this->request->get['paid']));

			$last = $this->model()->last($order_id);
			$json['status'] = $last ? $last['status'] : 'none';
			$json['refunded'] = $last ? (int)$last['refunded'] : 0;
		}

		$this->json($json);
	}

	public function pending() {
		$this->config->set('config_error_display', 0);
		$key = isset($this->request->get['key']) ? (string)$this->request->get['key'] : '';

		$this->json(array('checked' => hash_equals($this->model()->key(0), $key) && $this->model()->online() ? $this->model()->pending() : 0));
	}

	/* Менеджер надсилає посилання у Viber чи Telegram — месенджер сам відкриває його, щоб показати картку. Рахунок для нього не створюємо, лише назва й сума.
	   Вбудовані браузери месенджерів сюди не потрапляють: там уже справжній покупець */
	private function preview($order_id) {
		$agent = isset($this->request->server['HTTP_USER_AGENT']) ? (string)$this->request->server['HTTP_USER_AGENT'] : '';

		// CUBOT — телефони, а не робот
		if (isset($this->request->get['open']) || !preg_match('/(?<!cu)bot\b|crawler|spider|facebookexternalhit|skypeuripreview|^whatsapp|^viber/i', $agent)) {
			return false;
		}

		$order = $this->model()->order($order_id);
		$title = 'Оплата замовлення №' . $order_id . ', ' . html_entity_decode($this->config->get('config_name'), ENT_QUOTES, 'UTF-8');
		$text = number_format($order['amount'] / 100, $order['amount'] % 100 ? 2 : 0, ',', ' ') . ' грн. Карткою, через Apple Pay або Google Pay';
		$e = function ($s) { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); };

		$this->response->addHeader('Cache-Control: no-store');
		$this->response->setOutput('<!DOCTYPE html><html lang="uk"><head><meta charset="utf-8"><meta name="robots" content="noindex"><title>' . $e($title) . '</title><meta property="og:title" content="' . $e($title) . '"><meta property="og:description" content="' . $e($text) . '"><meta property="og:type" content="website"></head><body><p>' . $e($title . ': ' . $text) . '</p><p><a rel="nofollow" href="' . $e($this->model()->link('go', $order_id) . '&open=1') . '">Перейти до оплати</a></p></body></html>');

		return true;
	}

	public function mono() {
		$hook = $this->model()->pay()->monoHook((string)file_get_contents('php://input'), isset($this->request->server['HTTP_X_SIGN']) ? $this->request->server['HTTP_X_SIGN'] : '');
		$this->hook('mono', $hook);
	}

	public function liqpay() {
		$hook = $this->model()->pay()->liqpayHook(isset($this->request->post['data']) ? (string)$this->request->post['data'] : '', isset($this->request->post['signature']) ? (string)$this->request->post['signature'] : '');
		$this->hook('liqpay', $hook);
	}

	private function hook($service, $hook) {
		$this->config->set('config_error_display', 0);

		if (!$hook) {
			$this->response->addHeader('HTTP/1.1 403 Forbidden');
			$this->response->setOutput('signature');

			return;
		}

		// невідомий рахунок (наприклад, виставлений вручну в кабінеті сервісу) — підтверджуємо й нічого не робимо
		if (($row = $this->model()->find($service, $hook['id'])) && !$this->model()->hook($row, $hook['state'])) {
			$this->response->addHeader('HTTP/1.1 503 Service Unavailable');
			$this->response->setOutput('busy');

			return;
		}

		$this->response->setOutput('OK');
	}

	// номер замовлення, якщо підпис у посиланні правильний
	private function signed($quiet = false) {
		$order_id = isset($this->request->get['order_id']) ? (int)$this->request->get['order_id'] : 0;
		$key = isset($this->request->get['key']) ? (string)$this->request->get['key'] : '';

		if ($order_id && hash_equals($this->model()->key($order_id), $key) && $this->model()->order($order_id)) {
			return $order_id;
		}

		if (!$quiet) {
			$this->response->redirect($this->url->link('common/home'));
		}

		return 0;
	}

	private function json($json) {
		$this->response->addHeader('Content-Type: application/json');
		$this->response->addHeader('Cache-Control: no-store');
		$this->response->setOutput(json_encode($json));
	}
}
