<?php
/**
 * Tiarecolor — «Оплата карткою онлайн», Apple Pay і Google Pay.
 *
 * Сервіс (mono або LiqPay) і ключі — в адмінці: Система → Онлайн-оплата. Поки ключів немає, посилання на оплату надсилає менеджер.
 *
 * З ключами: замовлення одразу створюється зі статусом «Очікує оплати», покупець переходить на сторінку оплати, а після
 * підтвердженого платежу замовлення само отримує статус «В обробці» (з ним працюють накопичувальна знижка й кешбек).
 * Не оплатив одразу — може повернутися за посиланням із листа, сторінки «Дякуємо» чи кабінету.
 *
 * Спроби оплати — таблиця oc_tiarecolor_payment. Сповіщення сервісу можуть приходити двічі й у будь-якому порядку,
 * тому стан змінюється одним запитом UPDATE з умовою: замовлення позначається оплаченим рівно один раз.
 */
class ModelExtensionPaymentTiarecolorCard extends Model {
	const NOT_OPENED = 'Не вдалося відкрити сторінку оплати. Замовлення збережено, спробуйте ще раз за хвилину.';

	private $pay = null;

	public function getMethod($address, $total) {
		if ($total <= 0) {
			return array();
		}

		return array(
			'code'       => 'tiarecolor_card',
			'title'      => 'Оплата карткою онлайн',
			'terms'      => '',
			'sort_order' => $this->config->get('payment_tiarecolor_card_sort_order')
		);
	}

	public function pay() {
		if ($this->pay === null) {
			require_once(DIR_SYSTEM . 'library/tiarecolor/pay.php');
			require_once(DIR_SYSTEM . 'library/tiarecolor/tables.php');
			TiarecolorTables::orders($this->db);
			$this->pay = new TiarecolorPay($this->config, $this->log);
		}

		return $this->pay;
	}

	/** true — покупець платить одразу на сайті; false — посилання надсилає менеджер */
	public function online() {
		return $this->pay()->service() !== '';
	}

	/* ---------- Статуси замовлення ---------- */

	private function status($key, $default) {
		return (int)$this->config->get('payment_tiarecolor_card_' . $key) ?: $default;
	}

	public function waitStatus() {
		return $this->status('order_status_id', (int)$this->config->get('config_order_status_id'));
	}

	public function paidStatus() {
		return $this->status('paid_status_id', 2);
	}

	// у замовленні лише подарункові сертифікати: збирати й відправляти нічого
	public function onlyVouchers($order_id) {
		return !$this->db->query("SELECT 1 FROM `" . DB_PREFIX . "order_product` WHERE order_id = '" . (int)$order_id . "' LIMIT 1")->num_rows
			&& (bool)$this->db->query("SELECT 1 FROM `" . DB_PREFIX . "order_voucher` WHERE order_id = '" . (int)$order_id . "' LIMIT 1")->num_rows;
	}

	public function refundStatus() {
		return $this->status('refund_status_id', 11);
	}

	// замовлення, за яке ще можна заплатити: незавершене, «Очікує оплати», «Помилка оплати»
	public function payable($status_id) {
		return in_array((int)$status_id, array(0, 10, $this->waitStatus(), (int)$this->config->get('config_order_status_id')), true);
	}

	private function isPaidStatus($status_id) {
		$this->load->model('extension/tiarecolor/theme');

		return in_array((int)$status_id, array_map('intval', $this->model_extension_tiarecolor_theme->paidStatuses()), true);
	}

	/* ---------- Замовлення ---------- */

	public function order($order_id) {
		$row = $this->db->query("SELECT order_id, order_status_id, customer_id, email, total, currency_code, currency_value, payment_code FROM `" . DB_PREFIX . "order` WHERE order_id = '" . (int)$order_id . "'")->row;

		if (!$row) {
			return array();
		}

		$row['amount'] = (int)round($row['total'] * ($row['currency_value'] > 0 ? $row['currency_value'] : 1) * 100);

		return $row;
	}

	public function key($order_id) {
		$this->pay();

		return TiarecolorPay::sign($this->config, $order_id);
	}

	public function link($action, $order_id) {
		return str_replace('&amp;', '&', $this->url->link('extension/payment/tiarecolor_card/' . $action, 'order_id=' . (int)$order_id . '&key=' . $this->key($order_id), true));
	}

	/**
	 * Посилання «Оплатити» для листа, кабінету й сторінки «Дякуємо»; '' — платити не потрібно або онлайн-оплату не ввімкнено.
	 */
	public function payLink($order_id) {
		if (!$this->online()) {
			return '';
		}

		$order = $this->order($order_id);

		if (!$order || $order['payment_code'] != 'tiarecolor_card' || $order['amount'] <= 0 || !$this->payable($order['order_status_id'])) {
			return '';
		}

		$last = $this->last($order_id);

		return $last && (in_array($last['status'], array('paid', 'refunded')) || $this->busy($last)) ? '' : $this->link('go', $order_id);
	}

	// банк ще обробляє платіж: друга оплата поспіль списала б гроші двічі
	private function busy($row) {
		return $row['status'] == 'wait' && ((int)$row['quiet'] < 10 || $this->taken($row));
	}

	// гроші вже списано, лишилося дочекатися рішення банку або магазину
	public function taken($row) {
		return $row['status'] == 'wait' && in_array($row['state'], TiarecolorPay::TAKEN);
	}

	/* ---------- Спроби оплати ---------- */

	public function payments($order_id) {
		$this->pay();

		// age — скільки годин спробі, quiet — скільки хвилин її стан не змінюється: рахує база, бо її час може не збігатися з часом PHP
		return $this->db->query("SELECT *, TIMESTAMPDIFF(HOUR, date_added, NOW()) AS age, TIMESTAMPDIFF(MINUTE, date_modified, NOW()) AS quiet FROM `" . DB_PREFIX . "tiarecolor_payment` WHERE order_id = '" . (int)$order_id . "' ORDER BY payment_id DESC")->rows;
	}

	// успішна спроба важливіша за останню: після оплати могли відкрити сторінку ще раз
	public function last($order_id) {
		$rows = $this->payments($order_id);

		foreach (array('paid', 'refunded') as $status) {
			foreach ($rows as $row) {
				if ($row['status'] == $status) {
					return $row;
				}
			}
		}

		return $rows ? $rows[0] : array();
	}

	public function find($service, $invoice_id) {
		return $this->db->query("SELECT * FROM `" . DB_PREFIX . "tiarecolor_payment` WHERE service = '" . $this->db->escape($service) . "' AND invoice_id = '" . $this->db->escape($invoice_id) . "'")->row;
	}

	/**
	 * Почати оплату. Відповідь: array(url) або array(action, fields) — куди перейти; array(done => true) — платити вже не потрібно; array(error).
	 */
	public function start($order_id) {
		// кілька натискань поспіль або дві вкладки: друга чекає й отримує той самий рахунок
		$lock = "'" . md5('tcpay-' . DB_DATABASE . '-' . (int)$order_id) . "'";

		if (!(int)$this->db->query("SELECT GET_LOCK(" . $lock . ", 25) AS ok")->row['ok']) {
			return array('error' => self::NOT_OPENED);
		}

		$start = $this->begin($order_id);
		$this->db->query("SELECT RELEASE_LOCK(" . $lock . ")");

		return $start;
	}

	private function begin($order_id) {
		$order = $this->order($order_id);
		$service = $this->pay()->service();

		if (!$order || $service === '') {
			return array('error' => 'Онлайн-оплата зараз недоступна. Менеджер надішле посилання для оплати.');
		}

		$last = $this->last($order_id);

		if ($last && TiarecolorPay::open($last) && (int)$last['age'] < 72) {
			$this->check($last);   // могли заплатити в іншій вкладці
			$last = $this->last($order_id);
			$order = $this->order($order_id);
		}

		if ($last && ($last['status'] == 'paid' || $this->busy($last)) || !$this->payable($order['order_status_id'])) {
			return array('done' => true);
		}

		// платити нічого або менеджер змінив спосіб оплати: посилання зі старого листа вже не діє
		if ($order['amount'] <= 0 || $order['payment_code'] != 'tiarecolor_card') {
			return array('done' => true);
		}

		if ($order['currency_code'] != 'UAH') {
			return array('error' => 'Онлайн-оплата працює лише в гривні. Менеджер надішле посилання для оплати.');
		}

		$urls = array('back' => $this->link('back', $order_id), 'hook' => str_replace('&amp;', '&', $this->url->link('extension/payment/tiarecolor_card/' . $service, '', true)));
		$name = html_entity_decode($this->config->get('config_name'), ENT_QUOTES, 'UTF-8');
		$data = array('order_id' => (int)$order_id, 'amount' => $order['amount'], 'description' => 'Оплата замовлення №' . (int)$order_id . ', ' . $name, 'email' => filter_var($order['email'], FILTER_VALIDATE_EMAIL) ? $order['email'] : '');

		// незавершена спроба на ту саму суму: повертаємо на ту саму сторінку, а не плодимо рахунки
		if ($last && $last['status'] == 'new' && $last['service'] == $service && (int)$last['amount'] == $order['amount'] && (int)$last['age'] < 23) {
			if ($service == 'mono' && $last['page_url'] !== '') {
				return array('url' => $last['page_url']);
			}

			if ($service == 'liqpay') {
				return $this->pay()->liqpayForm($data, $urls, $last['invoice_id']);
			}
		}

		// суму замовлення або сервіс змінили: за старими рахунками платити вже не можна. Рахунок mono, який не закрився,
		// і форму LiqPay далі перевіряємо: за ними ще можуть заплатити
		foreach ($this->payments($order_id) as $row) {
			if ($row['status'] == 'new' && $row['invoice_id'] !== '' && ($row['service'] != 'mono' || (int)$row['age'] >= 24 || $this->pay()->cancel($row['service'], $row['invoice_id']))) {
				$this->db->query("UPDATE `" . DB_PREFIX . "tiarecolor_payment` SET status = 'failed', state = 'replaced', error = 'замінено новим рахунком', date_modified = NOW() WHERE payment_id = '" . (int)$row['payment_id'] . "' AND status = 'new'");
			}
		}

		$this->db->query("INSERT INTO `" . DB_PREFIX . "tiarecolor_payment` SET order_id = '" . (int)$order_id . "', service = '" . $this->db->escape($service) . "', amount = '" . (int)$order['amount'] . "', status = 'new', test = '" . (int)$this->pay()->test($service) . "', date_added = NOW(), date_modified = NOW()");

		$payment_id = (int)$this->db->getLastId();
		$start = $this->pay()->create($service, $data, $this->basket($order_id, $order['amount']), $urls, (int)$order_id . '-' . $payment_id);

		if (!$start) {
			$this->db->query("UPDATE `" . DB_PREFIX . "tiarecolor_payment` SET status = 'failed', state = 'not_created', error = '" . $this->db->escape($this->pay()->error) . "' WHERE payment_id = '" . $payment_id . "'");

			return array('error' => self::NOT_OPENED);
		}

		$this->db->query("UPDATE `" . DB_PREFIX . "tiarecolor_payment` SET invoice_id = '" . $this->db->escape($start['id']) . "', page_url = '" . $this->db->escape(isset($start['url']) ? $start['url'] : '') . "' WHERE payment_id = '" . $payment_id . "'");

		return $start;
	}

	/** Замовлення скасували, оплатили інакше або змінили його суму: сторінку оплати, що лишилася відкритою в покупця, закриваємо (mono) */
	public function close($order_id) {
		$order = $this->order($order_id);

		foreach ($order ? $this->payments($order_id) : array() as $row) {
			if ($row['status'] != 'new' || $row['invoice_id'] === '' || (int)$row['age'] >= 24 || ($this->payable($order['order_status_id']) && (int)$row['amount'] == $order['amount'] && $order['payment_code'] == 'tiarecolor_card')) {
				continue;
			}

			// не закрився — можливо, саме зараз платять: стан лишаємо, його перевірить pending()
			if ($this->pay()->hasKeys($row['service']) && $this->pay()->cancel($row['service'], $row['invoice_id'])) {
				$this->db->query("UPDATE `" . DB_PREFIX . "tiarecolor_payment` SET status = 'failed', state = 'closed', error = 'замовлення змінилося', date_modified = NOW() WHERE payment_id = '" . (int)$row['payment_id'] . "' AND status = 'new'");
			}
		}
	}

	// товари й сертифікати замовлення для чека; ціни — з уже врахованими знижками й бонусами
	private function basket($order_id, $amount) {
		$items = array();

		foreach ($this->db->query("SELECT op.order_product_id, op.product_id, op.name, op.model, op.quantity, op.total, op.tax, p.image FROM `" . DB_PREFIX . "order_product` op LEFT JOIN `" . DB_PREFIX . "product` p ON p.product_id = op.product_id WHERE op.order_id = '" . (int)$order_id . "'")->rows as $row) {
			$options = array();

			foreach ($this->db->query("SELECT value FROM `" . DB_PREFIX . "order_option` WHERE order_id = '" . (int)$order_id . "' AND order_product_id = '" . (int)$row['order_product_id'] . "' AND type <> 'file'")->rows as $option) {
				$options[] = $option['value'];
			}

			$items[] = array(
				'name'  => html_entity_decode($row['name'] . ($options ? ', ' . implode(', ', $options) : ''), ENT_QUOTES, 'UTF-8'),
				'code'  => $row['model'] !== '' ? $row['model'] : $row['product_id'],
				'qty'   => (int)$row['quantity'],
				'total' => (int)round(($row['total'] + $row['tax'] * $row['quantity']) * 100),
				'icon'  => $row['image'] && is_file(DIR_IMAGE . $row['image']) && !preg_match('/\s/', $row['image']) ? ($this->request->server['HTTPS'] ? HTTPS_SERVER : HTTP_SERVER) . 'image/' . $row['image'] : ''
			);
		}

		foreach ($this->db->query("SELECT order_voucher_id, description, amount FROM `" . DB_PREFIX . "order_voucher` WHERE order_id = '" . (int)$order_id . "'")->rows as $row) {
			$items[] = array('name' => html_entity_decode($row['description'], ENT_QUOTES, 'UTF-8'), 'code' => 'voucher-' . $row['order_voucher_id'], 'qty' => 1, 'total' => (int)round($row['amount'] * 100), 'icon' => '');
		}

		return TiarecolorPay::basket(array_values(array_filter($items, function ($i) { return $i['total'] > 0; })), $amount);
	}

	/* ---------- Результат ---------- */

	/** Перевірити в сервісу всі незавершені спроби замовлення; $paid — і оплачені: гроші могли повернути в кабінеті сервісу, а сповіщення не дійшло */
	public function sync($order_id, $paid = false) {
		foreach ($this->payments($order_id) as $row) {
			if ($row['invoice_id'] !== '' && (TiarecolorPay::open($row) && (int)$row['age'] < 32 * 24 || $paid && $row['status'] == 'paid' && (int)$row['age'] < 180 * 24)) {
				$this->check($row);
			}
		}
	}

	/**
	 * Незавершені спроби всіх замовлень: покупець заплатив і закрив вкладку, а сповіщення сервісу не дійшло (або дійшло, але сайт обірвався посередині).
	 * Кожну — не частіше ніж раз на 10 хвилин, три доби.
	 * Викликається сама: після відповіді відвідувачу (event.php) і коли менеджер відкриває замовлення; можна й планувальником хостингу.
	 */
	public function pending($limit = 5) {
		$this->pay();

		$rows = $this->db->query("SELECT p.* FROM `" . DB_PREFIX . "tiarecolor_payment` p WHERE (p.status IN ('new', 'wait') OR (p.status = 'failed' AND (p.state IN ('" . implode("', '", TiarecolorPay::UNFINISHED) . "') OR (p.state = 'replaced' AND p.service = 'liqpay'))) OR (" . $this->unfinishedSql() . ")) AND p.invoice_id <> '' AND p.date_added > DATE_SUB(NOW(), INTERVAL 3 DAY) AND p.date_added < DATE_SUB(NOW(), INTERVAL 3 MINUTE) AND (p.date_checked IS NULL OR p.date_checked < DATE_SUB(NOW(), INTERVAL 10 MINUTE)) ORDER BY p.payment_id DESC LIMIT " . (int)$limit)->rows;

		foreach ($rows as $row) {
			$this->check($row);

			if ($this->pay()->down()) {
				break;
			}
		}

		return count($rows);
	}

	/** Сповіщення приходять у будь-якому порядку: «обробляється» після відмови може бути запізнілим — перепитуємо сервіс. false — не оброблено, нехай надішле ще раз */
	public function hook($row, $state) {
		if ($state['status'] == 'wait' && $row['status'] == 'failed') {
			$this->check($row);

			return true;
		}

		return $this->apply($row, $state);
	}

	private function check($row) {
		// та сама спроба — не частіше ніж раз на 2 секунди (сторінка «Дякуємо» питає кілька разів поспіль)
		$this->db->query("UPDATE `" . DB_PREFIX . "tiarecolor_payment` SET date_checked = NOW() WHERE payment_id = '" . (int)$row['payment_id'] . "' AND (date_checked IS NULL OR date_checked < DATE_SUB(NOW(), INTERVAL 2 SECOND))");

		if ($row['invoice_id'] === '' || $this->db->countAffected() < 1 || !$this->pay()->hasKeys($row['service'])) {
			return;
		}

		$state = $this->pay()->state($row['service'], $row['invoice_id']);

		if ($state) {
			$this->apply($row, $state);
		}
	}

	/** Записати стан оплати й оновити замовлення. Сповіщення одного замовлення — по черзі: повернення не має обігнати оплату, яку ще обробляють */
	private function apply($row, $state) {
		$lock = "'" . md5('tcpaid-' . DB_DATABASE . '-' . (int)$row['order_id']) . "'";

		if (!(int)$this->db->query("SELECT GET_LOCK(" . $lock . ", 30) AS ok")->row['ok']) {
			return false;
		}

		$this->write($row, $state);
		$this->db->query("SELECT RELEASE_LOCK(" . $lock . ")");

		return true;
	}

	private function write($row, $state) {
		$id = (int)$row['payment_id'];
		$table = "`" . DB_PREFIX . "tiarecolor_payment`";
		$common = "state = '" . $this->db->escape(mb_substr($state['state'], 0, 32)) . "', method = '" . $this->db->escape(mb_substr($state['method'], 0, 64)) . "', date_modified = NOW()";

		switch ($state['status']) {
			case 'paid':
				$this->db->query("UPDATE " . $table . " SET status = 'paid', paid = '" . (int)$state['amount'] . "', error = '', date_paid = NOW(), " . $common . " WHERE payment_id = '" . $id . "' AND status NOT IN ('paid', 'refunded')");

				if ($this->db->countAffected() > 0 || $this->unfinished($row)) {
					$this->paid($row, $state);
				}

				// повернули частину грошей
				if ($state['refunded'] > 0) {
					$this->db->query("UPDATE " . $table . " SET refunded = '" . (int)$state['refunded'] . "', date_modified = NOW() WHERE payment_id = '" . $id . "' AND status = 'paid' AND refunded < '" . (int)$state['refunded'] . "'");

					if ($this->db->countAffected() > 0) {
						$this->note($row['order_id'], 'Повернено частину оплати: ' . $this->money($state['refunded']) . ' із ' . $this->money($state['amount']) . '.');
					}
				}
				break;

			case 'refunded':
				$this->db->query("UPDATE " . $table . " SET status = 'refunded', refunded = '" . (int)$state['refunded'] . "', " . $common . " WHERE payment_id = '" . $id . "' AND status <> 'refunded'");

				if ($this->db->countAffected() > 0 || $this->unfinished($row, 'refunded')) {
					$this->refunded($row, $state);
				}
				break;

			case 'failed':
				$this->db->query("UPDATE " . $table . " SET status = 'failed', error = '" . $this->db->escape(mb_substr($state['error'], 0, 255)) . "', " . $common . " WHERE payment_id = '" . $id . "' AND (status IN ('new', 'wait') OR (status = 'failed' AND state <> '" . $this->db->escape(mb_substr($state['state'], 0, 32)) . "'))");
				break;

			case 'wait':
				$this->db->query("UPDATE " . $table . " SET status = 'wait', error = '', " . $common . " WHERE payment_id = '" . $id . "' AND status IN ('new', 'failed', 'wait') AND state <> '" . $this->db->escape(mb_substr($state['state'], 0, 32)) . "'");

				// LiqPay: гроші списані, але магазин ще не може їх отримати — без менеджера не зрушить
				$stuck = array('wait_accept' => 'магазин ще не активовано в кабінеті LiqPay', 'wait_card' => 'у кабінеті LiqPay не вказано, куди зараховувати гроші');

				if ($this->db->countAffected() > 0 && isset($stuck[$state['state']])) {
					$text = 'LiqPay списав гроші з покупця, але ' . $stuck[$state['state']] . '. Щойно це виправите, замовлення саме стане оплаченим.';
					$this->note($row['order_id'], $text);
					$this->alert($row['order_id'], 'Замовлення №' . $row['order_id'] . ': оплата чекає на вас у LiqPay', $text, $row, $state);
				}
				break;
		}
	}

	// оплату або повернення записано, а в історії замовлення їх немає: сайт обірвався посередині. true — доводимо до кінця
	private function unfinished($row, $status = 'paid') {
		$this->db->query("UPDATE `" . DB_PREFIX . "tiarecolor_payment` p SET p.date_modified = NOW() WHERE p.payment_id = '" . (int)$row['payment_id'] . "' AND p.status = '" . $status . "' AND " . $this->unfinishedSql());

		return $this->db->countAffected() > 0;
	}

	private function unfinishedSql() {
		$note = "p.date_modified < DATE_SUB(NOW(), INTERVAL 2 MINUTE) AND NOT EXISTS (SELECT 1 FROM `" . DB_PREFIX . "order_history` h WHERE h.order_id = p.order_id AND ";

		return "((p.status = 'paid' AND " . $note . "h.date_added >= p.date_paid AND h.comment LIKE '%плату%')) OR (p.status = 'refunded' AND " . $note . "h.date_added >= p.date_modified AND h.comment LIKE '%оверн%')))";
	}

	private function paid($row, $state) {
		$order = $this->order($row['order_id']);

		if (!$order) {
			return;
		}

		$sum = $this->money($state['amount']);
		$test = (int)$row['test'] ? ' Тестова оплата, гроші не списано.' : '';
		$status_id = (int)$order['order_status_id'];

		if ($state['ccy'] == 'UAH' && $state['amount'] >= $order['amount'] && $this->payable($status_id)) {
			$subject = 'Замовлення №' . $row['order_id'] . ' оплачено: ' . $sum;

			// суму замовлення зменшили, коли сторінку оплати вже було відкрито
			if ($state['amount'] > $order['amount']) {
				$extra = 'Сума замовлення — ' . $this->money($order['amount']) . ', тобто покупець переплатив ' . $this->money($state['amount'] - $order['amount']) . '. Різницю поверніть у кабінеті ' . TiarecolorPay::NAMES[$row['service']] . '.';
				$this->note($row['order_id'], $extra);
			} else {
				$extra = '';
			}

			if ($this->onlyVouchers($row['order_id'])) {
				// завершений статус одразу надсилає лист із кодом сертифіката й робить код дійсним
				$done = array_map('intval', (array)$this->config->get('config_complete_status'));
				$ok = $this->history($row['order_id'], $done ? $done[0] : $this->paidStatus(), 'Оплату ' . $sum . ' отримано, дякуємо! Код сертифіката надіслали на e-mail отримувача.' . $test, true);
				$text = 'Код сертифіката вже надіслано отримувачу. ';
			} else {
				$ok = $this->history($row['order_id'], $this->paidStatus(), 'Оплату ' . $sum . ' отримано, дякуємо! Збираємо замовлення й надішлемо номер накладної.' . $test, true);
				$text = 'Можна збирати й відправляти. ';
			}

			if ($ok) {
				$this->alert($row['order_id'], $subject, trim($text . $extra . $test), $row, $state);
			} else {
				$this->alert($row['order_id'], 'Замовлення №' . $row['order_id'] . ': перевірте оплату ' . $sum, 'Гроші надійшли, але замовлення ще не стало оплаченим. Причина — в історії замовлення.' . $test, $row, $state);
			}

			return;
		}

		// гроші прийшли, але щось не так: статус не чіпаємо, рішення — за менеджером
		$service = TiarecolorPay::NAMES[$row['service']];

		if ($this->db->query("SELECT 1 FROM `" . DB_PREFIX . "tiarecolor_payment` WHERE order_id = '" . (int)$row['order_id'] . "' AND payment_id <> '" . (int)$row['payment_id'] . "' AND status = 'paid' LIMIT 1")->num_rows) {
			$why = 'Це друга оплата того самого замовлення: поверніть зайві гроші в кабінеті ' . $service . '.';
		} elseif ($this->isPaidStatus($status_id)) {
			$why = 'Замовлення вже мало статус оплаченого, тож статус не змінено. Якщо за нього вже заплатили інакше, поверніть цю оплату в кабінеті ' . $service . '.';
		} elseif ($state['ccy'] != 'UAH' || $state['amount'] < $order['amount']) {
			$why = 'Сума замовлення — ' . $this->money($order['amount']) . ', вона більша за оплату. Статус не змінено, перевірте замовлення.';
		} else {
			$why = 'Замовлення на той момент було скасоване або закрите. Статус не змінено: відновіть замовлення або поверніть гроші.';
		}

		$this->note($row['order_id'], 'Отримано оплату карткою: ' . $sum . '. ' . $why . $test);
		$this->alert($row['order_id'], 'Замовлення №' . $row['order_id'] . ': перевірте оплату ' . $sum, $why . $test, $row, $state);
	}

	private function refunded($row, $state) {
		$order = $this->order($row['order_id']);

		if (!$order) {
			return;
		}

		$status_id = $this->refundStatus();
		$sum = $this->money($state['refunded']);
		$other = (int)$this->db->query("SELECT SUM(paid - refunded) AS total FROM `" . DB_PREFIX . "tiarecolor_payment` WHERE order_id = '" . (int)$row['order_id'] . "' AND payment_id <> '" . (int)$row['payment_id'] . "' AND status = 'paid'")->row['total'];

		// повернули зайву (другу) оплату: замовлення й далі оплачене
		if ($other > 0 && $other >= (int)$order['amount']) {
			$this->note($row['order_id'], 'Повернено зайву оплату ' . $sum . ' на картку. Замовлення лишається оплаченим.');
		} elseif ($other > 0) {
			// за другою оплатою ще лишаються гроші: частину повернули раніше — статус вирішує менеджер
			$this->note($row['order_id'], 'Повернено ' . $sum . ' на картку. За замовленням лишається оплачено ' . $this->money($other) . ' із ' . $this->money($order['amount']) . '. Статус не змінено, перевірте замовлення.');
		} elseif ((int)$order['order_status_id'] == $status_id) {
			$this->note($row['order_id'], 'Гроші повернено на картку: ' . $sum . '.');
		} else {
			$this->history($row['order_id'], $status_id, 'Повернули ' . $sum . ' на картку, з якої була оплата.', true);
		}
	}

	// гроші вже отримано, тож збій листа чи стороннього модуля не має лишити замовлення неоплаченим.
	// Якщо ж статус змінив сам сайт (бонуси вже витрачено, треба доплатити — event/bonuscheck), його рішення лишається
	private function history($order_id, $status_id, $text, $notify) {
		$this->load->model('checkout/order');

		$failed = false;

		try {
			$this->model_checkout_order->addOrderHistory((int)$order_id, (int)$status_id, $text, $notify);
		} catch (\Throwable $error) {
			$failed = true;
			$this->log->write('Tiarecolor, статус оплаченого замовлення №' . (int)$order_id . ': ' . $error->getMessage());
		}

		$order = $this->order($order_id);

		if ($failed && (int)$order['order_status_id'] != (int)$status_id) {
			$this->db->query("UPDATE `" . DB_PREFIX . "order` SET order_status_id = '" . (int)$status_id . "', date_modified = NOW() WHERE order_id = '" . (int)$order_id . "'");
			$this->note($order_id, $text);

			return true;
		}

		return (int)$order['order_status_id'] == (int)$status_id;
	}

	// запис в історії для менеджера: без листа покупцю й без зміни статусу
	private function note($order_id, $text) {
		$this->db->query("INSERT INTO `" . DB_PREFIX . "order_history` SET order_id = '" . (int)$order_id . "', order_status_id = (SELECT order_status_id FROM `" . DB_PREFIX . "order` WHERE order_id = '" . (int)$order_id . "'), notify = '0', comment = '" . $this->db->escape($text) . "', date_added = NOW()");
	}

	private function money($kop) {
		$value = $kop / 100;

		return number_format($value, $kop % 100 ? 2 : 0, ',', "\xc2\xa0") . "\xc2\xa0грн";
	}

	// лист магазину: на головну пошту й додаткові адреси з налаштувань
	private function alert($order_id, $subject, $text, $row, $state) {
		require_once(DIR_SYSTEM . 'library/tiarecolor/mail.php');
		$this->load->model('extension/tiarecolor/theme');

		$m = TiarecolorMail::styles();
		$e = function ($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); };
		$buyer = $this->db->query("SELECT firstname, lastname, telephone FROM `" . DB_PREFIX . "order` WHERE order_id = '" . (int)$order_id . "'")->row;
		$html = TiarecolorMail::layout($this->model_extension_tiarecolor_theme->mailBrand(), $subject, '<h1 class="tc-h1" style="' . $m['h1'] . '">' . $e($subject) . '</h1><p style="' . $m['p'] . '">' . $e($text) . '</p>' . TiarecolorMail::rows(array(
			'Покупець' => $e(html_entity_decode($buyer['firstname'] . ' ' . $buyer['lastname'], ENT_QUOTES, 'UTF-8')),
			'Телефон'  => $e($buyer['telephone']),
			'Оплата'   => $e(TiarecolorPay::NAMES[$row['service']] . ($state['method'] !== '' ? ', ' . $state['method'] : ''))
		)) . '<p style="margin:26px 0 6px;text-align:center;"><a class="tc-btn" href="' . $e(rtrim(HTTP_SERVER, '/') . '/admin/index.php?route=sale/order/info&order_id=' . (int)$order_id) . '" style="' . $m['btn'] . '">Відкрити в адмінці</a></p>');

		$to = array_filter(array_map('trim', explode(',', $this->config->get('config_email') . ',' . $this->config->get('config_mail_alert_email'))), function ($mail) { return filter_var($mail, FILTER_VALIDATE_EMAIL); });

		foreach (array_unique($to) as $mail) {
			try {
				TiarecolorMail::send($this->config, $mail, $subject, $html);
			} catch (\Throwable $error) {
				$this->log->write('Tiarecolor, лист про оплату: ' . $error->getMessage());
			}
		}
	}
}
