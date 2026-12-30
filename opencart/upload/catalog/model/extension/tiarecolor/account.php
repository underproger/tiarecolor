<?php
/**
 * Tiarecolor — дані кабінету покупця й майстра: меню, статистика, замовлення, адреси, реферальна програма, верифікація.
 * Майстер — покупець у групі master_group_id (налаштування теми). Реферальна програма — стандартна партнерська програма
 * OpenCart (oc_customer_affiliate, комісія в замовленні), tiare bonus — баланс транзакцій покупця (списується в кошику за галочкою).
 * Програма доступна майстрам або, якщо так вибрано в налаштуваннях теми, усім покупцям.
 */
class ModelExtensionTiarecolorAccount extends Model {
	private $customer_info = null;

	private function theme() {
		$this->load->model('extension/tiarecolor/theme');

		return $this->model_extension_tiarecolor_theme;
	}

	public function info() {
		if ($this->customer_info === null) {
			$this->load->model('account/customer');

			$this->customer_info = $this->customer->isLogged() ? $this->model_account_customer->getCustomer($this->customer->getId()) : array();
		}

		return $this->customer_info;
	}

	public function isMaster() {
		return $this->theme()->isMaster();
	}

	/* ---------- Заявка на верифікацію (таблиця oc_tiarecolor_verify; рішення приймає адмін у Покупці → «Заявки майстрів») ---------- */
	private $verification = null;

	public function verification() {
		if ($this->verification === null) {
			$this->verification = array();
			$customer_id = (int)$this->customer->getId();

			if ($customer_id) {
				try {
					$query = $this->db->query("SELECT status, data, reason, date_added, date_modified FROM " . DB_PREFIX . "tiarecolor_verify WHERE customer_id = '" . $customer_id . "'");

					if ($query->num_rows) {
						$data = json_decode($query->row['data'], true);
						$this->verification = array_merge(is_array($data) ? $data : array(), array(
							'status' => $query->row['status'],
							'reason' => $query->row['reason'],
							'date'   => date('d.m.Y', strtotime($query->row['date_added']))
						));
					}
				} catch (Exception $e) {
					// таблиці ще немає (не виконано SQL-оновлення) — читаємо стару заявку з профілю
				}

				if (!$this->verification) {
					$info = $this->info();
					$fields = $info && $info['custom_field'] ? json_decode($info['custom_field'], true) : array();

					if (is_array($fields) && !empty($fields['tc_verify']) && is_array($fields['tc_verify'])) {
						$this->verification = $fields['tc_verify'];
					}
				}
			}
		}

		return $this->verification;
	}

	public function saveVerification($data) {
		$customer_id = (int)$this->customer->getId();
		$status = isset($data['status']) ? $data['status'] : 'wait';

		unset($data['status'], $data['reason']);

		$sql = "INSERT INTO " . DB_PREFIX . "tiarecolor_verify SET customer_id = '" . $customer_id . "', status = '" . $this->db->escape($status) . "', data = '" . $this->db->escape(json_encode($data, JSON_UNESCAPED_UNICODE)) . "', reason = '', date_added = NOW(), date_modified = NOW() ON DUPLICATE KEY UPDATE status = VALUES(status), data = VALUES(data), reason = '', date_added = NOW(), date_modified = NOW()";

		try {
			$this->db->query($sql);
		} catch (Exception $e) {
			$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "tiarecolor_verify` (`customer_id` int(11) NOT NULL, `status` varchar(16) NOT NULL DEFAULT 'wait', `data` mediumtext NOT NULL, `reason` text NOT NULL, `date_added` datetime NOT NULL, `date_modified` datetime NOT NULL, PRIMARY KEY (`customer_id`), KEY `status` (`status`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
			$this->db->query($sql);
		}

		// стара копія заявки в профілі більше не потрібна
		$info = $this->info();
		$fields = $info && $info['custom_field'] ? json_decode($info['custom_field'], true) : array();

		if (is_array($fields) && isset($fields['tc_verify'])) {
			unset($fields['tc_verify']);
			$this->db->query("UPDATE " . DB_PREFIX . "customer SET custom_field = '" . $this->db->escape(json_encode($fields ? $fields : array(), JSON_UNESCAPED_UNICODE)) . "' WHERE customer_id = '" . $customer_id . "'");
		}

		$this->verification = null;
		$this->customer_info = null;
	}

	/* ---------- Меню кабінету ---------- */
	public function nav() {
		$links = $this->theme()->links();
		$info = $this->theme()->get('info');
		$info_link = function ($key) use ($info) {
			return isset($info[$key]) ? $this->url->link('information/information', 'information_id=' . (int)$info[$key]) : '';
		};

		// «Повернення» — лише тим, хто вже надсилав заявку: там її стан
		$returns = array('Повернення', $this->hasReturns() ? $this->url->link('account/return', '', true) : '', array('account/return', 'account/return/info'));

		if ($this->isMaster()) {
			$items = array(
				array('Огляд майстра', $links['account'], array('account/account')),
				array('Замовлення за спец-цінами', $links['order'], array('account/order', 'account/order/info')),
				array('Обране', $links['wishlist'], array('account/wishlist')),
				array('Реферальна програма', $this->url->link('extension/tiarecolor/account/referrals', '', true), array('extension/tiarecolor/account/referrals')),
				array('Tiare bonus', $this->url->link('account/transaction', '', true), array('account/transaction')),
				array('Статус і верифікація', $this->url->link('extension/tiarecolor/account/verify', '', true), array('extension/tiarecolor/account/verify')),
				array('Особисті дані', $this->url->link('account/edit', '', true), array('account/edit', 'account/password')),
				array('Адреси доставки', $this->url->link('account/address', '', true), array('account/address')),
				$returns
			);
		} else {
			$items = array(
				array('Огляд', $links['account'], array('account/account')),
				array('Мої замовлення', $links['order'], array('account/order', 'account/order/info')),
				$returns,
				array('Обране', $links['wishlist'], array('account/wishlist')),
				array('Особисті дані', $this->url->link('account/edit', '', true), array('account/edit', 'account/password')),
				array('Адреси доставки', $this->url->link('account/address', '', true), array('account/address')),
				array('Реферальна програма', $this->theme()->hasReferral() ? $this->url->link('extension/tiarecolor/account/referrals', '', true) : '', array('extension/tiarecolor/account/referrals')),
				// бонуси: учасникам реферальної програми або якщо на балансі щось є
				array('Tiare bonus', $this->theme()->hasReferral() || $this->theme()->bonusBalance() > 0 ? $this->url->link('account/transaction', '', true) : '', array('account/transaction')),
				array('Система лояльності', $info_link('loyalty'), array()),
				array('Стати майстром', $this->url->link('extension/tiarecolor/account/verify', '', true), array('extension/tiarecolor/account/verify'))
			);
		}

		$route = isset($this->request->get['route']) ? (string)$this->request->get['route'] : '';
		$out = array();

		foreach ($items as $item) {
			if ($item[1]) {
				$out[] = array('name' => $item[0], 'href' => $item[1], 'active' => in_array($route, $item[2]));
			}
		}

		return $out;
	}

	private function hasReturns() {
		return (bool)$this->db->query("SELECT return_id FROM `" . DB_PREFIX . "return` WHERE customer_id = '" . (int)$this->customer->getId() . "' LIMIT 1")->num_rows;
	}

	public function user() {
		$info = $this->info();

		if (!$info) {
			return array('name' => '', 'initials' => '', 'role' => '');
		}

		$name = trim($info['firstname'] . ' ' . $info['lastname']);
		$initials = utf8_strtoupper(utf8_substr($info['firstname'], 0, 1) . utf8_substr($info['lastname'], 0, 1));
		$verify = $this->verification();

		if ($this->isMaster()) {
			$role = 'Майстер' . (!empty($verify['salon']) ? ' / ' . $verify['salon'] : ' / салон');
		} else {
			$role = 'Роздрібний клієнт';
		}

		return array('name' => $name, 'initials' => $initials, 'role' => $role);
	}

	/* ---------- Замовлення ---------- */
	// статуси OpenCart, у яких замовлення не відбулося (скасовано, відмовлено, повернено гроші…)
	private $cancelled = array(7, 8, 9, 10, 11, 12, 13, 14, 16);
	public function cancelledStatuses() {
		return $this->cancelled;
	}

	// рядки підсумків замовлення, які є знижкою
	private $discount = "value < 0 AND code NOT IN ('credit', 'voucher')";

	// клас мітки статусу в макеті: accepted / paid / delivered / cancelled
	public function statusKind($order_status_id) {
		$id = (int)$order_status_id;
		$complete = array_map('intval', (array)$this->config->get('config_complete_status'));

		if (in_array($id, $complete)) {
			return 'delivered';
		}

		if (in_array($id, $this->cancelled)) {
			return 'cancelled';
		}

		// ті самі статуси, за якими рахуються накопичувальна знижка й кешбек (налаштування теми)
		if (in_array($id, $this->theme()->paidStatuses())) {
			return 'paid';
		}

		return 'accepted';
	}

	public function orderStats() {
		$cid = (int)$this->customer->getId();

		// «Сума оплачених» — ті самі статуси, за якими рахується накопичувальна знижка
		$this->load->model('extension/tiarecolor/theme');
		$count = $this->db->query("SELECT COUNT(*) AS total FROM `" . DB_PREFIX . "order` WHERE customer_id = '" . $cid . "' AND order_status_id > '0'");

		return array('paid' => $this->model_extension_tiarecolor_theme->paidSum($cid), 'count' => (int)$count->row['total']);
	}

	/* Умова для списку замовлень: свої, оформлені, а з $kind — лише з такою міткою (paid / delivered / cancelled) */
	private function ordersWhere($kind) {
		$sql = "o.customer_id = '" . (int)$this->customer->getId() . "' AND o.order_status_id > '0' AND o.store_id = '" . (int)$this->config->get('config_store_id') . "'";

		if ($kind) {
			$ids = array(0);

			foreach ($this->db->query("SELECT DISTINCT order_status_id FROM " . DB_PREFIX . "order_status")->rows as $row) {
				if ($this->statusKind($row['order_status_id']) == $kind) {
					$ids[] = (int)$row['order_status_id'];
				}
			}

			$sql .= " AND o.order_status_id IN (" . implode(',', $ids) . ")";
		}

		return $sql;
	}

	public function ordersTotal($kind = '') {
		return (int)$this->db->query("SELECT COUNT(*) AS total FROM `" . DB_PREFIX . "order` o WHERE " . $this->ordersWhere($kind))->row['total'];
	}

	public function orders($start, $limit, $kind = '') {
		$query = $this->db->query("SELECT o.order_id, o.order_status_id, os.name AS status, o.date_added, o.total, o.currency_code, o.currency_value FROM `" . DB_PREFIX . "order` o LEFT JOIN " . DB_PREFIX . "order_status os ON (o.order_status_id = os.order_status_id AND os.language_id = '" . (int)$this->config->get('config_language_id') . "') WHERE " . $this->ordersWhere($kind) . " ORDER BY o.order_id DESC LIMIT " . (int)$start . "," . (int)$limit);

		$rows = array();

		foreach ($query->rows as $order) {
			$rows[] = $this->orderRow($order);
		}

		return $rows;
	}

	/**
	 * Роздрібні ціни товарів на день замовлення: product_id => ціна (oc_tiarecolor_order_retail, записує подія orderretail).
	 * Ціна в каталозі потім змінюється, а «Знижка» й «Економія» в давньому замовленні мають лишатися такими, як були.
	 */
	public function retailPrices($order_id) {
		try {
			return array_column($this->db->query("SELECT product_id, price FROM " . DB_PREFIX . "tiarecolor_order_retail WHERE order_id = '" . (int)$order_id . "'")->rows, 'price', 'product_id');
		} catch (Exception $e) {
			return array();   // таблиці ще немає (не натиснуто «Оновити дані»)
		}
	}

	public function orderRow($order) {
		$this->load->model('extension/tiarecolor/theme');

		$prices = $this->retailPrices($order['order_id']);
		$products = $this->db->query("SELECT op.order_product_id, op.product_id, op.quantity, op.price, op.total, p.image FROM " . DB_PREFIX . "order_product op LEFT JOIN " . DB_PREFIX . "product p ON (op.product_id = p.product_id) WHERE op.order_id = '" . (int)$order['order_id'] . "'")->rows;

		$thumbs = array();
		$retail = 0;
		$paid = 0;

		foreach ($products as $i => $product) {
			if ($i < 3) {
				$thumbs[] = $this->model_extension_tiarecolor_theme->photo($this->model_extension_tiarecolor_theme->orderImage($product['order_product_id'], $product['product_id'], $product['image']), 100, 100);
			}

			$retail += max(isset($prices[$product['product_id']]) ? (float)$prices[$product['product_id']] : 0, (float)$product['price']) * (int)$product['quantity'];
			$paid += (float)$product['total'];
		}

		$money = function ($value) use ($order) {
			return $this->currency->format($value, $order['currency_code'], $order['currency_value']);
		};

		// накопичувальна знижка й промокод — теж економія (бонуси й сертифікат — це оплата)
		$saving = $retail - $paid + (float)$this->db->query("SELECT SUM(-value) AS total FROM " . DB_PREFIX . "order_total WHERE order_id = '" . (int)$order['order_id'] . "' AND " . $this->discount)->row['total'];

		$kind = $this->statusKind($order['order_status_id']);
		$this->load->model('extension/payment/tiarecolor_card');

		return array(
			'order_id' => $order['order_id'],
			'date'     => date('d.m.y', strtotime($order['date_added'])),
			'thumbs'   => $thumbs,
			'more'     => max(0, count($products) - 3),
			'total'    => $money($order['total']),
			'retail'   => $money($retail),
			'saving'   => $saving > 0.009 ? '−' . $money($saving) : '',
			'status'   => $order['status'],
			'kind'     => $kind,
			'pay'      => $this->model_extension_payment_tiarecolor_card->payable($order['order_status_id']) ? $this->model_extension_payment_tiarecolor_card->payLink($order['order_id']) : '',
			'href'     => $this->url->link('account/order/info', 'order_id=' . $order['order_id'], true)
		);
	}

	/* Чи оформлено замовлення за цінами майстра. Записує подія orderretail; у давніших замовленнях — за групою покупця в самому замовленні */
	private function masterSql() {
		$group = "o.customer_group_id = '" . (int)$this->theme()->get('master_group_id') . "'";

		try {
			if ($this->db->query("SHOW COLUMNS FROM `" . DB_PREFIX . "tiarecolor_order_retail` LIKE 'master'")->num_rows) {
				return "IFNULL((SELECT MAX(om.master) FROM " . DB_PREFIX . "tiarecolor_order_retail om WHERE om.order_id = o.order_id), " . $group . ")";
			}
		} catch (Exception $e) {
			// таблиці ще немає (не натиснуто «Оновити дані»)
		}

		return $group;
	}

	public function masterOrder($order_id) {
		return (bool)$this->db->query("SELECT o.order_id FROM `" . DB_PREFIX . "order` o WHERE o.order_id = '" . (int)$order_id . "' AND " . $this->masterSql())->num_rows;
	}

	/* Майстер: скільки замовлень за спец-цінами і скільки на них зекономлено відносно роздрібу (без скасованих) */
	public function masterStats() {
		$where = $this->ordersWhere('') . " AND o.order_status_id NOT IN (" . implode(',', $this->cancelled) . ") AND " . $this->masterSql();
		$saving = (float)$this->db->query("SELECT SUM(-value) AS total FROM `" . DB_PREFIX . "order` o JOIN " . DB_PREFIX . "order_total ot ON (ot.order_id = o.order_id) WHERE " . $where . " AND " . $this->discount)->row['total'];

		try {
			$saving += (float)$this->db->query("SELECT SUM(GREATEST(r.price - op.price, 0) * op.quantity) AS saving FROM `" . DB_PREFIX . "order` o JOIN " . DB_PREFIX . "order_product op ON (op.order_id = o.order_id) JOIN " . DB_PREFIX . "tiarecolor_order_retail r ON (r.order_id = op.order_id AND r.product_id = op.product_id) WHERE " . $where)->row['saving'];
		} catch (Exception $e) {
			// таблиці ще немає (не натиснуто «Оновити дані»)
		}

		$count = (int)$this->db->query("SELECT COUNT(*) AS total FROM `" . DB_PREFIX . "order` o WHERE " . $where)->row['total'];

		return array('count' => $count, 'saving' => $saving);
	}

	/* ---------- Повернення ---------- */
	/* Статус свого замовлення; null — такого замовлення в покупця немає */
	public function orderStatus($order_id) {
		$row = $this->db->query("SELECT order_status_id FROM `" . DB_PREFIX . "order` WHERE order_id = '" . (int)$order_id . "' AND customer_id = '" . (int)$this->customer->getId() . "' AND order_status_id > '0'")->row;

		return $row ? (int)$row['order_status_id'] : null;
	}

	/**
	 * Товари з оплачених і отриманих замовлень покупця: left — скільки ще можна повернути (куплене мінус те, на що заявку вже подано).
	 * Той самий товар двома рядками замовлення — один рядок із загальною кількістю.
	 * Відхилені заявки не рахуються. $order_id — лише одне замовлення; без нього — останні 60 товарів, які ще можна повернути.
	 */
	public function returnable($order_id = 0) {
		$cid = (int)$this->customer->getId();
		$ids = array(-1);

		foreach ($this->db->query("SELECT DISTINCT order_status_id FROM " . DB_PREFIX . "order_status")->rows as $row) {
			if (in_array($this->statusKind($row['order_status_id']), array('paid', 'delivered'))) {
				$ids[] = (int)$row['order_status_id'];
			}
		}

		$rows = $this->db->query("SELECT o.order_id, o.date_added, op.product_id, op.name, op.model, op.quantity FROM `" . DB_PREFIX . "order` o JOIN " . DB_PREFIX . "order_product op ON (op.order_id = o.order_id) WHERE o.customer_id = '" . $cid . "' AND o.order_status_id IN (" . implode(',', $ids) . ")" . ((int)$order_id ? " AND o.order_id = '" . (int)$order_id . "'" : '') . " ORDER BY o.order_id DESC, op.order_product_id LIMIT 500")->rows;
		$out = array();
		$plain = function ($text) {
			return utf8_strtolower(trim((string)$text));
		};

		foreach ($rows as $row) {
			$key = (int)$row['order_id'] . '|' . (int)$row['product_id'] . '|' . $plain($row['model']);

			if (isset($out[$key])) {
				$out[$key]['quantity'] += (int)$row['quantity'];
			} else {
				$out[$key] = $row;
			}

			$out[$key]['left'] = (int)$out[$key]['quantity'];
		}

		$asked = $this->db->query("SELECT r.order_id, r.product_id, r.product, r.model, r.quantity, rs.name AS status FROM `" . DB_PREFIX . "return` r LEFT JOIN " . DB_PREFIX . "return_status rs ON (rs.return_status_id = r.return_status_id AND rs.language_id = '" . (int)$this->config->get('config_language_id') . "') WHERE r.customer_id = '" . $cid . "'" . ((int)$order_id ? " AND r.order_id = '" . (int)$order_id . "'" : ''))->rows;

		foreach ($asked as $row) {
			if (preg_match('/відхил|відмов|скасов/iu', (string)$row['status'])) {
				continue;
			}

			$quantity = max(1, (int)$row['quantity']);
			$exact = (int)$row['order_id'] . '|' . (int)$row['product_id'] . '|' . $plain($row['model']);

			// заявки, заповнені вручну, — за артикулом або назвою
			foreach (isset($out[$exact]) ? array($exact) : array_keys($out) as $key) {
				$same = $key === $exact || ((int)$out[$key]['order_id'] == (int)$row['order_id'] && ($plain($out[$key]['model']) === $plain($row['model']) || $plain($out[$key]['name']) === $plain($row['product'])));

				if ($same && $quantity > 0) {
					$used = min($quantity, $out[$key]['left']);
					$out[$key]['left'] -= $used;
					$quantity -= $used;
				}
			}
		}

		if ((int)$order_id) {
			return array_values($out);
		}

		return array_slice(array_values(array_filter($out, function ($row) { return $row['left'] > 0; })), 0, 60);
	}

	/* ---------- Реферальна програма (партнерська програма OpenCart) ---------- */
	public function affiliate($create = false) {
		$cid = (int)$this->customer->getId();
		$query = $this->db->query("SELECT * FROM " . DB_PREFIX . "customer_affiliate WHERE customer_id = '" . $cid . "'");

		if (!$query->num_rows && $create) {
			$info = $this->info();
			$base = preg_replace('/[^a-z0-9]+/', '', strtolower($this->translit($info['firstname'])));
			$code = ($base ?: 'master') . '-' . $cid;
			$commission = (float)$this->theme()->get('referral_commission', $this->config->get('config_affiliate_commission') ?: 10);

			$this->db->query("INSERT INTO " . DB_PREFIX . "customer_affiliate SET customer_id = '" . $cid . "', company = '', website = '', tracking = '" . $this->db->escape($code) . "', commission = '" . $commission . "', tax = '', payment = '', cheque = '', paypal = '', bank_name = '', bank_branch_number = '', bank_swift_code = '', bank_account_name = '', bank_account_number = '', custom_field = '[]', status = '1', date_added = NOW()");

			$query = $this->db->query("SELECT * FROM " . DB_PREFIX . "customer_affiliate WHERE customer_id = '" . $cid . "'");
		}

		return $query->row;
	}

	public function referralLink($tracking) {
		$home = rtrim(str_replace('&amp;', '&', $this->url->link('common/home')), '/');

		if (strpos($home, '?') !== false) {
			return $home . '&tracking=' . urlencode($tracking);
		}

		return $home . '/?tracking=' . urlencode($tracking);
	}

	/* Покупки запрошених. credited — скільки бонусів справді нараховано (після оплати, без скасованих), commission — скільки буде */
	public function referralOrders($start = 0, $limit = 20) {
		$cid = (int)$this->customer->getId();

		return $this->db->query("SELECT o.order_id, o.order_status_id, o.firstname, o.lastname, o.date_added, o.total, (SELECT ot.value FROM " . DB_PREFIX . "order_total ot WHERE ot.order_id = o.order_id AND ot.code = 'sub_total' LIMIT 1) AS goods, o.commission, o.currency_code, o.currency_value, (SELECT SUM(t.amount) FROM " . DB_PREFIX . "customer_transaction t WHERE t.customer_id = '" . $cid . "' AND t.order_id = o.order_id) AS credited FROM `" . DB_PREFIX . "order` o WHERE o.affiliate_id = '" . $cid . "' AND o.order_status_id > '0' ORDER BY o.order_id DESC LIMIT " . (int)$start . "," . (int)$limit)->rows;
	}

	public function referralStats() {
		$cid = (int)$this->customer->getId();
		$row = $this->db->query("SELECT COUNT(DISTINCT IF(o.customer_id > 0, o.customer_id, o.email)) AS buyers, COUNT(*) AS orders FROM `" . DB_PREFIX . "order` o WHERE o.affiliate_id = '" . $cid . "' AND o.order_status_id > '0'")->row;
		$credited = $this->db->query("SELECT SUM(t.amount) AS total FROM " . DB_PREFIX . "customer_transaction t JOIN `" . DB_PREFIX . "order` o ON (o.order_id = t.order_id AND o.affiliate_id = '" . $cid . "') WHERE t.customer_id = '" . $cid . "'")->row;

		return array('buyers' => (int)$row['buyers'], 'orders' => (int)$row['orders'], 'commission' => (float)$credited['total']);
	}

	/* ---------- Баланс бонусів майстра (транзакції) ---------- */
	// знятий кешбек (замовлення запрошеного скасували) зменшує «Накопичено», а не йде у «Використано»: бонусами ніхто не платив
	public function transactionStats() {
		$cid = (int)$this->customer->getId();
		$back = "t.amount < 0 AND o.affiliate_id = '" . $cid . "' AND o.customer_id <> '" . $cid . "'";
		$row = $this->db->query("SELECT SUM(IF(t.amount > 0 OR (" . $back . "), t.amount, 0)) AS plus, SUM(IF(t.amount < 0 AND NOT IFNULL(" . $back . ", 0), -t.amount, 0)) AS minus, SUM(t.amount) AS balance FROM " . DB_PREFIX . "customer_transaction t LEFT JOIN `" . DB_PREFIX . "order` o ON (o.order_id = t.order_id) WHERE t.customer_id = '" . $cid . "'")->row;

		return array('plus' => (float)$row['plus'], 'minus' => (float)$row['minus'], 'balance' => (float)$row['balance']);
	}

	public function translit($s) {
		$map = array('а' => 'a', 'б' => 'b', 'в' => 'v', 'г' => 'h', 'ґ' => 'g', 'д' => 'd', 'е' => 'e', 'є' => 'ie', 'ж' => 'zh', 'з' => 'z', 'и' => 'y', 'і' => 'i', 'ї' => 'i', 'й' => 'i', 'к' => 'k', 'л' => 'l', 'м' => 'm', 'н' => 'n', 'о' => 'o', 'п' => 'p', 'р' => 'r', 'с' => 's', 'т' => 't', 'у' => 'u', 'ф' => 'f', 'х' => 'kh', 'ц' => 'ts', 'ч' => 'ch', 'ш' => 'sh', 'щ' => 'shch', 'ь' => '', 'ю' => 'iu', 'я' => 'ia', 'ы' => 'y', 'э' => 'e', 'ё' => 'e', 'ъ' => '');

		return strtr(utf8_strtolower(html_entity_decode($s, ENT_QUOTES, 'UTF-8')), $map);
	}
}
