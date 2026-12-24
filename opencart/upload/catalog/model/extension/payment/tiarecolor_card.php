<?php
/* Tiarecolor — «Оплата карткою онлайн» за посиланням від менеджера (поки немає модуля еквайрингу). */
class ModelExtensionPaymentTiarecolorCard extends Model {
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
}
