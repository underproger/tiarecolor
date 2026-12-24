<?php
/**
 * Tiarecolor — покупці й майстри (викликається з extension/module/tiarecolor, діють його права доступу):
 *   referrals   — зведення реферальної програми: учасник, скільки запросив, нараховано, використано, залишок; деталі й CSV;
 *   subscribers — підписники розсилки з форми в підвалі, CSV;
 *   document    — перегляд документа майстра (фото / PDF) у браузері, без завантаження.
 */
class ControllerExtensionTiarecolorPeople extends Controller {
	private function link($route, $args = '') {
		return $this->url->link($route, 'user_token=' . $this->session->data['user_token'] . ($args ? '&' . $args : ''), true);
	}

	private function sum($value) {
		return number_format((float)$value, abs($value - round($value)) > 0.004 ? 2 : 0, '.', "\xc2\xa0");
	}

	/* ====================================================================== Реферали */
	public function referrals() {
		$this->document->setTitle('Реферальна програма');

		$customer_id = isset($this->request->get['customer_id']) ? (int)$this->request->get['customer_id'] : 0;

		if ($customer_id) {
			$this->referral($customer_id);

			return;
		}

		$search = isset($this->request->get['q']) ? trim((string)$this->request->get['q']) : '';
		$page = isset($this->request->get['page']) ? max(1, (int)$this->request->get['page']) : 1;
		$limit = 30;
		$rows = $this->referralRows($search);

		if (isset($this->request->get['csv'])) {
			$out = array(array('ID', 'Учасник', 'E-mail', 'Телефон', 'Група', 'Відсоток', 'Код посилання', 'Запрошених покупців', 'Замовлень', 'Сума замовлень', 'Нараховано', 'Використано', 'Залишок'));

			foreach ($rows as $row) {
				$out[] = array($row['customer_id'], $row['name'], $row['email'], $row['telephone'], $row['customer_group'], (float)$row['commission'], $row['tracking'], $row['buyers'], $row['orders'], round($row['total'], 2), round($row['plus'], 2), round($row['minus'], 2), round($row['balance'], 2));
			}

			$this->csv('referaly-' . date('Y-m-d'), $out);

			return;
		}

		$totals = array('buyers' => 0, 'orders' => 0, 'total' => 0, 'plus' => 0, 'minus' => 0, 'balance' => 0);

		foreach ($rows as $row) {
			foreach ($totals as $key => $value) {
				$totals[$key] += $row[$key];
			}
		}

		$data = array('rows' => array(), 'q' => $search);

		foreach (array_slice($rows, ($page - 1) * $limit, $limit) as $row) {
			foreach (array('total', 'plus', 'minus', 'balance') as $key) {
				$row[$key] = $this->sum($row[$key]);
			}

			$row['commission'] = rtrim(rtrim(number_format((float)$row['commission'], 2, '.', ''), '0'), '.');
			$row['href'] = $this->link('extension/module/tiarecolor/referrals', 'customer_id=' . $row['customer_id']);
			$row['edit'] = $this->link('customer/customer/edit', 'customer_id=' . $row['customer_id']);
			$data['rows'][] = $row;
		}

		$data['totals'] = array('members' => count($rows), 'buyers' => $totals['buyers'], 'orders' => $totals['orders'], 'total' => $this->sum($totals['total']), 'plus' => $this->sum($totals['plus']), 'minus' => $this->sum($totals['minus']), 'balance' => $this->sum($totals['balance']));

		$pagination = new Pagination();
		$pagination->total = count($rows);
		$pagination->page = $page;
		$pagination->limit = $limit;
		$pagination->url = $this->link('extension/module/tiarecolor/referrals', ($search !== '' ? 'q=' . urlencode(html_entity_decode($search, ENT_QUOTES, 'UTF-8')) . '&' : '') . 'page={page}');
		$data['pagination'] = $pagination->render();

		$data['action'] = $this->link('extension/module/tiarecolor/referrals');
		$data['csv'] = $this->link('extension/module/tiarecolor/referrals', 'csv=1' . ($search !== '' ? '&q=' . urlencode(html_entity_decode($search, ENT_QUOTES, 'UTF-8')) : ''));
		$data['settings'] = $this->link('extension/module/tiarecolor', 'tab=tab-masters');

		$this->page('tiarecolor_referrals', $data, array(array('Реферальна програма', 'extension/module/tiarecolor/referrals')));
	}

	/*
	 * Учасники: усі, хто має реферальний код, і всі з рухом бонусів.
	 * Використано — списання за власні замовлення учасника; решта рухів (кешбек, його скасування, ручні) — нараховано.
	 */
	private function referralRows($search) {
		$where = '';

		if ($search !== '') {
			$like = "'%" . $this->db->escape($search) . "%'";
			$where = " AND (CONCAT(c.firstname, ' ', c.lastname) LIKE " . $like . " OR c.email LIKE " . $like . " OR c.telephone LIKE " . $like . " OR ca.tracking LIKE " . $like . ")";
		}

		$rows = $this->db->query("SELECT c.customer_id, CONCAT(c.firstname, ' ', c.lastname) AS name, c.email, c.telephone, cgd.name AS customer_group, ca.tracking, ca.commission,
			COALESCE(o.buyers, 0) AS buyers, COALESCE(o.orders, 0) AS orders, COALESCE(o.total, 0) AS total, COALESCE(t.balance, 0) AS balance, COALESCE(t.used, 0) AS minus
			FROM " . DB_PREFIX . "customer c
			LEFT JOIN " . DB_PREFIX . "customer_affiliate ca ON (ca.customer_id = c.customer_id)
			LEFT JOIN " . DB_PREFIX . "customer_group_description cgd ON (cgd.customer_group_id = c.customer_group_id AND cgd.language_id = '" . (int)$this->config->get('config_language_id') . "')
			LEFT JOIN (SELECT affiliate_id, COUNT(*) AS orders, COUNT(DISTINCT IF(customer_id > 0, customer_id, email)) AS buyers, SUM(total) AS total FROM `" . DB_PREFIX . "order` WHERE affiliate_id > '0' AND order_status_id > '0' GROUP BY affiliate_id) o ON (o.affiliate_id = c.customer_id)
			LEFT JOIN (SELECT ct.customer_id, SUM(ct.amount) AS balance, SUM(IF(ct.amount < 0 AND own.order_id IS NOT NULL, -ct.amount, 0)) AS used FROM " . DB_PREFIX . "customer_transaction ct LEFT JOIN `" . DB_PREFIX . "order` own ON (own.order_id = ct.order_id AND own.customer_id = ct.customer_id) GROUP BY ct.customer_id) t ON (t.customer_id = c.customer_id)
			WHERE (ca.tracking IS NOT NULL OR t.customer_id IS NOT NULL)" . $where . "
			ORDER BY balance DESC, orders DESC, c.customer_id DESC")->rows;

		foreach ($rows as &$row) {
			$row['plus'] = (float)$row['balance'] + (float)$row['minus'];
		}

		return $rows;
	}

	/* Один учасник: замовлення за його посиланням і всі рухи бонусів */
	private function referral($customer_id) {
		$found = array_values(array_filter($this->referralRows(''), function ($row) use ($customer_id) {
			return (int)$row['customer_id'] == $customer_id;
		}));

		if (!$found) {
			$this->response->redirect($this->link('extension/module/tiarecolor/referrals'));

			return;
		}

		$member = $found[0];
		$language_id = (int)$this->config->get('config_language_id');
		$catalog = $this->request->server['HTTPS'] ? HTTPS_CATALOG : HTTP_CATALOG;

		foreach (array('total', 'plus', 'minus', 'balance') as $key) {
			$member[$key] = $this->sum($member[$key]);
		}

		$member['commission'] = rtrim(rtrim(number_format((float)$member['commission'], 2, '.', ''), '0'), '.');
		$member['link'] = $member['tracking'] ? $catalog . '?tracking=' . $member['tracking'] : '';
		$member['edit'] = $this->link('customer/customer/edit', 'customer_id=' . $customer_id);

		$data = array('member' => $member, 'orders' => array(), 'moves' => array());

		foreach ($this->db->query("SELECT o.order_id, o.firstname, o.lastname, o.total, o.commission, o.date_added, os.name AS status, (SELECT SUM(amount) FROM " . DB_PREFIX . "customer_transaction t WHERE t.order_id = o.order_id AND t.customer_id = o.affiliate_id) AS paid FROM `" . DB_PREFIX . "order` o LEFT JOIN " . DB_PREFIX . "order_status os ON (os.order_status_id = o.order_status_id AND os.language_id = '" . $language_id . "') WHERE o.affiliate_id = '" . $customer_id . "' AND o.order_status_id > '0' ORDER BY o.order_id DESC LIMIT 200")->rows as $row) {
			$data['orders'][] = array(
				'order_id' => $row['order_id'],
				'href'     => $this->link('sale/order/info', 'order_id=' . $row['order_id']),
				'buyer'    => trim($row['firstname'] . ' ' . $row['lastname']),
				'total'    => $this->sum($row['total']),
				'bonus'    => $this->sum($row['paid'] !== null ? $row['paid'] : 0),
				'wait'     => $row['paid'] === null || abs((float)$row['paid']) < 0.005 ? $this->sum($row['commission']) : '',
				'status'   => $row['status'],
				'date'     => date('d.m.Y', strtotime($row['date_added']))
			);
		}

		foreach ($this->db->query("SELECT * FROM " . DB_PREFIX . "customer_transaction WHERE customer_id = '" . $customer_id . "' ORDER BY date_added DESC, customer_transaction_id DESC LIMIT 200")->rows as $row) {
			$data['moves'][] = array('date' => date('d.m.Y', strtotime($row['date_added'])), 'text' => $row['description'], 'plus' => $row['amount'] >= 0, 'amount' => ($row['amount'] >= 0 ? '+' : '−') . $this->sum(abs($row['amount'])), 'order' => (int)$row['order_id'] ? $this->link('sale/order/info', 'order_id=' . $row['order_id']) : '', 'order_id' => (int)$row['order_id']);
		}

		$data['back'] = $this->link('extension/module/tiarecolor/referrals');

		$this->page('tiarecolor_referral', $data, array(array('Реферальна програма', 'extension/module/tiarecolor/referrals'), array($member['name'], 'extension/module/tiarecolor/referrals')));
	}

	/* ====================================================================== Підписники розсилки */
	public function subscribers() {
		$this->document->setTitle('Підписники розсилки');
		$this->load->model('extension/module/tiarecolor');
		$this->model_extension_module_tiarecolor->subscriberTable();

		if ($this->request->server['REQUEST_METHOD'] == 'POST' && isset($this->request->post['subscriber_id'])) {
			if ($this->user->hasPermission('modify', 'extension/module/tiarecolor')) {
				$this->db->query("DELETE FROM `" . DB_PREFIX . "tiarecolor_subscriber` WHERE subscriber_id = '" . (int)$this->request->post['subscriber_id'] . "'");
				$this->session->data['success'] = 'Адресу видалено зі списку.';
			}

			$this->response->redirect($this->link('extension/module/tiarecolor/subscribers'));

			return;
		}

		$from = "FROM `" . DB_PREFIX . "tiarecolor_subscriber` s LEFT JOIN " . DB_PREFIX . "customer c ON (LCASE(c.email) = s.email)";

		if (isset($this->request->get['csv'])) {
			$out = array(array('E-mail', 'Дата підписки', 'Покупець'));

			foreach ($this->db->query("SELECT s.email, s.date_added, CONCAT(COALESCE(c.firstname, ''), ' ', COALESCE(c.lastname, '')) AS name " . $from . " WHERE s.status = '1' ORDER BY s.date_added DESC")->rows as $row) {
				$out[] = array($row['email'], date('d.m.Y H:i', strtotime($row['date_added'])), trim($row['name']));
			}

			$this->csv('pidpysnyky-' . date('Y-m-d'), $out);

			return;
		}

		$page = isset($this->request->get['page']) ? max(1, (int)$this->request->get['page']) : 1;
		$total = (int)$this->db->query("SELECT COUNT(*) AS n FROM `" . DB_PREFIX . "tiarecolor_subscriber` WHERE status = '1'")->row['n'];
		$data = array('rows' => array(), 'total' => $total);

		foreach ($this->db->query("SELECT s.*, c.customer_id, CONCAT(COALESCE(c.firstname, ''), ' ', COALESCE(c.lastname, '')) AS name " . $from . " WHERE s.status = '1' ORDER BY s.date_added DESC LIMIT " . (($page - 1) * 50) . ",50")->rows as $row) {
			$data['rows'][] = array('subscriber_id' => $row['subscriber_id'], 'email' => $row['email'], 'date' => date('d.m.Y H:i', strtotime($row['date_added'])), 'name' => trim($row['name']), 'edit' => $row['customer_id'] ? $this->link('customer/customer/edit', 'customer_id=' . $row['customer_id']) : '');
		}

		$pagination = new Pagination();
		$pagination->total = $total;
		$pagination->page = $page;
		$pagination->limit = 50;
		$pagination->url = $this->link('extension/module/tiarecolor/subscribers', 'page={page}');
		$data['pagination'] = $pagination->render();
		$data['csv'] = $this->link('extension/module/tiarecolor/subscribers', 'csv=1');
		$data['action'] = $this->link('extension/module/tiarecolor/subscribers');
		$data['mail'] = $this->link('marketing/contact');
		$data['success'] = '';

		if (isset($this->session->data['success'])) {
			$data['success'] = $this->session->data['success'];
			unset($this->session->data['success']);
		}

		$this->page('tiarecolor_subscribers', $data, array(array('Підписники розсилки', 'extension/module/tiarecolor/subscribers')));
	}

	/* ====================================================================== Документ майстра: перегляд у браузері */
	public function document() {
		$code = isset($this->request->get['code']) ? (string)$this->request->get['code'] : '';
		$types = array('jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'pdf' => 'application/pdf');
		$row = $code !== '' ? $this->db->query("SELECT name, filename FROM " . DB_PREFIX . "upload WHERE code = '" . $this->db->escape($code) . "'")->row : array();

		// лише файли із заявок майстрів
		$known = $row && $this->db->query("SELECT customer_id FROM " . DB_PREFIX . "tiarecolor_verify WHERE data LIKE '%" . $this->db->escape(addcslashes($code, '%_\\')) . "%' LIMIT 1")->num_rows;
		$name = $row ? html_entity_decode($row['name'], ENT_QUOTES, 'UTF-8') : '';
		$ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
		$file = $row ? DIR_UPLOAD . basename($row['filename']) : '';

		if (!$known || !isset($types[$ext]) || !is_file($file)) {
			$this->response->addHeader($this->request->server['SERVER_PROTOCOL'] . ' 404 Not Found');
			$this->response->setOutput('Файл не знайдено.');

			return;
		}

		$this->response->addHeader('Content-Type: ' . $types[$ext]);
		$this->response->addHeader('Content-Disposition: inline; filename="document.' . $ext . '"; filename*=UTF-8\'\'' . rawurlencode($name));
		$this->response->addHeader('X-Content-Type-Options: nosniff');
		$this->response->addHeader('X-Robots-Tag: noindex, nofollow');
		$this->response->addHeader('Cache-Control: private, max-age=600');
		$this->response->setOutput(file_get_contents($file));
	}

	/* ====================================================================== */
	private function csv($name, $rows) {
		$handle = fopen('php://temp', 'w+');
		fwrite($handle, "\xEF\xBB\xBF");   // щоб Excel одразу читав кирилицю

		foreach ($rows as $row) {
			// текст, що починається зі знака формули, Excel не повинен виконувати
			fputcsv($handle, array_map(function ($value) {
				$value = html_entity_decode((string)$value, ENT_QUOTES, 'UTF-8');

				return preg_match('/^[=+\-@\t]/', $value) && !is_numeric($value) ? "'" . $value : $value;
			}, $row), ';', '"', '');
		}

		rewind($handle);
		$this->response->addHeader('Content-Type: text/csv; charset=utf-8');
		$this->response->addHeader('Content-Disposition: attachment; filename="' . $name . '.csv"');
		$this->response->setOutput(stream_get_contents($handle));
		fclose($handle);
	}

	private function page($template, $data, $crumbs) {
		$data['breadcrumbs'] = array(array('text' => 'Головна', 'href' => $this->link('common/dashboard')));

		foreach ($crumbs as $crumb) {
			$data['breadcrumbs'][] = array('text' => $crumb[0], 'href' => $this->link($crumb[1]));
		}

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('extension/module/' . $template, $data));
	}
}
