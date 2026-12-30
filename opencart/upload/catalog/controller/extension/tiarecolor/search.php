<?php
/**
 * Tiarecolor — підказки пошуку: вікно під полем у шапці, у бургер-меню та на сторінці 404.
 *   suggest — готове вікно (HTML) для введеного тексту; порожній запит — часті запити;
 *   log     — статистика «Пошук на сайті»: відкрили підказку або нічого не знайшли.
 */
class ControllerExtensionTiarecolorSearch extends Controller {
	public function __construct($registry) {
		parent::__construct($registry);
		// попередження PHP — лише в журнал, а не у вікно підказок
		$this->config->set('config_error_display', 0);
		require_once(DIR_SYSTEM . 'library/tiarecolor/session.php');
	}

	public function suggest() {
		$this->load->model('extension/tiarecolor/search');

		$typed = isset($this->request->get['search']) && is_string($this->request->get['search']) ? $this->request->get['search'] : '';

		$this->response->addHeader('Content-Type: text/html; charset=utf-8');
		$this->response->addHeader('X-Robots-Tag: noindex');
		$this->response->addHeader('Cache-Control: private, no-store');
		$this->response->setOutput($this->load->view('extension/tiarecolor/search_panel', $this->model_extension_tiarecolor_search->panel($typed)));
		TiarecolorSession::fresh($this->session);
	}

	public function log() {
		if ($this->request->server['REQUEST_METHOD'] == 'POST' && isset($this->request->post['search']) && is_string($this->request->post['search'])) {
			$this->load->model('extension/tiarecolor/search');
			$this->model_extension_tiarecolor_search->log($this->request->post['search'], isset($this->request->post['click']) ? (int)$this->request->post['click'] : 0);
		}

		TiarecolorSession::fresh($this->session, 'tc_searched');

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput('{}');
	}
}
