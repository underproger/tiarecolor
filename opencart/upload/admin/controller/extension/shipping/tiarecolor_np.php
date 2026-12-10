<?php
/* Tiarecolor — «Нова Пошта» без API: налаштування в адмінці (Розширення → Доставка). */
class ControllerExtensionShippingTiarecolorNp extends Controller {
	private $error = array();

	public function index() {
		$this->load->language('extension/shipping/tiarecolor_np');

		$this->document->setTitle($this->language->get('heading_title'));

		$this->load->model('setting/setting');

		if (($this->request->server['REQUEST_METHOD'] == 'POST') && $this->validate()) {
			$this->model_setting_setting->editSetting('shipping_tiarecolor_np', $this->request->post);

			$this->session->data['success'] = $this->language->get('text_success');

			$this->response->redirect($this->url->link('marketplace/extension', 'user_token=' . $this->session->data['user_token'] . '&type=shipping', true));
		}

		$data['error_warning'] = isset($this->error['warning']) ? $this->error['warning'] : '';

		$data['breadcrumbs'] = array(
			array('text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', 'user_token=' . $this->session->data['user_token'], true)),
			array('text' => $this->language->get('text_extension'), 'href' => $this->url->link('marketplace/extension', 'user_token=' . $this->session->data['user_token'] . '&type=shipping', true)),
			array('text' => $this->language->get('heading_title'), 'href' => $this->url->link('extension/shipping/tiarecolor_np', 'user_token=' . $this->session->data['user_token'], true))
		);

		$data['action'] = $this->url->link('extension/shipping/tiarecolor_np', 'user_token=' . $this->session->data['user_token'], true);
		$data['cancel'] = $this->url->link('marketplace/extension', 'user_token=' . $this->session->data['user_token'] . '&type=shipping', true);

		foreach (array('status', 'sort_order', 'branch', 'locker', 'courier') as $key) {
			$name = 'shipping_tiarecolor_np_' . $key;

			if (isset($this->request->post[$name])) {
				$data[$name] = $this->request->post[$name];
			} elseif ($this->config->has($name)) {
				$data[$name] = $this->config->get($name);
			} else {
				$data[$name] = in_array($key, array('branch', 'locker', 'courier')) ? '1' : '';
			}
		}

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('extension/shipping/tiarecolor_np', $data));
	}

	protected function validate() {
		if (!$this->user->hasPermission('modify', 'extension/shipping/tiarecolor_np')) {
			$this->error['warning'] = $this->language->get('error_permission');
		}

		return !$this->error;
	}
}
