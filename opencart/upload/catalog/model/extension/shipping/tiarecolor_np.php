<?php
/**
 * Tiarecolor — «Нова Пошта»: відділення, поштомат, кур'єр.
 *
 * Місто, відділення, поштомат і вулицю покупець обирає зі списків Нової Пошти (system/library/tiarecolor/np.php);
 * якщо довідник недоступний або вимкнений у налаштуваннях — вписує сам. Доставку оплачує отримувач за тарифами перевізника,
 * від суми «безкоштовна доставка» (налаштування теми, для майстрів — окрема) — магазин.
 * Дані для накладної зберігаються в таблиці oc_tiarecolor_delivery.
 */
class ModelExtensionShippingTiarecolorNp extends Model {
	private $api = null;

	public function getQuote($address) {
		$this->load->model('extension/tiarecolor/theme');

		$free = $this->model_extension_tiarecolor_theme->freeShipping();
		$text = $free && $this->cart->getSubTotal() >= $free ? 'безкоштовно' : 'за тарифами перевізника';

		$variants = array(
			'branch'  => 'Нова пошта до відділення',
			'locker'  => 'Нова пошта до поштомату',
			'courier' => 'Нова пошта кур\'єром'
		);

		$quote_data = array();

		foreach ($variants as $kind => $title) {
			if ($this->config->get('shipping_tiarecolor_np_' . $kind) === '0') {
				continue;
			}

			$quote_data[$kind] = array(
				'code'         => 'tiarecolor_np.' . $kind,
				'title'        => $title,
				'kind'         => $kind,
				'cost'         => 0.00,
				'tax_class_id' => 0,
				'text'         => $text
			);
		}

		if (!$quote_data) {
			return array();
		}

		return array(
			'code'       => 'tiarecolor_np',
			'title'      => 'Нова Пошта',
			'quote'      => $quote_data,
			'sort_order' => $this->config->get('shipping_tiarecolor_np_sort_order'),
			'error'      => false
		);
	}

	public function api() {
		if ($this->api === null) {
			require_once(DIR_SYSTEM . 'library/tiarecolor/np.php');
			$this->api = new TiarecolorNp($this->config, $this->log);
		}

		return $this->api;
	}

	/** Вибір зі списків Нової Пошти; вимикається в налаштуваннях розширення */
	public function lists() {
		return (string)$this->config->get('shipping_tiarecolor_np_lists') !== '0';
	}

	/* ---------- Перевірка адреси з форми ---------- */

	/**
	 * $form: city, city_ref (код населеного пункту), branch / locker / address і їхні коди branch_ref, locker_ref, street_ref.
	 * Відповідь: array(errors, city, address, delivery): тексти для замовлення й дані для накладної.
	 * delivery порожній, коли довідник недоступний, — тоді адреса лишається такою, як її вписав покупець.
	 */
	public function check($form, $kind) {
		$field = array('branch' => 'branch', 'locker' => 'locker', 'courier' => 'address');
		$name = $field[$kind];
		$out = array('errors' => array(), 'city' => $form['city'], 'address' => $form[$name], 'delivery' => array());

		if (!$this->lists()) {
			return $out;
		}

		$np = $this->api();
		$city = $np->city($form['city'], $form['city_ref']);

		if ($city === null) {
			return $out;
		}

		if ($city === false) {
			$out['errors']['city'] = $np->error;

			return $out;
		}

		$out['city'] = $this->plain($city['label']);
		$delivery = array('kind' => $kind, 'city_ref' => $city['ref'], 'settlement_ref' => $city['settlement'], 'point_ref' => '', 'street' => '', 'house' => '', 'flat' => '');

		if ($kind == 'courier') {
			if (!$city['courier']) {
				$out['errors']['city'] = 'Кур’єр Нової пошти сюди не їздить. Оберіть відділення або поштомат.';

				return $out;
			}

			// після вибору вулиці кома ставиться сама, і покупець нерідко додає ще одну
			$text = preg_replace('/\s*,(?:\s*,)+\s*/u', ', ', html_entity_decode($form['address'], ENT_QUOTES, 'UTF-8'));

			// число в назві вулиці («вул. 8 Березня») — ще не номер будинку
			if (!preg_match('/\d|б\/н|без номера/iu', preg_replace('/^\s*(\p{L}+\.?\s+)?\d+[\p{L}\'’\-]*\s+\p{L}+/u', '', $text))) {
				$out['errors']['address'] = 'Додайте номер будинку.';

				return $out;
			}

			$out['address'] = $this->plain(trim($text, " ,\t"));
			$delivery = array_merge($delivery, TiarecolorNp::parseAddress($text));
		} else {
			$point = $np->point($city, $kind, $form[$name], $form[$name . '_ref']);

			if ($point === null) {
				return $out;
			}

			$limit = $point ? $this->limit($point) : '';

			if (!$point || $limit !== '') {
				$out['errors'][$name] = $point ? $limit : $np->error;

				return $out;
			}

			$out['address'] = $this->plain($point['title']);
			$delivery['point_ref'] = $point['ref'];
		}

		$out['delivery'] = $delivery;

		return $out;
	}

	// у базі OpenCart тексти зберігаються з &quot; замість лапок, адреса — до 128 символів
	private function plain($text) {
		return htmlspecialchars(utf8_substr($text, 0, 120), ENT_COMPAT, 'UTF-8');
	}

	/** Чому цю посилку тут не приймуть: заважка для відділення або задорога для поштомата; '' — усе гаразд */
	public function limit($point) {
		$kg = $this->weight();   // разом з упаковкою, як буде в накладній

		if ($point['max'] > 0 && $kg > $point['max']) {
			return ($point['locker'] ? 'Поштомат приймає' : 'Тут приймають') . ' посилки до ' . $point['max'] . ' кг, а ваше замовлення важить близько ' . ceil($kg) . ' кг. ' . ($point['locker'] ? 'Оберіть відділення.' : 'Оберіть інше відділення.');
		}

		if ($point['locker'] && (float)$this->cart->getSubTotal() > TiarecolorNp::LOCKER_COST) {
			return 'Поштомат видає посилки вартістю до ' . number_format(TiarecolorNp::LOCKER_COST, 0, '', "\xc2\xa0") . "\xc2\xa0грн. Оберіть відділення.";
		}

		return '';
	}

	public function saveDelivery($order_id, $delivery) {
		require_once(DIR_SYSTEM . 'library/tiarecolor/tables.php');
		TiarecolorTables::orders($this->db);

		$this->db->query("DELETE FROM `" . DB_PREFIX . "tiarecolor_delivery` WHERE order_id = '" . (int)$order_id . "' AND doc_ref = ''");

		if (!$delivery) {
			return;
		}

		$set = array();

		foreach (array('kind', 'city_ref', 'settlement_ref', 'point_ref', 'street', 'house', 'flat') as $key) {
			$set[] = $key . " = '" . $this->db->escape($delivery[$key]) . "'";
		}

		// для якої саме адреси ці коди: якщо менеджер потім змінить адресу в замовленні, вони не діятимуть
		$order = $this->db->query("SELECT shipping_city, shipping_address_1 FROM `" . DB_PREFIX . "order` WHERE order_id = '" . (int)$order_id . "'")->row;
		$set[] = "label = '" . $this->db->escape($order ? utf8_substr($order['shipping_city'] . '|' . $order['shipping_address_1'], 0, 255) : '') . "'";

		$this->db->query("INSERT IGNORE INTO `" . DB_PREFIX . "tiarecolor_delivery` SET order_id = '" . (int)$order_id . "', weight = '" . (float)$this->weight() . "', " . implode(', ', $set) . ", date_modified = NOW()");
	}

	/* ---------- Вага й вартість ---------- */

	/** Вага кошика, кг: з карток товарів, а де її не вписано — за об'ємом у назві («…, 350 мл»); $box — разом з упаковкою */
	public function weight($box = true) {
		$total = 0;

		foreach ($this->cart->getProducts() as $product) {
			if (!$product['shipping']) {
				continue;
			}

			$kg = (float)$this->weight->convert($product['weight'], $product['weight_class_id'], $this->config->get('config_weight_class_id'));   // уже на всю кількість
			$total += $kg > 0 ? $kg : $this->guess($product['name']) * $product['quantity'];
		}

		return $box ? round(max(0.3, $total * 1.1), 2) : round($total, 2);
	}

	private function guess($name) {
		$name = html_entity_decode($name, ENT_QUOTES, 'UTF-8');

		if (preg_match('/(\d+(?:[.,]\d+)?)\s*(мл|ml|г|гр|g|л|l|кг|kg)(?!\p{L})/iu', $name, $m)) {
			$value = (float)str_replace(',', '.', $m[1]);

			return in_array(mb_strtolower($m[2]), array('л', 'l', 'кг', 'kg')) ? $value : $value / 1000;
		}

		return 0.3;
	}

	/** Рядок під полями адреси: «Доставка ≈ 85 грн…»; '' — порахувати не можна (у налаштуваннях немає міста відправлення) */
	public function priceText($city_ref, $kind) {
		$this->load->model('extension/tiarecolor/theme');

		$goods = (float)$this->cart->getSubTotal();
		$free = $this->model_extension_tiarecolor_theme->freeShipping();

		if ($free && $goods >= $free) {
			return '';
		}

		// перевізник рахує за більшою вагою: фактичною або об'ємною (довжина × ширина × висота / 4000)
		$size = 1;

		foreach (array('length' => 30, 'width' => 20, 'height' => 10) as $side => $default) {
			$size *= (float)$this->config->get('shipping_tiarecolor_np_' . $side) ?: $default;
		}

		$price = $goods > 0 ? $this->api()->price((string)$this->config->get('shipping_tiarecolor_np_sender_city'), $city_ref, $kind, max($this->weight(), $size / 4000), $goods) : null;

		return $price ? 'Доставка ≈ ' . number_format(ceil($price), 0, '', "\xc2\xa0") . "\xc2\xa0грн, оплачується перевізнику при отриманні" : '';
	}

	/** Чи можна порахувати вартість доставки */
	public function priced() {
		return $this->lists() && $this->config->get('shipping_tiarecolor_np_sender_city');
	}
}
