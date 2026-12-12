<?php
/**
 * Tiarecolor — накопичувальна знижка (Розширення → Підсумки замовлення).
 * Тут — лише статус і порядок рядка в підсумках; рівні, відсотки й статуси оплачених замовлень — у налаштуваннях теми.
 */
class ControllerExtensionTotalTiarecolorLevel extends Controller {
	private $error = array();

	public function index() {
		$this->load->language('extension/total/tiarecolor_level');

		$this->document->setTitle($this->language->get('heading_title'));

		$this->load->model('setting/setting');

		if (($this->request->server['REQUEST_METHOD'] == 'POST') && $this->validate()) {
			$this->model_setting_setting->editSetting('total_tiarecolor_level', array(
				'total_tiarecolor_level_status'     => !empty($this->request->post['total_tiarecolor_level_status']) ? 1 : 0,
				'total_tiarecolor_level_sort_order' => (int)$this->request->post['total_tiarecolor_level_sort_order']
			));

			$this->session->data['success'] = $this->language->get('text_success');

			$this->response->redirect($this->url->link('marketplace/extension', 'user_token=' . $this->session->data['user_token'] . '&type=total', true));
		}

		$data['error_warning'] = isset($this->error['warning']) ? $this->error['warning'] : '';

		$data['breadcrumbs'] = array(
			array('text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', 'user_token=' . $this->session->data['user_token'], true)),
			array('text' => $this->language->get('text_extension'), 'href' => $this->url->link('marketplace/extension', 'user_token=' . $this->session->data['user_token'] . '&type=total', true)),
			array('text' => $this->language->get('heading_title'), 'href' => $this->url->link('extension/total/tiarecolor_level', 'user_token=' . $this->session->data['user_token'], true))
		);

		$data['action'] = $this->url->link('extension/total/tiarecolor_level', 'user_token=' . $this->session->data['user_token'], true);
		$data['cancel'] = $this->url->link('marketplace/extension', 'user_token=' . $this->session->data['user_token'] . '&type=total', true);
		$data['settings'] = $this->url->link('extension/module/tiarecolor', 'user_token=' . $this->session->data['user_token'] . '&tab=tab-masters', true);

		$data['total_tiarecolor_level_status'] = isset($this->request->post['total_tiarecolor_level_status']) ? $this->request->post['total_tiarecolor_level_status'] : $this->config->get('total_tiarecolor_level_status');
		$data['total_tiarecolor_level_sort_order'] = isset($this->request->post['total_tiarecolor_level_sort_order']) ? $this->request->post['total_tiarecolor_level_sort_order'] : $this->config->get('total_tiarecolor_level_sort_order');

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('extension/total/tiarecolor_level', $data));
	}

	public function install() {
		$this->load->model('setting/setting');

		$this->model_setting_setting->editSetting('total_tiarecolor_level', array('total_tiarecolor_level_status' => 1, 'total_tiarecolor_level_sort_order' => 2));
	}

	protected function validate() {
		if (!$this->user->hasPermission('modify', 'extension/total/tiarecolor_level')) {
			$this->error['warning'] = $this->language->get('error_permission');
		}

		return !$this->error;
	}
}
