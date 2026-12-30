<?php
/**
 * Tiarecolor — онлайн-оплата карткою, Apple Pay і Google Pay: mono (plata by mono) або LiqPay.
 *
 *  mono   — рахунок створюється запитом invoice/create, покупець переходить на pageUrl; результат приходить на webHookUrl
 *           з підписом X-Sign (ECDSA) і перевіряється запитом invoice/status.
 *  LiqPay — підписана форма на /api/3/checkout; результат приходить на server_url, перевіряється запитом status.
 *
 *  Клас лише розмовляє із сервісом. Замовлення й таблицю oc_tiarecolor_payment веде model/extension/payment/tiarecolor_card.
 *  Ключі — в налаштуваннях розширення «Оплата карткою онлайн» (адмінка → Система → Онлайн-оплата).
 */
class TiarecolorPay {
	const MONO = 'https://api.monobank.ua';
	const LIQPAY = 'https://www.liqpay.ua/api/';
	const NAMES = array('mono' => 'mono', 'liqpay' => 'LiqPay');
	// LiqPay чекає покупця: не введено код банку, не відскановано QR… Для сайту це «не завершено», але покупець ще може підтвердити
	const UNFINISHED = array('3ds_verify', 'captcha_verify', 'cvv_verify', 'ivr_verify', 'otp_verify', 'password_verify', 'phone_verify', 'pin_verify', 'senderapp_verify', 'wait_qr', 'wait_sender', 'prepared');
	// гроші з картки вже списано або заблоковано, рішення — за банком чи магазином: платити вдруге не пропонуємо
	const TAKEN = array('wait_accept', 'wait_card', 'wait_secure', 'wait_reserve', 'hold_wait', 'hold');

	public $error = '';
	private $config;
	private $log;

	public function __construct($config, $log = null) {
		$this->config = $config;
		$this->log = $log;
	}

	/** Обраний сервіс, якщо для нього вписані ключі; '' — оплата за посиланням від менеджера */
	public function service() {
		$service = (string)$this->config->get('payment_tiarecolor_card_service');

		return isset(self::NAMES[$service]) && $this->hasKeys($service) ? $service : '';
	}

	public function hasKeys($service) {
		return $service == 'mono' ? $this->key('mono_token') !== '' : ($this->key('liqpay_public') !== '' && $this->key('liqpay_private') !== '');
	}

	/** Тестові ключі LiqPay починаються з sandbox_. Тестовий токен mono на вигляд не відрізняється від робочого */
	public function test($service) {
		return $service == 'liqpay' && strpos($this->key('liqpay_public'), 'sandbox_') === 0;
	}

	private function key($name) {
		return trim(html_entity_decode((string)$this->config->get('payment_tiarecolor_card_' . $name), ENT_QUOTES, 'UTF-8'));
	}

	/** Підпис посилання на оплату: без нього чуже замовлення не відкрити */
	public static function sign($config, $order_id) {
		return substr(hash_hmac('sha256', 'tiarecolor-pay-' . (int)$order_id, (string)$config->get('config_encryption') . DB_DATABASE . DB_PASSWORD), 0, 24);
	}

	/* ---------- Початок оплати ---------- */

	/**
	 * $order: order_id, amount (копійки), description, email; $lines — кошик (див. basket()); $urls: back, hook; $ref — наш номер спроби.
	 * Відповідь: array(id, url) — перейти за посиланням; array(id, action, fields) — надіслати форму; null — помилка.
	 */
	public function create($service, $order, $lines, $urls, $ref) {
		return $service == 'mono' ? $this->createMono($order, $lines, $urls) : $this->liqpayForm($order, $urls, $ref);
	}

	private function createMono($order, $lines, $urls) {
		$info = array('reference' => (string)$order['order_id'], 'destination' => $order['description'], 'comment' => $order['description']);

		if ($order['email'] !== '') {
			$info['customerEmails'] = array($order['email']);
		}

		if ($lines) {
			$info['basketOrder'] = $lines;
		}

		$data = array('amount' => (int)$order['amount'], 'ccy' => 980, 'merchantPaymInfo' => $info, 'redirectUrl' => $urls['back'], 'webHookUrl' => $urls['hook'], 'validity' => 86400, 'paymentType' => 'debit');
		$json = $this->mono('POST', '/api/merchant/invoice/create', $data);

		// кошик потрібен лише для чека: якщо сервіс його не прийняв, оплату все одно починаємо
		if (!$json && $this->http >= 400 && $this->http < 500 && $lines && !in_array($this->http, array(401, 403, 429))) {
			unset($data['merchantPaymInfo']['basketOrder']);
			$json = $this->mono('POST', '/api/merchant/invoice/create', $data);
		}

		if (!$json || empty($json['invoiceId']) || empty($json['pageUrl'])) {
			return null;
		}

		return array('id' => $json['invoiceId'], 'url' => $json['pageUrl']);
	}

	public function liqpayForm($order, $urls, $ref) {
		return array('id' => $ref, 'action' => (defined('TC_LIQPAY_API') ? TC_LIQPAY_API : self::LIQPAY) . '3/checkout', 'fields' => $this->liqpaySign(array(
			'version' => 3, 'public_key' => $this->key('liqpay_public'), 'action' => 'pay', 'amount' => round($order['amount'] / 100, 2), 'currency' => 'UAH',
			'description' => $order['description'], 'order_id' => $ref, 'language' => 'uk', 'result_url' => $urls['back'], 'server_url' => $urls['hook']
		)));
	}

	/**
	 * Кошик для чека: сума рядків має дорівнювати сумі оплати до копійки, тож знижки й бонуси розкладаємо на товари пропорційно,
	 * а рядок, що не ділиться на кількість, ділимо на два (2 шт. по 33,33 і 1 шт. по 33,34).
	 * $items: name, code, qty, total (копійки за рядок), icon.
	 */
	public static function basket($items, $amount) {
		$sum = array_sum(array_column($items, 'total'));

		if ($sum <= 0 || $amount <= 0) {
			return array();
		}

		$out = array();
		$left = (int)$amount;
		$rest = $sum;

		foreach (array_values($items) as $item) {
			// частка від залишку — останній товар автоматично забирає різницю від округлення
			$line = $rest > 0 ? (int)round($left * $item['total'] / $rest) : 0;
			$left -= $line;
			$rest -= $item['total'];
			$qty = max(1, (int)$item['qty']);
			$base = intdiv($line, $qty);
			$extra = $line - $base * $qty;

			foreach (array(array($qty - $extra, $base), array($extra, $base + 1)) as $part) {
				if ($part[0] > 0) {
					$row = array('name' => mb_substr($item['name'], 0, 120), 'qty' => $part[0], 'sum' => $part[1], 'total' => $part[0] * $part[1], 'unit' => 'шт.', 'code' => (string)$item['code']);

					if (!empty($item['icon'])) {
						$row['icon'] = $item['icon'];
					}

					$out[] = $row;
				}
			}
		}

		return $out;
	}

	/* ---------- Результат ---------- */

	/** Стан оплати напряму в сервісу; null — не відповів */
	public function state($service, $id) {
		if ($service == 'mono') {
			$json = $this->mono('GET', '/api/merchant/invoice/status?invoiceId=' . rawurlencode($id));

			return $json && isset($json['status']) ? self::monoState($json) : null;
		}

		$json = $this->liqpay(array('action' => 'status', 'order_id' => $id));

		if (!$json) {
			return null;
		}

		// платежу ще немає: форму відкрили, але картку не ввели — це не відмова
		if (empty($json['payment_id']) && (empty($json['status']) || in_array($json['status'], array('error', 'failure')))) {
			$code = isset($json['err_code']) ? (string)$json['err_code'] : '';

			// ключі змінили або видалили в кабінеті: без запису в журналі цього не помітити
			if ($this->log && preg_match('/signature|public_key|access|merchant/i', $code)) {
				$this->log->write('Tiarecolor, оплата LiqPay: ключі не приймаються (' . $code . ')');
			}

			return self::blank($code !== '' ? $code : 'new');
		}

		return $this->liqpayState($json);
	}

	/** Чи може стан спроби (рядок таблиці) ще змінитися: такі перепитуємо в сервісу */
	public static function open($row) {
		return in_array($row['status'], array('new', 'wait')) || ($row['status'] == 'failed' && (in_array($row['state'], self::UNFINISHED) || ($row['state'] == 'replaced' && $row['service'] == 'liqpay')));
	}

	private static function blank($state) {
		return array('status' => 'new', 'state' => (string)$state, 'amount' => 0, 'refunded' => 0, 'method' => '', 'error' => '', 'modified' => '', 'ccy' => 'UAH');
	}

	/** Сповіщення mono: перевірений підпис → array(id, стан); null — підпис не наш */
	public function monoHook($body, $sign) {
		$sign = base64_decode((string)$sign, true);

		if ($body === '' || !$sign) {
			return null;
		}

		$file = DIR_CACHE . 'tcpay.mono.' . md5($this->key('mono_token')) . '.key';

		foreach (array(false, true) as $refresh) {
			// ключ зберігаємо; новий просимо лише тоді, коли підпис перестав сходитися, і не частіше ніж раз на хвилину
			if ($refresh && is_file($file) && filemtime($file) > time() - 60) {
				break;
			}

			$key = !$refresh && is_file($file) ? (string)file_get_contents($file) : '';

			if ($key === '') {
				$json = $this->mono('GET', '/api/merchant/pubkey');
				$key = $json && !empty($json['key']) ? $json['key'] : '';

				if ($key === '') {
					return null;
				}

				@file_put_contents($file, $key, LOCK_EX);
			}

			$public = openssl_pkey_get_public((string)base64_decode($key));

			if ($public && openssl_verify($body, $sign, $public, OPENSSL_ALGO_SHA256) === 1) {
				$json = json_decode($body, true);

				return is_array($json) && !empty($json['invoiceId']) && isset($json['status']) ? array('id' => $json['invoiceId'], 'state' => self::monoState($json)) : null;
			}
		}

		return null;
	}

	/** Сповіщення LiqPay: у документації підпис sha3-256, у прикладах і SDK — sha1; приймаємо обидва */
	public function liqpayHook($data, $signature) {
		$secret = $this->key('liqpay_private');
		$text = $secret . $data . $secret;

		if ($secret === '' || $data === '' || (!hash_equals(base64_encode(sha1($text, true)), (string)$signature) && !hash_equals(base64_encode(hash('sha3-256', $text, true)), (string)$signature))) {
			return null;
		}

		$json = json_decode((string)base64_decode($data), true);

		if (!is_array($json) || empty($json['order_id']) || (isset($json['public_key']) && $json['public_key'] !== $this->key('liqpay_public'))) {
			return null;
		}

		return array('id' => (string)$json['order_id'], 'state' => $this->liqpayState($json));
	}

	// status: new — ще не платили, wait — обробляється, paid, failed, refunded
	private static function monoState($json) {
		$map = array('created' => 'new', 'processing' => 'wait', 'hold' => 'wait', 'success' => 'paid', 'failure' => 'failed', 'expired' => 'failed', 'reversed' => 'refunded');
		$status = isset($map[$json['status']]) ? $map[$json['status']] : 'wait';
		$amount = isset($json['amount']) ? (int)$json['amount'] : 0;
		$info = isset($json['paymentInfo']) && is_array($json['paymentInfo']) ? $json['paymentInfo'] : array();
		$ways = array('apple' => 'Apple Pay', 'google' => 'Google Pay', 'monobank' => 'застосунок mono');
		$method = isset($info['paymentMethod'], $ways[$info['paymentMethod']]) ? $ways[$info['paymentMethod']] : '';

		if (!empty($info['maskedPan'])) {
			$method = trim($method . ' ' . $info['maskedPan']);
		}

		return array(
			'status' => $status, 'state' => (string)$json['status'], 'amount' => $amount,
			'refunded' => $status == 'refunded' ? $amount : ($status == 'paid' && isset($json['finalAmount']) ? max(0, $amount - (int)$json['finalAmount']) : 0),
			'method' => $method, 'error' => $status == 'failed' ? (!empty($json['failureReason']) ? (string)$json['failureReason'] : ($json['status'] == 'expired' ? 'Час на оплату вийшов' : '')) : '',
			'modified' => isset($json['modifiedDate']) ? (string)$json['modifiedDate'] : '', 'ccy' => !isset($json['ccy']) || (int)$json['ccy'] == 980 ? 'UAH' : (string)$json['ccy']
		);
	}

	private function liqpayState($json) {
		$state = (string)(isset($json['status']) ? $json['status'] : '');
		$status = 'wait';
		$unfinished = false;
		$amount = (int)round((float)(isset($json['amount']) ? $json['amount'] : 0) * 100);
		$back = (int)round((float)(isset($json['refund_amount']) ? $json['refund_amount'] : 0) * 100);

		// wait_compensation — платіж успішний, гроші зайдуть щоденною проводкою; wait_accept — гроші списані, але магазин ще не активований у LiqPay
		if ($state == 'success' || $state == 'wait_compensation' || ($this->test('liqpay') && in_array($state, array('sandbox', 'wait_accept')))) {
			$status = 'paid';
		} elseif ($state == 'failure' || $state == 'error') {
			$status = 'failed';
		} elseif ($state == 'reversed') {
			// окремого статусу для часткового повернення в LiqPay немає — видно лише за сумою
			$status = $back > 0 && $back < $amount ? 'paid' : 'refunded';
		} elseif (in_array($state, self::UNFINISHED)) {
			// якщо покупець усе-таки підтвердить, спроба стане оплаченою
			$status = 'failed';
			$unfinished = true;
		}

		$ways = array('apay' => 'Apple Pay', 'gpay' => 'Google Pay', 'privat24' => 'Приват24');
		$method = isset($json['paytype'], $ways[$json['paytype']]) ? $ways[$json['paytype']] : '';

		if (!empty($json['sender_card_mask2'])) {
			$method = trim($method . ' ' . $json['sender_card_mask2']);
		}

		return array(
			'status' => $status, 'state' => $state, 'amount' => $amount,
			'refunded' => $status == 'refunded' ? $amount : $back,
			'method' => $method, 'error' => $unfinished ? 'Оплату не завершено' : ($status == 'failed' && !empty($json['err_description']) ? (string)$json['err_description'] : ''),
			'modified' => '', 'ccy' => isset($json['currency']) ? (string)$json['currency'] : 'UAH'
		);
	}

	/** true — останній запит не дійшов: сервіс або мережа не відповідає */
	public function down() {
		return $this->http === 0;
	}

	/** Закрити неоплачений рахунок, щоб за ним не заплатили стару суму; true — закрито. У LiqPay закривати нічого: форма не має рахунку */
	public function cancel($service, $id) {
		return $service == 'mono' && $id !== '' && $this->mono('POST', '/api/merchant/invoice/remove', array('invoiceId' => $id)) !== null;
	}

	/* ---------- Перевірка ключів з адмінки ---------- */

	/** array(ok, text) */
	public function check($service, $keys) {
		foreach ($keys as $name => $value) {
			$this->config->set('payment_tiarecolor_card_' . $name, $value);
		}

		if (!$this->hasKeys($service)) {
			return array('ok' => false, 'text' => $service == 'mono' ? 'Впишіть токен mono.' : 'Впишіть обидва ключі LiqPay.');
		}

		if ($service == 'mono') {
			$json = $this->mono('GET', '/api/merchant/details');

			if ($json) {
				return array('ok' => true, 'text' => 'Токен працює. Магазин у mono: ' . (!empty($json['merchantName']) ? $json['merchantName'] : 'без назви') . '.');
			}

			return array('ok' => false, 'text' => in_array($this->http, array(400, 401, 403)) ? 'mono не прийняв токен. Перевірте, чи скопійовано його повністю.' : $this->error);
		}

		$json = $this->liqpay(array('action' => 'status', 'order_id' => 'tiarecolor-check-' . time()));

		if (!$json) {
			return array('ok' => false, 'text' => $this->error);
		}

		$code = isset($json['err_code']) ? (string)$json['err_code'] : '';

		if (preg_match('/signature|public_key|err_auth|merchant|company|access/i', $code)) {
			return array('ok' => false, 'text' => 'LiqPay не прийняв ключі (' . $code . '). Перевірте, чи обидва з одного магазину.');
		}

		return array('ok' => true, 'text' => 'Ключі працюють.' . ($this->test('liqpay') ? ' Це тестові ключі: гроші не списуються.' : ''));
	}

	/* ---------- Запити ---------- */

	private $http = 0;

	private function mono($method, $path, $data = null) {
		$headers = array('X-Token: ' . $this->key('mono_token'), 'X-Cms: ocStore', 'X-Cms-Version: ' . (defined('VERSION') ? VERSION : '3'));

		if ($data !== null) {
			$headers[] = 'Content-Type: application/json';
		}

		return $this->send((defined('TC_MONO_API') ? TC_MONO_API : self::MONO) . $path, $method, $data === null ? null : json_encode($data, JSON_UNESCAPED_UNICODE), $headers, 'mono');
	}

	// запити між серверами LiqPay приймає лише у версії 3
	private function liqpay($params) {
		$fields = $this->liqpaySign(array('version' => 3, 'public_key' => $this->key('liqpay_public')) + $params);

		return $this->send((defined('TC_LIQPAY_API') ? TC_LIQPAY_API : self::LIQPAY) . 'request', 'POST', http_build_query($fields), array(), 'LiqPay');
	}

	private function liqpaySign($params) {
		$data = base64_encode(json_encode($params, JSON_UNESCAPED_UNICODE));
		$secret = $this->key('liqpay_private');

		return array('data' => $data, 'signature' => base64_encode(sha1($secret . $data . $secret, true)));
	}

	private function send($url, $method, $body, $headers, $name) {
		$this->error = '';
		$ch = curl_init($url);
		curl_setopt_array($ch, array(CURLOPT_RETURNTRANSFER => true, CURLOPT_CUSTOMREQUEST => $method, CURLOPT_CONNECTTIMEOUT => 6, CURLOPT_TIMEOUT => 15, CURLOPT_HTTPHEADER => $headers));

		if ($body !== null) {
			curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
		}

		$text = curl_exec($ch);
		$this->http = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
		$json = is_string($text) ? json_decode($text, true) : null;

		if ($this->http >= 200 && $this->http < 300 && is_array($json)) {
			return $json;
		}

		$this->error = $this->http ? $name . ' відповів помилкою ' . $this->http . '.' : $name . ' зараз не відповідає. Спробуйте за кілька хвилин.';

		if ($this->log) {
			// без ключів і даних покупця: лише адреса запиту, код і текст помилки сервісу
			$reason = is_array($json) ? (isset($json['errText']) ? $json['errText'] : (isset($json['errorDescription']) ? $json['errorDescription'] : (isset($json['errCode']) ? $json['errCode'] : ''))) : '';
			$this->log->write('Tiarecolor, оплата ' . $name . ': ' . strtok(parse_url($url, PHP_URL_PATH), '?') . ' — ' . ($this->http ?: curl_error($ch)) . ($reason !== '' ? ', ' . $reason : ''));
		}

		return null;
	}
}
