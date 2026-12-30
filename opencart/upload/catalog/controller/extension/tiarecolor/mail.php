<?php
/**
 * Tiarecolor — листи вітрини в оформленні сайту.
 * Подія catalog/view/mail/*\/after: стандартний лист OpenCart (замовлення, зміна статусу, реєстрація, відновлення пароля…)
 * замінюється на HTML за шаблоном extension/tiarecolor/mail/<назва>.twig у фірмовому оформленні (system/library/tiarecolor/mail.php).
 * Листи без власного шаблону теж отримують оформлення: їхній текст переноситься в HTML як є.
 */
class ControllerExtensionTiarecolorMail extends Controller {
	// ці листи OpenCart надсилає як HTML (setHtml) — їх можна оформлювати й без модифікатора
	private $html_views = array('order_add', 'voucher');

	public function view(&$route, &$args, &$output) {
		require_once(DIR_SYSTEM . 'library/tiarecolor/mail.php');

		$name = basename($route);

		if (!in_array($name, $this->html_views) && !TiarecolorMail::active()) {
			return;   // модифікатори не оновлені: лист лишається текстовим, інакше покупець побачив би HTML-код
		}

		try {
			$this->load->model('extension/tiarecolor/theme');

			$brand = $this->brand();
			$data = (array)$args;
			$data['m'] = TiarecolorMail::styles();
			$data['brand'] = $brand;
			$data['tc_title'] = '';
			$data['tc_preheader'] = '';

			$method = 'data' . str_replace('_', '', ucwords($name, '_'));

			if (method_exists($this, $method)) {
				$data = array_merge($data, $this->$method($data));
			}

			if (is_file(DIR_TEMPLATE . 'tiarecolor/template/extension/tiarecolor/mail/' . $name . '.twig')) {
				$body = $this->load->view('extension/tiarecolor/mail/' . $name, $data);
			} elseif (stripos($output, '<html') !== false) {
				return;   // чужий повний HTML-лист — не чіпаємо
			} else {
				$body = TiarecolorMail::fromText($output);
			}

			$title = $data['tc_title'] !== '' ? $data['tc_title'] : $brand['name'];
			$output = TiarecolorMail::layout($brand, $title, $body, $data['tc_preheader'], $data['tc_title']);
		} catch (\Throwable $e) {
			$this->log->write('Tiarecolor: оформлення листа ' . $name . ' — ' . $e->getMessage());
		}
	}

	private function brand() {
		return $this->model_extension_tiarecolor_theme->mailBrand();
	}

	/* ---------- Дані для шаблонів ---------- */

	// замовлення: покупець, доставка, оплата, товари з фото, підсумки з кодами
	private function order($order_id, $admin = false) {
		$this->load->model('checkout/order');
		$this->load->model('catalog/product');
		$this->load->model('tool/image');
		$this->load->model('extension/tiarecolor/theme');

		$info = $this->model_checkout_order->getOrder($order_id);

		if (!$info) {
			return array();
		}

		$money = function ($value) use ($info) {
			return $this->currency->format($value, $info['currency_code'], $info['currency_value']);
		};

		$items = array();

		foreach ($this->model_checkout_order->getOrderProducts($order_id) as $row) {
			$product = $this->model_catalog_product->getProduct($row['product_id']);
			$image = $this->model_extension_tiarecolor_theme->orderImage($row['order_product_id'], $row['product_id'], $product ? $product['image'] : '');
			$image = $image !== '' ? $image : $this->model_extension_tiarecolor_theme->noPhoto();
			$options = array();

			foreach ($this->model_checkout_order->getOrderOptions($order_id, $row['order_product_id']) as $option) {
				if ($option['type'] != 'file') {
					$options[] = $option['name'] . ': ' . $option['value'];
				}
			}

			$items[] = array(
				'name'     => $row['name'],
				'brand'    => $product ? $product['manufacturer'] : '',
				'model'    => $row['model'],
				'options'  => implode(' · ', $options),
				'quantity' => (int)$row['quantity'],
				'price'    => $money($row['price'] + ($this->config->get('config_tax') ? $row['tax'] : 0)),
				'total'    => $money($row['total'] + ($this->config->get('config_tax') ? $row['tax'] * $row['quantity'] : 0)),
				'thumb'    => $this->model_tool_image->resize($image, 128, 128),
				'href'     => $product ? $this->url->link('product/product', 'product_id=' . $row['product_id']) : ''
			);
		}

		// getOrder() не повертає групу покупця, а від неї залежить поріг безкоштовної доставки
		$group = $this->db->query("SELECT customer_group_id FROM `" . DB_PREFIX . "order` WHERE order_id = '" . (int)$order_id . "'")->row;
		$group_id = $group ? (int)$group['customer_group_id'] : null;

		$totals = array();
		$rows = $this->model_checkout_order->getOrderTotals($order_id);
		$goods = 0;

		foreach ($rows as $row) {
			if ($row['code'] == 'sub_total') {
				$goods = (float)$row['value'];
			}
		}

		foreach ($rows as $row) {
			$value = (float)$row['value'];
			$title = $row['title'];
			$text = $value < 0 ? '−' . $money(-$value) : $money($value);

			if ($row['code'] == 'sub_total') {
				$title = 'Товари';
			} elseif ($row['code'] == 'shipping') {
				// спосіб уже є в картці «Доставка»; 0 грн — це «за тарифами перевізника» або «безкоштовно», як у кошику
				$title = 'Доставка';
				$text = $value > 0 ? $text : $this->model_extension_tiarecolor_theme->shippingText($goods, $group_id);
			}

			$totals[] = array(
				'code'  => $row['code'],
				'title' => $title,
				'text'  => $text,
				'minus' => $value < 0
			);
		}

		$address = array();

		foreach (array('shipping_city', 'shipping_address_1', 'shipping_address_2') as $key) {
			if (trim($info[$key]) !== '') {
				$address[] = $info[$key];
			}
		}

		$status = $this->db->query("SELECT name FROM " . DB_PREFIX . "order_status WHERE order_status_id = '" . (int)$info['order_status_id'] . "' AND language_id = '" . (int)$info['language_id'] . "'")->row;

		return array(
			'id'        => (int)$info['order_id'],
			'date'      => date('d.m.Y', strtotime($info['date_added'])),
			'name'      => trim($info['firstname'] . ' ' . $info['lastname']),
			'firstname' => $info['firstname'],
			'phone'     => $info['telephone'],
			'phone_href'=> 'tel:' . preg_replace('/[^\d+]/', '', $info['telephone']),
			'email'     => $info['email'],
			'shipping'  => $info['shipping_method'],
			'address'   => implode(', ', $address),
			'payment'   => $info['payment_method'],
			'pay'       => $admin ? '' : $this->payLink($order_id),
			'vouchers'  => $info['payment_code'] == 'tiarecolor_card' && $this->card()->onlyVouchers($order_id),
			'pay_wait'  => $admin && $info['payment_code'] == 'tiarecolor_card' && $this->payLink($order_id) !== '',
			'comment'   => nl2br(trim($info['comment']), false),   // у базі вже екрановано
			'status'    => $status ? $status['name'] : '',
			'customer_id' => (int)$info['customer_id'],
			'items'     => $items,
			'count'     => array_sum(array_column($items, 'quantity')),
			'totals'    => $totals,
			'admin'     => $admin ? rtrim(HTTP_SERVER, '/') . '/admin/index.php?route=sale/order/info&order_id=' . (int)$info['order_id'] : ''
		);
	}

	// онлайн-оплату ввімкнено, а замовлення ще не оплачене — у листі є кнопка «Оплатити»
	private function payLink($order_id) {
		return str_replace('&', '&amp;', $this->card()->payLink($order_id));
	}

	private function card() {
		$this->load->model('extension/payment/tiarecolor_card');

		return $this->model_extension_payment_tiarecolor_card;
	}

	private function dataOrderAdd($data) {
		$order = $this->order($data['order_id']);

		return array(
			'tc_order'     => $order,
			'tc_note'      => \TiarecolorMail::note(isset($data['comment']) ? $data['comment'] : '', $order ? $order['payment'] : ''),
			'tc_title'     => 'Замовлення №' . $data['order_id'] . ' прийнято',
			'tc_preheader' => 'Замовлення №' . $data['order_id'] . ' на ' . ($order ? html_entity_decode(strip_tags(end($order['totals'])['text']), ENT_QUOTES, 'UTF-8') : '') . ' — дякуємо! Ми зв’яжемося з вами для підтвердження.'
		);
	}

	private function dataOrderEdit($data) {
		$order = $this->order($data['order_id']);

		// лист іде ще до запису нового статусу, тож дивимося на назву: після оплати пишемо «Сплачено», а не «До сплати»
		$status = $this->db->query("SELECT order_status_id FROM " . DB_PREFIX . "order_status WHERE name = '" . $this->db->escape($data['order_status']) . "' AND language_id = '" . (int)$this->config->get('config_language_id') . "'")->row;
		$this->load->model('extension/tiarecolor/account');
		$kind = $status ? $this->model_extension_tiarecolor_account->statusKind($status['order_status_id']) : 'accepted';

		// номер накладної в коментарі — у листі буде кнопка відстеження (як у кабінеті)
		$ttn = preg_match('/\b(20\d{12}|59\d{12})\b/', isset($data['comment']) ? $data['comment'] : '', $match) ? $match[1] : '';

		return array(
			'tc_order'     => $order,
			'tc_track'     => $ttn !== '' ? 'https://novaposhta.ua/tracking/?cargo_number=' . $ttn : '',
			'tc_sum'       => $kind == 'accepted' ? 'До сплати' : ($kind == 'cancelled' ? 'Сума замовлення' : 'Сплачено'),
			'tc_note'      => \TiarecolorMail::note(isset($data['comment']) ? $data['comment'] : '', $order ? $order['payment'] : ''),
			'tc_title'     => 'Замовлення №' . $data['order_id'] . ': ' . $data['order_status'],
			'tc_preheader' => 'Новий статус замовлення №' . $data['order_id'] . ': ' . $data['order_status'] . '.'
		);
	}

	// код сертифіката приходить лише в готовому реченні text_redeem
	private function dataVoucher($data) {
		return array(
			'tc_code'      => preg_match('/<b>([^<]+)<\/b>/', isset($data['text_redeem']) ? $data['text_redeem'] : '', $match) ? $match[1] : '',
			'tc_title'     => $data['title'],
			'tc_preheader' => $data['text_greeting'] . '. ' . $data['text_from']
		);
	}

	private function dataOrderAlert($data) {
		$order = $this->order($data['order_id'], true);

		return array(
			'tc_order'     => $order,
			'tc_title'     => 'Нове замовлення №' . $data['order_id'],
			'tc_preheader' => ($order ? $order['name'] . ', ' . $order['phone'] . ' — ' . html_entity_decode(strip_tags(end($order['totals'])['text']), ENT_QUOTES, 'UTF-8') : '')
		);
	}

	private function dataRegister($data) {
		$loyalty = '';
		$m = $this->model_extension_tiarecolor_theme;
		$info = $m->get('info', array());

		if (!empty($info['loyalty'])) {
			$loyalty = $this->url->link('information/information', 'information_id=' . (int)$info['loyalty']);
		}

		$perks = array();

		if ($m->get('discount_status')) {
			$max = 0;

			foreach ((array)$m->get('discount_retail', array()) as $row) {
				$max = max($max, isset($row[1]) ? (float)$row[1] : 0);
			}

			if ($max > 0) {
				$perks[] = 'Накопичувальна знижка до ' . (float)$max . "\u{00A0}% — рівень зростає з кожним оплаченим замовленням і діє автоматично";
			}
		}

		if ($m->get('referral_for') == 'all') {
			$perks[] = 'Реферальна програма: ' . $m->pct($m->get('referral_commission')) . "\u{00A0}% від покупок друзів — бонусами tiare bonus";
		}

		$perks[] = 'Історія та статуси замовлень';
		$perks[] = 'Обране — товари, до яких хочеться повернутися';
		$perks[] = 'Для майстрів — ціни майстра після верифікації в кабінеті';

		return array(
			'tc_account'   => $this->url->link('account/account', '', true),
			'tc_loyalty'   => $loyalty,
			'tc_perks'     => $perks,
			'tc_title'     => 'Ласкаво просимо до ' . html_entity_decode($this->config->get('config_name'), ENT_QUOTES, 'UTF-8'),
			'tc_preheader' => 'Акаунт створено — у кабінеті вже доступні ваші замовлення та обране.'
		);
	}

	private function dataRegisterAlert($data) {
		return array(
			'tc_admin'     => HTTP_SERVER . 'admin/index.php?route=customer/customer&filter_email=' . urlencode(html_entity_decode($data['email'], ENT_QUOTES, 'UTF-8')),
			'tc_title'     => 'Новий покупець: ' . $data['firstname'] . ' ' . $data['lastname'],
			'tc_preheader' => $data['email'] . ', ' . $data['telephone']
		);
	}

	private function dataForgotten($data) {
		return array('tc_title' => 'Відновлення пароля', 'tc_preheader' => 'Посилання для нового пароля — діє одноразово.');
	}

	private function dataTransaction($data) {
		$minus = strpos(html_entity_decode(strip_tags($data['amount']), ENT_QUOTES, 'UTF-8'), '-') !== false;

		return array(
			'tc_minus'     => $minus,
			'tc_bonus'     => $this->url->link('account/transaction', '', true),
			'tc_title'     => $minus ? 'Tiare bonus: списання' : 'Tiare bonus: нарахування',
			'tc_preheader' => ($minus ? 'Списано ' : 'Нараховано ') . str_replace('-', '', strip_tags($data['amount'])) . ', баланс — ' . strip_tags($data['total']) . '.'
		);
	}
}
