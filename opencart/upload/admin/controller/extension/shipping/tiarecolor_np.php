<?php
/**
 * Tiarecolor — «Нова Пошта» в адмінці (меню «Система» або Розширення → Доставка): ключ API, відправник для накладних, способи доставки.
 * Списки міст і відділень на сайті працюють і без ключа. Збережений ключ на сторінку не виводиться — видно лише останні символи.
 */
class ControllerExtensionShippingTiarecolorNp extends Controller {
	private $error = array();

	public function index() {
		$this->load->language('extension/shipping/tiarecolor_np');

		$this->document->setTitle($this->language->get('heading_title'));
		$this->document->addScript('view/javascript/tiarecolor/np.js?v=' . (int)@filemtime(DIR_APPLICATION . 'view/javascript/tiarecolor/np.js'));

		$this->load->model('setting/setting');

		$token = 'user_token=' . $this->session->data['user_token'];

		if (($this->request->server['REQUEST_METHOD'] == 'POST') && $this->validate()) {
			$post = $this->request->post;
			$post['shipping_tiarecolor_np_key'] = $this->key();
			unset($post['forget']);

			$this->model_setting_setting->editSetting('shipping_tiarecolor_np', $post);

			$this->session->data['success'] = $this->language->get('text_success');

			$this->response->redirect($this->url->link('extension/shipping/tiarecolor_np', $token, true));
		}

		$data['error_warning'] = isset($this->error['warning']) ? $this->error['warning'] : '';
		$data['success'] = isset($this->session->data['success']) ? $this->session->data['success'] : '';
		unset($this->session->data['success']);

		$data['breadcrumbs'] = array(
			array('text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token, true)),
			array('text' => $this->language->get('text_extension'), 'href' => $this->url->link('marketplace/extension', $token . '&type=shipping', true)),
			array('text' => $this->language->get('heading_title'), 'href' => $this->url->link('extension/shipping/tiarecolor_np', $token, true))
		);

		$data['action'] = $this->url->link('extension/shipping/tiarecolor_np', $token, true);
		$data['cancel'] = $this->url->link('marketplace/extension', $token . '&type=shipping', true);
		$data['senders'] = str_replace('&amp;', '&', $this->url->link('extension/shipping/tiarecolor_np/senders', $token, true));
		$data['find'] = str_replace('&amp;', '&', $this->url->link('extension/module/tiarecolor/npfind', $token, true));

		$defaults = array(
			'status' => '', 'sort_order' => '', 'branch' => '1', 'locker' => '1', 'courier' => '1', 'lists' => '1',
			'sender' => '', 'sender_name' => '', 'contact' => '', 'contact_name' => '', 'phone' => '',
			'sender_city' => '', 'sender_settlement' => '', 'sender_city_name' => '', 'sender_point' => '', 'sender_point_name' => '',
			'description' => 'Косметика для волосся', 'length' => '30', 'width' => '20', 'height' => '10', 'payment' => 'Cash', 'sent_status_id' => '3'
		);

		foreach ($defaults as $key => $default) {
			$name = 'shipping_tiarecolor_np_' . $key;

			if (isset($this->request->post[$name])) {
				$data[$key] = $this->request->post[$name];
			} elseif ($this->config->has($name)) {
				$data[$key] = $this->config->get($name);
			} else {
				$data[$key] = $default;
			}
		}

		$key = trim((string)$this->config->get('shipping_tiarecolor_np_key'));
		$data['saved'] = $key === '' ? '' : '••••' . substr($key, -4);
		$data['can'] = $this->user->hasPermission('modify', 'extension/shipping/tiarecolor_np');

		$this->load->model('localisation/order_status');
		$data['order_statuses'] = $this->model_localisation_order_status->getOrderStatuses();

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('extension/shipping/tiarecolor_np', $data));
	}

	/* «Перевірити ключ»: відправники й контактні особи з кабінету Нової Пошти */
	public function senders() {
		$json = array('error' => 'Немає прав на зміну цього розширення.');

		if ($this->validate()) {
			require_once(DIR_SYSTEM . 'library/tiarecolor/np.php');

			$np = new TiarecolorNp($this->config, $this->log, false);
			$np->setKey($this->key());
			$rows = $np->hasKey() ? $np->senders() : null;
			$json = array();

			if (!$np->hasKey()) {
				$json['error'] = 'Впишіть ключ API.';
			} elseif ($rows === null) {
				$json['error'] = $np->error;
			} elseif (!$rows) {
				$json['error'] = 'Ключ працює, але в кабінеті Нової Пошти немає відправника.';
			} else {
				foreach ($rows as &$row) {
					$row['contacts'] = (array)$np->contacts($row['ref']);
				}

				unset($row);
				$json['senders'] = $rows;
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json, JSON_UNESCAPED_UNICODE));
	}

	// порожнє поле — лишаємо збережений ключ; галочка «Видалити» — прибираємо
	private function key() {
		$post = $this->request->post;
		$value = isset($post['shipping_tiarecolor_np_key']) ? preg_replace('/\s+/', '', (string)$post['shipping_tiarecolor_np_key']) : '';

		if (!empty($post['forget'])) {
			return '';
		}

		return $value !== '' ? $value : (string)$this->config->get('shipping_tiarecolor_np_key');
	}

	protected function validate() {
		if (!$this->user->hasPermission('modify', 'extension/shipping/tiarecolor_np')) {
			$this->error['warning'] = $this->language->get('error_permission');
		}

		return !$this->error;
	}
}
