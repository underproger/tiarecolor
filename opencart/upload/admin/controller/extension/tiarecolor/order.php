<?php
/**
 * Tiarecolor — сторінка замовлення в адмінці: панелі «Оплата карткою» й «Нова Пошта» над історією.
 *  panel  — подія admin/view/sale/order_info/after
 *  find   — підказки міст, відділень і вулиць (також на сторінці налаштувань доставки)
 *  create, remove, pdf — накладна (TTN): створити, видалити, роздрукувати
 * Викликається з extension/module/tiarecolor (npfind, orderdoc, …); створювати й видаляти накладні може той, хто має право змінювати замовлення.
 */
class ControllerExtensionTiarecolorOrder extends Controller {
	private $np = null;

	private function link($route, $args = '') {
		return str_replace('&amp;', '&', $this->url->link($route, 'user_token=' . $this->session->data['user_token'] . ($args ? '&' . $args : ''), true));
	}

	// запити панелі йдуть через модуль tiarecolor: без доступу до нього кнопки не працювали б
	private function can() {
		return $this->user->hasPermission('modify', 'sale/order') && $this->user->hasPermission('access', 'extension/module/tiarecolor');
	}

	private function json($json) {
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json, JSON_UNESCAPED_UNICODE));
	}

	private function np() {
		if ($this->np === null) {
			require_once(DIR_SYSTEM . 'library/tiarecolor/np.php');
			$this->np = new TiarecolorNp($this->config, $this->log, false);
		}

		return $this->np;
	}

	private function text($key) {
		return isset($this->request->post[$key]) ? trim(html_entity_decode((string)$this->request->post[$key], ENT_QUOTES, 'UTF-8')) : '';
	}

	private function plain($value) {
		return html_entity_decode((string)$value, ENT_QUOTES, 'UTF-8');
	}

	/* ---------- Панелі ---------- */

	public function panel(&$route, &$data, &$output) {
		if (empty($data['order_id']) || !is_string($output)) {
			return;
		}

		// місце — перед блоком «Історія замовлення»
		$history = strpos($output, 'id="tab-history"');
		$at = $history === false ? false : strrpos(substr($output, 0, $history), '<div class="panel panel-default">');

		if ($at === false) {
			return;
		}

		try {
			$html = $this->html((int)$data['order_id'], true);
		} catch (\Throwable $error) {
			// панелі — доповнення: сторінка замовлення має відкритися за будь-яких умов
			$this->log->write('Tiarecolor, сторінка замовлення: ' . $error->getMessage());

			return;
		}

		$output = substr($output, 0, $at) . $html . substr($output, $at);
	}

	private function html($order_id, $first = false) {
		$this->load->model('sale/order');
		$this->load->model('extension/module/tiarecolor');
		$this->model_extension_module_tiarecolor->orderTables();

		$order = $this->model_sale_order->getOrder($order_id);

		if (!$order) {
			return '';
		}

		$data = array(
			'order_id' => $order_id,
			'pay'      => $this->payment($order),
			'np'       => $this->delivery($order),
			'first'    => $first,
			'can'      => $this->can(),
			'find'     => $this->link('extension/module/tiarecolor/npfind'),
			'create'   => $this->link('extension/module/tiarecolor/orderdoc', 'order_id=' . $order_id),
			'remove'   => $this->link('extension/module/tiarecolor/orderdocremove', 'order_id=' . $order_id),
			'pdf'      => $this->link('extension/module/tiarecolor/orderdocpdf', 'order_id=' . $order_id),
			'script'   => 'view/javascript/tiarecolor/np.js?v=' . (int)@filemtime(DIR_APPLICATION . 'view/javascript/tiarecolor/np.js')
		);

		return $data['pay'] || $data['np'] ? $this->load->view('extension/tiarecolor/order', $data) : '';
	}

	private function money($kop) {
		return number_format($kop / 100, $kop % 100 ? 2 : 0, ',', "\xc2\xa0") . "\xc2\xa0грн";
	}

	private function payment($order) {
		if ($order['payment_code'] != 'tiarecolor_card') {
			return array();
		}

		require_once(DIR_SYSTEM . 'library/tiarecolor/pay.php');

		$pay = new TiarecolorPay($this->config, $this->log);
		$rows = $this->db->query("SELECT * FROM `" . DB_PREFIX . "tiarecolor_payment` WHERE order_id = '" . (int)$order['order_id'] . "' ORDER BY payment_id DESC")->rows;
		$last = $rows ? $rows[0] : array();

		foreach ($rows as $row) {
			if ($row['status'] == 'paid' || $row['status'] == 'refunded') {
				$last = $row;
				break;
			}
		}

		$names = array('new' => 'сторінку оплати відкрито', 'wait' => 'обробляється', 'paid' => 'оплачено', 'failed' => 'не пройшла', 'refunded' => 'гроші повернуто');
		$tries = array();
		$open = false;
		$paid = 0;

		foreach ($rows as $row) {
			$open = $open || TiarecolorPay::open($row);
			$paid += $row['status'] == 'paid';
			$tries[] = date('d.m H:i', strtotime($row['date_added'])) . ', ' . TiarecolorPay::NAMES[$row['service']] . ', ' . $this->money($row['amount']) . ': ' . $names[$row['status']] . ($row['error'] !== '' ? ' (' . $row['error'] . ')' : '');
		}

		$wait = (int)$this->config->get('payment_tiarecolor_card_order_status_id') ?: (int)$this->config->get('config_order_status_id');
		$payable = in_array((int)$order['order_status_id'], array(0, 10, $wait, (int)$this->config->get('config_order_status_id')), true) && (!$last || !in_array($last['status'], array('paid', 'refunded')));
		$args = 'order_id=' . (int)$order['order_id'] . '&key=' . TiarecolorPay::sign($this->config, $order['order_id']);
		$catalog = $this->request->server['HTTPS'] ? HTTPS_CATALOG : HTTP_CATALOG;

		return array(
			'online'   => $pay->service() !== '',
			'status'   => $last ? $last['status'] : 'none',
			'sum'      => $last ? $this->money($last['paid']) : '',
			'refunded' => $last && $last['refunded'] > 0 ? $this->money($last['refunded']) : '',
			'date'     => $last && $last['date_paid'] ? date('d.m.Y H:i', strtotime($last['date_paid'])) : '',
			'method'   => $last ? $last['method'] : '',
			'service'  => $last ? TiarecolorPay::NAMES[$last['service']] : '',
			'invoice'  => $last ? $last['invoice_id'] : '',
			'test'     => $last && (int)$last['test'],
			'twice'    => $paid > 1,
			'tries'    => $paid < 2 && $last && in_array($last['status'], array('paid', 'refunded')) ? array() : $tries,
			'link'     => $payable && $pay->service() !== '' ? $catalog . 'index.php?route=extension/payment/tiarecolor_card/go&' . $args : '',
			'sync'     => $open ? $catalog . 'index.php?route=extension/payment/tiarecolor_card/sync&' . $args : '',
			'settings' => $this->user->hasPermission('access', 'extension/payment/tiarecolor_card') ? $this->link('extension/payment/tiarecolor_card') : ''
		);
	}

	private function delivery($order) {
		if (strpos((string)$order['shipping_code'], 'tiarecolor_np.') !== 0) {
			return array();
		}

		$this->np();

		$row = $this->row($order['order_id']);
		$kind = substr($order['shipping_code'], strlen('tiarecolor_np.'));
		$address = $this->plain($order['shipping_address_1']);
		$known = $row && $row['city_ref'] !== '' && $row['kind'] === $kind && $row['label'] === $this->label($order);
		$parts = $kind == 'courier' ? ($known ? $row : TiarecolorNp::parseAddress($address)) : array('street' => '', 'house' => '', 'flat' => '');
		$goods = 0;
		$count = 0;

		foreach ($this->model_sale_order->getOrderTotals($order['order_id']) as $total) {
			if ($total['code'] == 'sub_total') {
				$goods = (float)$total['value'];
			}
		}

		foreach ($this->model_sale_order->getOrderProducts($order['order_id']) as $product) {
			$count += (int)$product['quantity'];
		}

		// безкоштовна доставка від порогу з налаштувань теми: за накладну платить магазин
		$settings = $this->model_extension_module_tiarecolor->getSettings();
		$limit = isset($settings['master_group_id']) && (int)$order['customer_group_id'] == (int)$settings['master_group_id'] ? 'free_shipping_master' : 'free_shipping';
		$free = !empty($settings[$limit]) && $goods >= (float)$settings[$limit];
		$np = function ($key, $default = '') {
			$value = (string)$this->config->get('shipping_tiarecolor_np_' . $key);

			return $value !== '' ? $this->plain($value) : $default;
		};

		$missing = array();

		foreach (array('key' => 'ключ API', 'sender' => 'відправника', 'contact' => 'контактну особу', 'phone' => 'телефон', 'sender_city' => 'місто відправлення', 'sender_point' => 'відділення відправлення') as $key => $name) {
			if ($np($key) === '') {
				$missing[] = $name;
			}
		}

		return array(
			'kind'      => $kind,
			'title'     => $this->plain($order['shipping_method']),
			'address'   => trim($this->plain($order['shipping_city']) . ', ' . $address, ', '),
			'city'      => $this->plain($order['shipping_city']),
			'city_ref'  => $known ? $row['city_ref'] : '',
			'settlement_ref' => $known ? $row['settlement_ref'] : '',
			'point'     => $kind == 'courier' ? '' : preg_replace('/^(Відділення|Поштомат):\s*/u', '', $address),
			'point_ref' => $known ? $row['point_ref'] : '',
			'street'    => $parts['street'],
			'house'     => $parts['house'],
			'flat'      => $parts['flat'],
			'lastname'  => $this->plain($order['shipping_lastname'] ?: $order['lastname']),
			'firstname' => $this->plain($order['shipping_firstname'] ?: $order['firstname']),
			'phone'     => $this->plain($order['telephone']),
			'weight'    => $row && (float)$row['weight'] > 0 ? (float)$row['weight'] : 1,
			'count'     => $count,
			'width'     => $np('width', '20'), 'length' => $np('length', '30'), 'height' => $np('height', '10'),
			'cost'      => (int)ceil((float)$order['total']),
			'payer'     => $free ? 'Sender' : 'Recipient',
			'free'      => $free,
			'date'      => date('Y-m-d'),
			'description' => $np('description', 'Косметика для волосся'),
			'missing'   => $missing,
			'unpaid'    => in_array((int)$order['order_status_id'], array(0, 10, (int)$this->config->get('config_order_status_id'), (int)$this->config->get('payment_tiarecolor_card_order_status_id')), true) ? $order['order_status'] : '',
			'settings'  => $this->user->hasPermission('access', 'extension/shipping/tiarecolor_np') ? $this->link('extension/shipping/tiarecolor_np') : '',
			'number'    => $row ? $row['doc_number'] : '',
			// адресу в замовленні змінили вже після створення накладної
			'moved'     => $row && $row['doc_number'] !== '' && $row['label'] !== $this->label($order) ? $this->plain(str_replace('|', ', ', $row['label'])) : '',
			'doc_cost'  => $row && (float)$row['doc_cost'] > 0 ? $this->money((int)round($row['doc_cost'] * 100)) : '',
			'doc_date'  => $row ? $row['doc_date'] : '',
			'sent'      => (int)$np('sent_status_id', '3')
		);
	}

	// адреса замовлення, для якої збережено коди Нової Пошти (так само — у catalog/model/extension/shipping/tiarecolor_np)
	private function label($order) {
		return utf8_substr($order['shipping_city'] . '|' . $order['shipping_address_1'], 0, 255);
	}

	private function row($order_id) {
		return $this->db->query("SELECT * FROM `" . DB_PREFIX . "tiarecolor_delivery` WHERE order_id = '" . (int)$order_id . "'")->row;
	}

	/* ---------- Підказки: what = city | branch | locker | street ---------- */

	public function find() {
		$what = isset($this->request->get['what']) ? $this->request->get['what'] : '';
		$get = function ($key) { return isset($this->request->get[$key]) ? $this->plain($this->request->get[$key]) : ''; };
		$rows = array();

		if ($what == 'city') {
			foreach ((array)$this->np()->cities($get('q')) as $row) {
				$rows[] = array('value' => $row['settlement'], 'label' => $row['text'], 'name' => $row['label'], 'city' => $row['ref']);
			}
		} elseif ($what == 'branch' || $what == 'locker') {
			foreach ((array)$this->np()->points(array('settlement' => $get('settlement'), 'ref' => $get('city')), $what, $get('q'), 60) as $row) {
				$rows[] = array('value' => $row['ref'], 'label' => $row['title'] . ($row['note'] !== '' ? ' (' . $row['note'] . ')' : ''), 'name' => $row['title']);
			}
		} elseif ($what == 'street') {
			foreach ((array)$this->np()->streets($get('settlement'), $get('q')) as $row) {
				$rows[] = array('value' => $row['ref'], 'label' => $row['title'], 'name' => $row['title']);
			}
		}

		$this->json(array('rows' => $rows, 'error' => $this->np()->network ? 'Нова Пошта зараз не відповідає. Спробуйте за кілька хвилин.' : ''));
	}

	/* ---------- Накладна ---------- */

	public function create() {
		$order_id = isset($this->request->get['order_id']) ? (int)$this->request->get['order_id'] : 0;
		$error = $this->makeDocument($order_id);

		if ($error !== '') {
			$this->json(array('error' => $error));

			return;
		}

		$row = $this->row($order_id);

		$this->json(array('number' => $row['doc_number'], 'html' => $this->html($order_id), 'warning' => $this->np()->warning));
	}

	// '' — накладну створено, інакше текст помилки
	private function makeDocument($order_id) {
		if (!$this->can()) {
			return 'Немає прав на зміну замовлень.';
		}

		if ($this->request->server['REQUEST_METHOD'] != 'POST') {
			return 'Некоректний запит.';
		}

		$this->load->model('sale/order');
		$this->load->model('extension/module/tiarecolor');
		$this->model_extension_module_tiarecolor->orderTables();

		$order = $this->model_sale_order->getOrder($order_id);

		if (!$order) {
			return 'Замовлення не знайдено.';
		}

		$row = $this->row($order_id);

		if ($row && $row['doc_number'] !== '') {
			return 'Для цього замовлення вже є накладна ' . $row['doc_number'] . '. Оновіть сторінку.';
		}

		$np = $this->np();
		$get = function ($key) { return $this->plain($this->config->get('shipping_tiarecolor_np_' . $key)); };
		$sender = array('sender' => $get('sender'), 'contact' => $get('contact'), 'phone' => preg_replace('/\D/', '', $get('phone')), 'city' => $get('sender_city'), 'point' => $get('sender_point'));

		if (!$np->hasKey() || in_array('', $sender, true)) {
			return 'Спершу заповніть ключ API і відправника в налаштуваннях: Система → Нова Пошта.';
		}

		$kind = in_array($this->text('kind'), array('branch', 'locker', 'courier')) ? $this->text('kind') : 'branch';
		$number = function ($key) { return (float)str_replace(',', '.', $this->text($key)); };
		$phone = preg_replace('/\D/', '', $this->text('phone'));
		$phone = strlen($phone) == 10 && $phone[0] === '0' ? '38' . $phone : $phone;

		if ($this->text('lastname') === '' || $this->text('firstname') === '') {
			return 'Впишіть прізвище та ім’я отримувача.';
		}

		if (!preg_match('/^380\d{9}$/', $phone)) {
			return 'Перевірте телефон отримувача: потрібен український номер.';
		}

		if ($number('weight') <= 0 || $number('width') <= 0 || $number('length') <= 0 || $number('height') <= 0) {
			return 'Впишіть вагу й розміри посилки.';
		}

		if ($number('cost') < 1) {
			return 'Впишіть оголошену вартість.';
		}

		$date = strtotime($this->text('date'));

		if (!$date || date('Y-m-d', $date) < date('Y-m-d')) {
			return 'Дата відправлення не може бути в минулому.';
		}

		$city = $np->city($this->text('city'), $this->text('settlement_ref'));

		if (!$city) {
			return $np->error ?: 'Нова Пошта зараз не відповідає. Спробуйте за кілька хвилин.';
		}

		$point = array('ref' => '', 'title' => '');

		if ($kind == 'courier') {
			if ($this->text('street') === '' || $this->text('house') === '') {
				return 'Впишіть вулицю й номер будинку.';
			}
		} else {
			$point = $np->point($city, $kind, $this->text('point'), $this->text('point_ref'));

			if (!$point) {
				return $np->error ?: 'Нова Пошта зараз не відповідає. Спробуйте за кілька хвилин.';
			}
		}

		// подвійне натискання або двоє менеджерів одночасно: друга накладна не створюється
		$lock = "'" . md5('tcnp-' . DB_DATABASE . '-' . $order_id) . "'";

		if (!(int)$this->db->query("SELECT GET_LOCK(" . $lock . ", 0) AS ok")->row['ok']) {
			return 'Накладна вже створюється. Оновіть сторінку за кілька секунд.';
		}

		$row = $this->row($order_id);

		if ($row && $row['doc_number'] !== '') {
			$this->db->query("SELECT RELEASE_LOCK(" . $lock . ")");

			return 'Для цього замовлення вже є накладна ' . $row['doc_number'] . '. Оновіть сторінку.';
		}

		$doc = $np->createDocument($sender, array(
			'lastname' => $this->text('lastname'), 'firstname' => $this->text('firstname'), 'phone' => $phone, 'kind' => $kind,
			'city' => $city, 'point' => $point['ref'], 'street' => $this->text('street'), 'house' => $this->text('house'), 'flat' => $this->text('flat')
		), array(
			'weight' => $number('weight'), 'seats' => max(1, (int)$number('seats')), 'cost' => (int)ceil($number('cost')), 'description' => mb_substr($this->text('description') ?: 'Косметика для волосся', 0, 100),
			'payer' => $this->text('payer') == 'Sender' ? 'Sender' : 'Recipient', 'payment' => $get('payment') == 'NonCash' ? 'NonCash' : 'Cash', 'date' => date('d.m.Y', $date),
			'width' => $number('width'), 'length' => $number('length'), 'height' => $number('height')
		));

		if (!$doc) {
			$this->db->query("SELECT RELEASE_LOCK(" . $lock . ")");

			return $np->error;
		}

		$order = $this->address($order, $kind, $city['label'], $kind == 'courier' ? $this->text('street') . ', ' . $this->text('house') . ($this->text('flat') !== '' ? ', кв. ' . $this->text('flat') : '') : $point['title']);
		$set = array(
			'kind' => $kind, 'city_ref' => $city['ref'], 'settlement_ref' => $city['settlement'], 'point_ref' => $point['ref'],
			'street' => $kind == 'courier' ? $this->text('street') : '', 'house' => $kind == 'courier' ? $this->text('house') : '', 'flat' => $kind == 'courier' ? $this->text('flat') : '',
			'label' => $this->label($order), 'weight' => $number('weight'), 'doc_number' => $doc['number'], 'doc_ref' => $doc['ref'], 'doc_cost' => $doc['cost'], 'doc_date' => $doc['date']
		);
		$sql = array();

		foreach ($set as $key => $value) {
			$sql[] = "`" . $key . "` = '" . $this->db->escape((string)$value) . "'";
		}

		$sql = implode(', ', $sql) . ', date_modified = NOW()';
		$this->db->query("INSERT INTO `" . DB_PREFIX . "tiarecolor_delivery` SET order_id = '" . (int)$order_id . "', " . $sql . " ON DUPLICATE KEY UPDATE " . $sql);
		$this->db->query("SELECT RELEASE_LOCK(" . $lock . ")");

		return '';
	}

	/* Посилка поїхала не туди, куди вказано в замовленні (покупець попросив інше відділення), або адресу було вписано неповно:
	   у замовленні, листах і кабінеті має бути справжня адреса. Повертає замовлення з новою адресою */
	private function address($order, $kind, $city, $address) {
		$titles = array('branch' => 'Нова пошта до відділення', 'locker' => 'Нова пошта до поштомату', 'courier' => 'Нова пошта кур\'єром');
		$was = $this->plain($order['shipping_address_1']);
		$same = $order['shipping_code'] == 'tiarecolor_np.' . $kind && $this->plain($order['shipping_city']) === $city;

		if ($kind == 'courier') {
			$same = $same && TiarecolorNp::parseAddress($was) == TiarecolorNp::parseAddress($address);
		} else {
			$same = $same && $was === mb_substr($address, 0, 120);
		}

		if ($same) {
			return $order;
		}

		$order['shipping_city'] = htmlspecialchars(mb_substr($city, 0, 120), ENT_COMPAT, 'UTF-8');
		$order['shipping_address_1'] = htmlspecialchars(mb_substr($address, 0, 120), ENT_COMPAT, 'UTF-8');

		$this->db->query("UPDATE `" . DB_PREFIX . "order` SET shipping_city = '" . $this->db->escape($order['shipping_city']) . "', shipping_address_1 = '" . $this->db->escape($order['shipping_address_1']) . "', shipping_code = 'tiarecolor_np." . $this->db->escape($kind) . "', shipping_method = '" . $this->db->escape($titles[$kind]) . "', date_modified = NOW() WHERE order_id = '" . (int)$order['order_id'] . "'");
		$this->db->query("INSERT INTO `" . DB_PREFIX . "order_history` SET order_id = '" . (int)$order['order_id'] . "', order_status_id = '" . (int)$order['order_status_id'] . "', notify = '0', comment = '" . $this->db->escape('Адреса доставки за накладною: ' . $order['shipping_city'] . ', ' . $order['shipping_address_1']) . "', date_added = NOW()");

		return $order;
	}

	/* force=1 — Нова Пошта вже не знає цієї накладної: лише прибрати номер на сайті */
	public function remove() {
		$order_id = isset($this->request->get['order_id']) ? (int)$this->request->get['order_id'] : 0;

		if (!$this->can() || $this->request->server['REQUEST_METHOD'] != 'POST') {
			$this->json(array('error' => 'Немає прав на зміну замовлень.'));

			return;
		}

		$row = $this->row($order_id);

		if ($row && $row['doc_number'] !== '') {
			if ($this->text('force') !== '1' && !$this->np()->deleteDocument($row['doc_ref'])) {
				$this->json(array('error' => $this->np()->error, 'force' => true));

				return;
			}

			$this->db->query("UPDATE `" . DB_PREFIX . "tiarecolor_delivery` SET doc_number = '', doc_ref = '', doc_cost = '0', doc_date = '', date_modified = NOW() WHERE order_id = '" . $order_id . "'");
		}

		$this->json(array('html' => $this->html($order_id)));
	}

	public function pdf() {
		$row = $this->row(isset($this->request->get['order_id']) ? (int)$this->request->get['order_id'] : 0);
		$label = !isset($this->request->get['type']) || $this->request->get['type'] != 'doc';
		$pdf = $row && $row['doc_ref'] !== '' ? $this->np()->pdf($row['doc_ref'], $label) : null;

		if (!$pdf) {
			$this->response->addHeader('Content-Type: text/html; charset=utf-8');
			$this->response->setOutput('<p style="font:16px/1.5 sans-serif;padding:20px;">Нова Пошта не віддала файл для друку. Спробуйте ще раз або роздрукуйте накладну в кабінеті Нової Пошти.</p>');

			return;
		}

		$this->response->addHeader('Content-Type: application/pdf');
		$this->response->addHeader('Content-Disposition: inline; filename="' . ($label ? 'label' : 'ttn') . '-' . $row['doc_number'] . '.pdf"');
		$this->response->setOutput($pdf);
	}
}
