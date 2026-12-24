<?php
/**
 * Tiarecolor — «Оплата карткою онлайн», поки немає модуля еквайрингу (LiqPay, Mono Pay): замовлення приймається,
 * а посилання для оплати надсилає менеджер. Після підключення платіжного модуля це розширення вимикається (Розширення → Оплата).
 */
class ControllerExtensionPaymentTiarecolorCard extends Controller {
	public function index() {
		return '<input type="button" value="Підтвердити" id="button-confirm" class="btn btn--dark">'
			. '<script>$("#button-confirm").on("click", function () {'
			. '$.ajax({ url: "index.php?route=extension/payment/tiarecolor_card/confirm", type: "post", dataType: "json", cache: false, success: function (json) { if (json.redirect) location = json.redirect; } });'
			. '});</script>';
	}

	public function confirm() {
		$json = array();

		if (isset($this->session->data['payment_method']['code'], $this->session->data['order_id']) && $this->session->data['payment_method']['code'] == 'tiarecolor_card') {
			$this->load->model('checkout/order');

			$status_id = (int)$this->config->get('payment_tiarecolor_card_order_status_id') ?: (int)$this->config->get('config_order_status_id');

			$this->model_checkout_order->addOrderHistory($this->session->data['order_id'], $status_id, trim((string)$this->config->get('payment_tiarecolor_card_text')), true);

			$json['redirect'] = str_replace('&amp;', '&', $this->url->link('checkout/success'));
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}
}
