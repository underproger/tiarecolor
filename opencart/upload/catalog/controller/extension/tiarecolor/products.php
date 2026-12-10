<?php
/**
 * Tiarecolor — списки товарів, яких немає в OpenCart: увесь каталог, новинки, хіти продажу.
 * Шаблон — extension/tiarecolor/listing (той самий макет, що й категорія).
 *   index.php?route=extension/tiarecolor/products         — усі товари
 *   index.php?route=extension/tiarecolor/products/latest  — новинки (спочатку нові)
 *   index.php?route=extension/tiarecolor/products/hits    — хіти (список у налаштуваннях теми)
 */
class ControllerExtensionTiarecolorProducts extends Controller {
	public function index() {
		$this->render('index', 'Каталог товарів', 'p.sort_order', 'ASC');
	}

	public function latest() {
		$this->render('latest', 'Новинки', 'p.date_added', 'DESC');
	}

	public function hits() {
		$this->render('hits', 'Хіти продажу', 'p.sort_order', 'ASC');
	}

	private function render($mode, $title, $default_sort, $default_order) {
		$this->load->language('product/category');
		$this->load->model('catalog/product');
		$this->load->model('extension/tiarecolor/theme');

		$route = 'extension/tiarecolor/products' . ($mode == 'index' ? '' : '/' . $mode);

		$allowed = array('p.sort_order', 'pd.name', 'p.price', 'rating', 'p.date_added', 'p.model');
		$sort = isset($this->request->get['sort']) && in_array($this->request->get['sort'], $allowed) ? $this->request->get['sort'] : $default_sort;
		$order = isset($this->request->get['order']) && $this->request->get['order'] == 'DESC' ? 'DESC' : (isset($this->request->get['order']) ? 'ASC' : $default_order);
		$page = isset($this->request->get['page']) ? max(1, (int)$this->request->get['page']) : 1;
		$limit = (int)$this->config->get('theme_' . $this->config->get('config_theme') . '_product_limit') ?: 12;

		$this->document->setTitle($title . ' — ' . $this->config->get('config_name'));
		$this->document->setDescription($title . ' в інтернет-магазині ' . $this->config->get('config_name') . ': оригінальна професійна косметика для волосся з доставкою по Україні.');

		$data['heading_title'] = $title;
		$data['breadcrumbs'] = array(
			array('text' => $this->language->get('text_home'), 'href' => $this->url->link('common/home')),
			array('text' => $title, 'href' => $this->url->link($route))
		);

		$data['products'] = array();

		if ($mode == 'hits') {
			$ids = $this->model_extension_tiarecolor_theme->hitIds(1000);
			$rows = array();

			foreach ($ids as $id) {
				$row = $this->model_catalog_product->getProduct($id);

				if ($row) {
					$rows[] = $row;
				}
			}

			if ($sort != 'p.sort_order') {
				$key = array('pd.name' => 'name', 'p.price' => 'price', 'rating' => 'rating', 'p.date_added' => 'date_added', 'p.model' => 'model');
				$field = isset($key[$sort]) ? $key[$sort] : 'name';

				usort($rows, function ($a, $b) use ($field, $order) {
					$va = $field == 'price' && (float)$a['special'] > 0 ? (float)$a['special'] : $a[$field];
					$vb = $field == 'price' && (float)$b['special'] > 0 ? (float)$b['special'] : $b[$field];
					$cmp = is_numeric($va) && is_numeric($vb) ? ($va < $vb ? -1 : ($va > $vb ? 1 : 0)) : strcmp((string)$va, (string)$vb);

					return $order == 'DESC' ? -$cmp : $cmp;
				});
			}

			$product_total = count($rows);
			$rows = array_slice($rows, ($page - 1) * $limit, $limit);
		} else {
			$filter = array('sort' => $sort, 'order' => $order, 'start' => ($page - 1) * $limit, 'limit' => $limit);
			$product_total = $this->model_catalog_product->getTotalProducts($filter);
			$rows = $this->model_catalog_product->getProducts($filter);
		}

		foreach ($rows as $row) {
			$data['products'][] = array('product_id' => $row['product_id']);
		}

		// сортування в тому ж форматі, що в стандартних контролерах (подія listing будує з нього варіанти макета)
		$data['sort'] = $sort;
		$data['order'] = $order;
		$data['sorts'] = array(
			array('text' => '', 'value' => 'p.price-ASC', 'href' => $this->url->link($route, 'sort=p.price&order=ASC'))
		);

		$url = '&sort=' . $sort . '&order=' . $order;

		$pagination = new Pagination();
		$pagination->total = $product_total;
		$pagination->page = $page;
		$pagination->limit = $limit;
		$pagination->url = $this->url->link($route, ltrim($url, '&') . '&page={page}');

		$data['pagination'] = $pagination->render();
		$data['results'] = sprintf('%d %d %d %d', $product_total ? (($page - 1) * $limit) + 1 : 0, min($product_total, $page * $limit), $product_total, ceil($product_total / $limit));

		if ($page == 1) {
			$this->document->addLink($this->url->link($route), 'canonical');
		} else {
			$this->document->addLink($this->url->link($route, 'page=' . $page), 'canonical');
		}

		$data['column_left'] = $this->load->controller('common/column_left');
		$data['column_right'] = $this->load->controller('common/column_right');
		$data['content_top'] = $this->load->controller('common/content_top');
		$data['content_bottom'] = $this->load->controller('common/content_bottom');
		$data['footer'] = $this->load->controller('common/footer');
		$data['header'] = $this->load->controller('common/header');

		$this->response->setOutput($this->load->view('extension/tiarecolor/listing', $data));
	}
}
