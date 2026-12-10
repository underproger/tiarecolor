<?php
/**
 * Tiarecolor — дані кабінету покупця й майстра: меню, статистика, замовлення, адреси, реферальна програма, верифікація.
 * Майстер — покупець у групі master_group_id (налаштування теми). Реферальна програма — стандартна партнерська програма
 * OpenCart (oc_customer_affiliate, комісія в замовленні), бонуси майстра — баланс транзакцій (списується в кошику як «кредит магазину»),
 * beauty coins покупця — бонусні бали OpenCart.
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

	/* ---------- Заявка на верифікацію (у custom_field покупця, ключ tc_verify) ---------- */
	public function verification() {
		$info = $this->info();
		$fields = $info && $info['custom_field'] ? json_decode($info['custom_field'], true) : array();

		return is_array($fields) && !empty($fields['tc_verify']) ? $fields['tc_verify'] : array();
	}

	public function saveVerification($data) {
		$info = $this->info();
		$fields = $info && $info['custom_field'] ? json_decode($info['custom_field'], true) : array();

		if (!is_array($fields)) {
			$fields = array();
		}

		$fields['tc_verify'] = $data;

		$this->db->query("UPDATE " . DB_PREFIX . "customer SET custom_field = '" . $this->db->escape(json_encode($fields, JSON_UNESCAPED_UNICODE)) . "' WHERE customer_id = '" . (int)$this->customer->getId() . "'");

		$this->customer_info = null;
	}

	/* ---------- Меню кабінету ---------- */
	public function nav() {
		$links = $this->theme()->links();
		$info = $this->theme()->get('info');
		$info_link = function ($key) use ($info) {
			return isset($info[$key]) ? $this->url->link('information/information', 'information_id=' . (int)$info[$key]) : '';
		};

		if ($this->isMaster()) {
			$items = array(
				array('Огляд майстра', $links['account'], array('account/account')),
				array('Замовлення за спец-цінами', $links['order'], array('account/order', 'account/order/info')),
				array('Обране', $links['wishlist'], array('account/wishlist')),
				array('Реферали', $this->url->link('extension/tiarecolor/account/referrals', '', true), array('extension/tiarecolor/account/referrals')),
				array('Бонуси', $this->url->link('account/transaction', '', true), array('account/transaction')),
				array('Статус і верифікація', $this->url->link('extension/tiarecolor/account/verify', '', true), array('extension/tiarecolor/account/verify')),
				array('Особисті дані', $this->url->link('account/edit', '', true), array('account/edit', 'account/password')),
				array('Адреси доставки', $this->url->link('account/address', '', true), array('account/address'))
			);
		} else {
			$items = array(
				array('Огляд', $links['account'], array('account/account')),
				array('Мої замовлення', $links['order'], array('account/order', 'account/order/info')),
				array('Обране', $links['wishlist'], array('account/wishlist')),
				array('Особисті дані', $this->url->link('account/edit', '', true), array('account/edit', 'account/password')),
				array('Адреси доставки', $this->url->link('account/address', '', true), array('account/address')),
				array('Beauty coins', $links['reward'], array('account/reward')),
				array('Програма лояльності', $info_link('loyalty'), array()),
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
	// клас мітки статусу в макеті: accepted / paid / delivered / cancelled
	public function statusKind($order_status_id) {
		$id = (int)$order_status_id;
		$complete = array_map('intval', (array)$this->config->get('config_complete_status'));
		$processing = array_map('intval', (array)$this->config->get('config_processing_status'));

		if (in_array($id, $complete)) {
			return 'delivered';
		}

		if (in_array($id, array(7, 8, 9, 10, 11, 12, 13, 14, 16))) {
			return 'cancelled';
		}

		if (in_array($id, $processing) && $id != (int)$this->config->get('config_order_status_id')) {
			return 'paid';
		}

		return 'accepted';
	}

	public function orderStats() {
		$cid = (int)$this->customer->getId();
		$complete = array_map('intval', array_merge((array)$this->config->get('config_complete_status'), (array)$this->config->get('config_processing_status')));
		$complete = $complete ? implode(',', $complete) : '0';

		$paid = $this->db->query("SELECT SUM(total) AS total FROM `" . DB_PREFIX . "order` WHERE customer_id = '" . $cid . "' AND order_status_id IN (" . $complete . ") AND order_status_id <> '" . (int)$this->config->get('config_order_status_id') . "'");
		$count = $this->db->query("SELECT COUNT(*) AS total FROM `" . DB_PREFIX . "order` WHERE customer_id = '" . $cid . "' AND order_status_id > '0'");

		return array('paid' => (float)$paid->row['total'], 'count' => (int)$count->row['total']);
	}

	public function orders($start, $limit) {
		$cid = (int)$this->customer->getId();
		$query = $this->db->query("SELECT o.order_id, o.order_status_id, os.name AS status, o.date_added, o.total, o.currency_code, o.currency_value FROM `" . DB_PREFIX . "order` o LEFT JOIN " . DB_PREFIX . "order_status os ON (o.order_status_id = os.order_status_id AND os.language_id = '" . (int)$this->config->get('config_language_id') . "') WHERE o.customer_id = '" . $cid . "' AND o.order_status_id > '0' AND o.store_id = '" . (int)$this->config->get('config_store_id') . "' ORDER BY o.order_id DESC LIMIT " . (int)$start . "," . (int)$limit);

		$rows = array();

		foreach ($query->rows as $order) {
			$rows[] = $this->orderRow($order);
		}

		return $rows;
	}

	public function orderRow($order) {
		$this->load->model('tool/image');

		$products = $this->db->query("SELECT op.product_id, op.quantity, op.price, op.total, p.image, p.price AS base_price FROM " . DB_PREFIX . "order_product op LEFT JOIN " . DB_PREFIX . "product p ON (op.product_id = p.product_id) WHERE op.order_id = '" . (int)$order['order_id'] . "'")->rows;

		$thumbs = array();
		$retail = 0;
		$paid = 0;

		foreach ($products as $i => $product) {
			if ($i < 3) {
				$thumbs[] = $product['image'] && is_file(DIR_IMAGE . $product['image']) ? $this->model_tool_image->resize($product['image'], 100, 100) : '';
			}

			$retail += max((float)$product['base_price'], (float)$product['price']) * (int)$product['quantity'];
			$paid += (float)$product['total'];
		}

		$money = function ($value) use ($order) {
			return $this->currency->format($value, $order['currency_code'], $order['currency_value']);
		};

		return array(
			'order_id' => $order['order_id'],
			'date'     => date('d.m.y', strtotime($order['date_added'])),
			'thumbs'   => $thumbs,
			'more'     => max(0, count($products) - 3),
			'total'    => $money($order['total']),
			'retail'   => $money($retail),
			'saving'   => $retail - $paid > 0.009 ? '−' . $money($retail - $paid) : '',
			'status'   => $order['status'],
			'kind'     => $this->statusKind($order['order_status_id']),
			'href'     => $this->url->link('account/order/info', 'order_id=' . $order['order_id'], true)
		);
	}

	/* Майстер: скільки замовлень і скільки зекономлено відносно роздрібу */
	public function masterStats() {
		$row = $this->db->query("SELECT COUNT(DISTINCT o.order_id) AS cnt, SUM(GREATEST(IFNULL(p.price, op.price) - op.price, 0) * op.quantity) AS saving FROM `" . DB_PREFIX . "order` o JOIN " . DB_PREFIX . "order_product op ON (op.order_id = o.order_id) LEFT JOIN " . DB_PREFIX . "product p ON (p.product_id = op.product_id) WHERE o.customer_id = '" . (int)$this->customer->getId() . "' AND o.order_status_id > '0'")->row;

		return array('count' => (int)$row['cnt'], 'saving' => (float)$row['saving']);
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

	public function referralOrders($limit = 50) {
		$cid = (int)$this->customer->getId();

		return $this->db->query("SELECT o.order_id, o.firstname, o.lastname, o.date_added, o.total, o.commission, o.currency_code, o.currency_value FROM `" . DB_PREFIX . "order` o WHERE o.affiliate_id = '" . $cid . "' AND o.order_status_id > '0' ORDER BY o.order_id DESC LIMIT " . (int)$limit)->rows;
	}

	public function referralStats() {
		$cid = (int)$this->customer->getId();
		$row = $this->db->query("SELECT COUNT(DISTINCT IF(o.customer_id > 0, o.customer_id, o.email)) AS buyers, COUNT(*) AS orders, SUM(o.commission) AS commission FROM `" . DB_PREFIX . "order` o WHERE o.affiliate_id = '" . $cid . "' AND o.order_status_id > '0'")->row;

		return array('buyers' => (int)$row['buyers'], 'orders' => (int)$row['orders'], 'commission' => (float)$row['commission']);
	}

	/* ---------- Баланс бонусів майстра (транзакції) ---------- */
	public function transactionStats() {
		$cid = (int)$this->customer->getId();
		$row = $this->db->query("SELECT SUM(IF(amount > 0, amount, 0)) AS plus, SUM(IF(amount < 0, -amount, 0)) AS minus, SUM(amount) AS balance FROM " . DB_PREFIX . "customer_transaction WHERE customer_id = '" . $cid . "'")->row;

		return array('plus' => (float)$row['plus'], 'minus' => (float)$row['minus'], 'balance' => (float)$row['balance']);
	}

	public function rewardStats() {
		$cid = (int)$this->customer->getId();
		$row = $this->db->query("SELECT SUM(IF(points > 0, points, 0)) AS plus, SUM(IF(points < 0, -points, 0)) AS minus, SUM(points) AS balance FROM " . DB_PREFIX . "customer_reward WHERE customer_id = '" . $cid . "'")->row;

		return array('plus' => (int)$row['plus'], 'minus' => (int)$row['minus'], 'balance' => (int)$row['balance']);
	}

	public function translit($s) {
		$map = array('а' => 'a', 'б' => 'b', 'в' => 'v', 'г' => 'h', 'ґ' => 'g', 'д' => 'd', 'е' => 'e', 'є' => 'ie', 'ж' => 'zh', 'з' => 'z', 'и' => 'y', 'і' => 'i', 'ї' => 'i', 'й' => 'i', 'к' => 'k', 'л' => 'l', 'м' => 'm', 'н' => 'n', 'о' => 'o', 'п' => 'p', 'р' => 'r', 'с' => 's', 'т' => 't', 'у' => 'u', 'ф' => 'f', 'х' => 'kh', 'ц' => 'ts', 'ч' => 'ch', 'ш' => 'sh', 'щ' => 'shch', 'ь' => '', 'ю' => 'iu', 'я' => 'ia', 'ы' => 'y', 'э' => 'e', 'ё' => 'e', 'ъ' => '');

		return strtr(utf8_strtolower(html_entity_decode($s, ENT_QUOTES, 'UTF-8')), $map);
	}
}
