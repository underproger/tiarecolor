<?php
/* Tiarecolor — «Оплата карткою онлайн» за посиланням від менеджера: налаштування в адмінці (Розширення → Оплата). */
class ControllerExtensionPaymentTiarecolorCard extends Controller {
	const TEXT = 'Після підтвердження замовлення менеджер надішле посилання для оплати карткою Visa / Mastercard, Apple Pay або Google Pay. Замовлення відправимо після надходження оплати.';

	private $error = array();

	public function index() {
		$this->load->language('extension/payment/tiarecolor_card');

		$this->document->setTitle($this->language->get('heading_title'));

		$this->load->model('setting/setting');

		$token = 'user_token=' . $this->session->data['user_token'];

		if (($this->request->server['REQUEST_METHOD'] == 'POST') && $this->validate()) {
			$this->model_setting_setting->editSetting('payment_tiarecolor_card', $this->request->post);

			$this->session->data['success'] = $this->language->get('text_success');

			$this->response->redirect($this->url->link('marketplace/extension', $token . '&type=payment', true));
		}

		$data['error_warning'] = isset($this->error['warning']) ? $this->error['warning'] : '';

		$data['breadcrumbs'] = array(
			array('text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token, true)),
			array('text' => $this->language->get('text_extension'), 'href' => $this->url->link('marketplace/extension', $token . '&type=payment', true)),
			array('text' => $this->language->get('heading_title'), 'href' => $this->url->link('extension/payment/tiarecolor_card', $token, true))
		);

		$data['action'] = $this->url->link('extension/payment/tiarecolor_card', $token, true);
		$data['cancel'] = $this->url->link('marketplace/extension', $token . '&type=payment', true);

		$defaults = array('text' => self::TEXT, 'order_status_id' => $this->config->get('config_order_status_id'), 'status' => '', 'sort_order' => '1');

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

		$this->load->model('localisation/order_status');
		$data['order_statuses'] = $this->model_localisation_order_status->getOrderStatuses();

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('extension/payment/tiarecolor_card', $data));
	}

	protected function validate() {
		if (!$this->user->hasPermission('modify', 'extension/payment/tiarecolor_card')) {
			$this->error['warning'] = $this->language->get('error_permission');
		}

		return !$this->error;
	}
}
