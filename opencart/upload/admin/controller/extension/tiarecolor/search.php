<?php
/**
 * Tiarecolor — «Пошук на сайті»: що шукають покупці, чого не знаходять, і додавання слова до словника пошуку.
 * Викликається з extension/module/tiarecolor/search, діють його права доступу. Дані збирає вітрина (catalog/model/extension/tiarecolor/search.php → log).
 */
class ControllerExtensionTiarecolorSearch extends Controller {
	private $periods = array(7 => '7 днів', 30 => '30 днів', 90 => '3 місяці', 365 => 'рік');

	private function link($route, $args = '') {
		return $this->url->link($route, 'user_token=' . $this->session->data['user_token'] . ($args ? '&' . $args : ''), true);
	}

	public function index() {
		$this->document->setTitle('Пошук на сайті');
		$this->load->model('extension/module/tiarecolor');

		$route = 'extension/module/tiarecolor/search';
		$days = isset($this->request->get['days']) && isset($this->periods[(int)$this->request->get['days']]) ? (int)$this->request->get['days'] : 30;
		$show = isset($this->request->get['show']) && $this->request->get['show'] == 'lost' ? 'lost' : 'all';
		$table = DB_PREFIX . 'tiarecolor_search';
		$ready = $this->db->query("SHOW TABLES LIKE '" . $table . "'")->num_rows;

		if ($this->request->server['REQUEST_METHOD'] == 'POST') {
			if (!$this->user->hasPermission('modify', 'extension/module/tiarecolor')) {
				$this->session->data['error'] = 'У вас немає права змінювати налаштування теми.';
			} elseif (isset($this->request->post['from'])) {
				$this->addWord((string)$this->request->post['from'], isset($this->request->post['to']) ? (string)$this->request->post['to'] : '');
			} elseif (!empty($this->request->post['clear']) && $ready) {
				$this->db->query("TRUNCATE TABLE `" . $table . "`");
				$this->session->data['success'] = 'Статистику очищено, відлік почався заново.';
			}

			$this->response->redirect($this->link($route, 'days=' . $days . '&show=' . $show));

			return;
		}

		$page = isset($this->request->get['page']) ? max(1, (int)$this->request->get['page']) : 1;
		$limit = 50;
		$data = array('rows' => array(), 'ready' => (bool)$ready, 'days' => $days, 'show' => $show, 'total' => 0, 'times' => 0, 'missed' => 0, 'missed_pct' => 0, 'pagination' => '', 'periods' => array());

		foreach ($this->periods as $value => $name) {
			$data['periods'][] = array('name' => $name, 'href' => $this->link($route, 'days=' . $value . '&show=' . $show), 'active' => $value == $days);
		}

		if ($ready) {
			$where = "WHERE day > DATE_SUB(CURDATE(), INTERVAL " . $days . " DAY)";
			// остання відповідь пошуку на цей запит: товари могли з'явитися вже після першої спроби
			$last = "SUBSTRING_INDEX(GROUP_CONCAT(%s ORDER BY day DESC SEPARATOR '\\n'), '\\n', 1)";
			$group = "SELECT query, SUM(times) AS times, SUM(clicks) AS clicks, " . sprintf($last, 'fixed') . " AS fixed, CAST(" . sprintf($last, 'found') . " AS UNSIGNED) AS found, CAST(" . sprintf($last, 'lost') . " AS UNSIGNED) AS lost, MAX(date_modified) AS date FROM `" . $table . "` " . $where . " GROUP BY query";
			$filter = $show == 'lost' ? " WHERE t.lost = 1" : '';

			$sum = $this->db->query("SELECT COALESCE(SUM(t.times), 0) AS times, COALESCE(SUM(IF(t.lost = 1, t.times, 0)), 0) AS missed FROM (" . $group . ") t")->row;
			$data['times'] = (int)$sum['times'];
			$data['missed'] = (int)$sum['missed'];
			$data['missed_pct'] = $data['times'] ? round($data['missed'] / $data['times'] * 100) : 0;
			$data['total'] = (int)$this->db->query("SELECT COUNT(*) AS n FROM (" . $group . ") t" . $filter)->row['n'];

			foreach ($this->db->query("SELECT * FROM (" . $group . ") t" . $filter . " ORDER BY t.times DESC, t.date DESC LIMIT " . (($page - 1) * $limit) . ", " . $limit)->rows as $row) {
				$data['rows'][] = array(
					'query'  => htmlspecialchars($row['query'], ENT_QUOTES, 'UTF-8'),
					'fixed'  => htmlspecialchars($row['fixed'], ENT_QUOTES, 'UTF-8'),
					'found'  => (int)$row['found'],
					'lost'   => (int)$row['lost'],
					'times'  => (int)$row['times'],
					'clicks' => (int)$row['clicks'],
					'date'   => date('d.m.Y H:i', strtotime($row['date'])),
					'href'   => htmlspecialchars(HTTPS_CATALOG . 'index.php?route=product/search&search=' . rawurlencode($row['query']), ENT_QUOTES, 'UTF-8')
				);
			}

			$pagination = new Pagination();
			$pagination->total = $data['total'];
			$pagination->page = $page;
			$pagination->limit = $limit;
			$pagination->url = $this->link($route, 'days=' . $days . '&show=' . $show . '&page={page}');
			$data['pagination'] = $pagination->render();
		}

		$data['all'] = $this->link($route, 'days=' . $days);
		$data['lost'] = $this->link($route, 'days=' . $days . '&show=lost');
		$data['action'] = $this->link($route, 'days=' . $days . '&show=' . $show);
		$data['settings'] = $this->link('extension/module/tiarecolor', 'tab=tab-catalog');

		foreach (array('success', 'error') as $key) {
			$data[$key] = '';

			if (isset($this->session->data[$key])) {
				$data[$key] = $this->session->data[$key];
				unset($this->session->data[$key]);
			}
		}

		$data['breadcrumbs'] = array(array('text' => 'Головна', 'href' => $this->link('common/dashboard')), array('text' => 'Пошук на сайті', 'href' => $this->link($route)));
		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('extension/module/tiarecolor_search', $data));
	}

	/* «як шукають = як на сайті» — новим рядком у словник пошуку (те саме поле, що в налаштуваннях теми) */
	private function addWord($from, $to) {
		$clean = function ($text) {
			return trim(preg_replace('/[\s=]+/u', ' ', strip_tags(html_entity_decode($text, ENT_QUOTES, 'UTF-8'))));
		};

		$from = utf8_strtolower(utf8_substr($clean($from), 0, 80));
		$to = utf8_substr($clean($to), 0, 80);

		if ($from === '' || $to === '') {
			$this->session->data['error'] = 'Впишіть, як це слово написано в назвах товарів.';

			return;
		}

		require_once(DIR_SYSTEM . 'library/tiarecolor/settings.php');

		$m = $this->model_extension_module_tiarecolor;
		$settings = TiarecolorSettings::upgrade($m->getSettings());
		$lines = array();

		foreach (preg_split('/\r?\n/', html_entity_decode((string)$settings['search_synonyms'], ENT_QUOTES, 'UTF-8')) as $line) {
			$pair = explode('=', $line, 2);

			// те саме слово вже було — замінюємо
			if (trim($line) !== '' && utf8_strtolower(trim($pair[0])) !== $from) {
				$lines[] = trim($line);
			}
		}

		$lines[] = $from . ' = ' . $to;
		$settings['search_synonyms'] = htmlspecialchars(implode("\n", $lines), ENT_COMPAT, 'UTF-8');
		$m->saveSettings($settings);
		$this->session->data['success'] = 'Додано до словника: «' . htmlspecialchars($from, ENT_QUOTES, 'UTF-8') . '» = «' . htmlspecialchars($to, ENT_QUOTES, 'UTF-8') . '». Пошук уже його враховує.';
	}
}
