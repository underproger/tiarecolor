<?php
/**
 * Tiarecolor — «Онлайн-оплата» в адмінці (меню «Система» або Розширення → Оплата): сервіс mono чи LiqPay, ключі, статуси замовлень.
 * Збережені ключі на сторінку не виводяться — видно лише останні символи; порожнє поле означає «залишити, як є».
 */
class ControllerExtensionPaymentTiarecolorCard extends Controller {
	const TEXT = 'Після підтвердження замовлення менеджер надішле посилання для оплати карткою Visa / Mastercard, Apple Pay або Google Pay. Замовлення відправимо після надходження оплати.';

	private $error = array();
	private static $keys = array('mono_token', 'liqpay_public', 'liqpay_private');

	public function index() {
		$this->load->language('extension/payment/tiarecolor_card');

		$this->document->setTitle($this->language->get('heading_title'));

		$this->load->model('setting/setting');

		$token = 'user_token=' . $this->session->data['user_token'];

		if (($this->request->server['REQUEST_METHOD'] == 'POST') && $this->validate()) {
			$this->model_setting_setting->editSetting('payment_tiarecolor_card', $this->withKeys($this->request->post));

			$this->session->data['success'] = $this->language->get('text_success');

			$this->response->redirect($this->url->link('extension/payment/tiarecolor_card', $token, true));
		}

		$data['error_warning'] = isset($this->error['warning']) ? $this->error['warning'] : '';
		$data['success'] = isset($this->session->data['success']) ? $this->session->data['success'] : '';
		unset($this->session->data['success']);

		$data['breadcrumbs'] = array(
			array('text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token, true)),
			array('text' => $this->language->get('text_extension'), 'href' => $this->url->link('marketplace/extension', $token . '&type=payment', true)),
			array('text' => $this->language->get('heading_title'), 'href' => $this->url->link('extension/payment/tiarecolor_card', $token, true))
		);

		$data['action'] = $this->url->link('extension/payment/tiarecolor_card', $token, true);
		$data['cancel'] = $this->url->link('marketplace/extension', $token . '&type=payment', true);
		$data['check'] = str_replace('&amp;', '&', $this->url->link('extension/payment/tiarecolor_card/check', $token, true));

		$defaults = array(
			'service' => '', 'text' => self::TEXT, 'order_status_id' => $this->config->get('config_order_status_id'), 'paid_status_id' => 2, 'refund_status_id' => 11,
			'status' => '', 'sort_order' => '1'
		);

		foreach ($defaults as $key => $default) {
			$name = 'payment_tiarecolor_card_' . $key;

			if (isset($this->request->post[$name])) {
				$data[$name] = $this->request->post[$name];
			} elseif ($this->config->has($name)) {
				$data[$name] = $this->config->get($name);
			} else {
				$data[$name] = $default;
			}
		}

		foreach (self::$keys as $key) {
			$data['saved'][$key] = $this->tail((string)$this->config->get('payment_tiarecolor_card_' . $key));
		}

		$data['can'] = $this->user->hasPermission('modify', 'extension/payment/tiarecolor_card');

		$this->load->model('localisation/order_status');
		$data['order_statuses'] = $this->model_localisation_order_status->getOrderStatuses();

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('extension/payment/tiarecolor_card', $data));
	}

	/* Кнопка «Перевірити ключі»: вписані в поля, а порожні — збережені */
	public function check() {
		$json = array('ok' => false, 'text' => 'Немає прав на зміну цього розширення.');

		if ($this->validate()) {
			require_once(DIR_SYSTEM . 'library/tiarecolor/pay.php');

			$service = isset($this->request->post['payment_tiarecolor_card_service']) ? $this->request->post['payment_tiarecolor_card_service'] : '';
			$json = array('ok' => false, 'text' => 'Оберіть сервіс оплати.');

			if (isset(TiarecolorPay::NAMES[$service])) {
				$values = $this->withKeys($this->request->post);
				$keys = array();

				foreach (self::$keys as $key) {
					$keys[$key] = $values['payment_tiarecolor_card_' . $key];
				}

				$pay = new TiarecolorPay($this->config, $this->log);
				$json = $pay->check($service, $keys);
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json, JSON_UNESCAPED_UNICODE));
	}

	// порожнє поле ключа — лишаємо збережений; галочка «Видалити» — прибираємо
	private function withKeys($post) {
		foreach (self::$keys as $key) {
			$name = 'payment_tiarecolor_card_' . $key;
			$value = isset($post[$name]) ? preg_replace('/\s+/', '', (string)$post[$name]) : '';

			if (!empty($post['forget'][$key])) {
				$value = '';
			} elseif ($value === '') {
				$value = (string)$this->config->get($name);
			}

			$post[$name] = $value;
		}

		unset($post['forget']);

		return $post;
	}

	private function tail($key) {
		return $key === '' ? '' : (strpos($key, 'sandbox_') === 0 ? 'sandbox_' : '') . '••••' . (strlen($key) > 12 ? substr($key, -4) : '');
	}

	protected function validate() {
		if (!$this->user->hasPermission('modify', 'extension/payment/tiarecolor_card')) {
			$this->error['warning'] = $this->language->get('error_permission');
		}

		return !$this->error;
	}
}
