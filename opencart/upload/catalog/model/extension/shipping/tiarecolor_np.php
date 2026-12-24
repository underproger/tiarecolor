<?php
/**
 * Tiarecolor — «Нова Пошта» без API: відділення, поштомат, кур'єр.
 * Місто й відділення покупець вписує вручну на сторінці оформлення. Доставку оплачує отримувач за тарифами перевізника,
 * від суми «безкоштовна доставка» (налаштування теми, для майстрів — окрема) — безкоштовно. Після покупки модуля Нової Пошти з API це розширення вимикається.
 */
class ModelExtensionShippingTiarecolorNp extends Model {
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
}
