<?php
/**
 * Tiarecolor — карта сайту для пошуковиків, адреса /sitemap.xml.
 * Адресу веде .htaccess OpenCart на extension/feed/google_sitemap, а той (tiarecolor.ocmod.xml) — сюди. Стандартна карта OpenCart показує
 * й порожні розділи, яких немає в меню, і не знає про блог; тут — лише сторінки, які справді є на сайті. Вмикати нічого не потрібно.
 */
class ControllerExtensionTiarecolorSitemap extends Controller {
	private $rows = array();

	public function index() {
		$this->load->model('extension/tiarecolor/theme');
		$this->load->model('catalog/information');

		$m = $this->model_extension_tiarecolor_theme;
		$links = $m->links();
		$language_id = (int)$this->config->get('config_language_id');
		$store_id = (int)$this->config->get('config_store_id');

		$this->add(rtrim($this->url->link('common/home'), '/') . '/', '', '1.0');

		// розділи з товарами: порожні («Скоро в каталозі») пошуковикам не потрібні
		foreach ($m->categories() as $category) {
			if ($m->categoryTotal($category['category_id']) !== 0) {
				$this->add($category['href'], '', '0.8');
			}

			foreach ($category['children'] as $child) {
				if ($m->categoryTotal($child['category_id']) !== 0) {
					$this->add($child['href'], '', '0.8');
				}
			}
		}

		$masters = $m->masters();

		foreach ($masters ? $masters['groups'] : array() as $group) {
			if ($m->categoryTotal($group['category_id']) !== 0) {
				$this->add($group['href'], '', '0.7');
			}

			foreach ($group['children'] as $child) {
				if ($m->categoryTotal($child['category_id']) !== 0) {
					$this->add($child['href'], '', '0.7');
				}
			}
		}

		$m->saveCounts();

		// бренди, у яких є товари
		foreach ($this->db->query("SELECT m.manufacturer_id FROM " . DB_PREFIX . "manufacturer m JOIN " . DB_PREFIX . "manufacturer_to_store ms ON (ms.manufacturer_id = m.manufacturer_id AND ms.store_id = '" . $store_id . "') WHERE EXISTS (SELECT 1 FROM " . DB_PREFIX . "product p WHERE p.manufacturer_id = m.manufacturer_id AND p.status = '1' AND p.date_available <= NOW()) ORDER BY m.sort_order, m.name")->rows as $row) {
			$this->add($this->url->link('product/manufacturer/info', 'manufacturer_id=' . (int)$row['manufacturer_id']), '', '0.7');
		}

		$this->add($links['catalog'], '', '0.7');
		$this->add($links['latest'], '', '0.6');
		$this->add($links['special'], '', '0.6');
		$this->add($links['brands'], '', '0.5');

		// товари — усі об'єми: у кожного своя сторінка
		foreach ($this->db->query("SELECT p.product_id, p.image, p.date_modified, pd.name FROM " . DB_PREFIX . "product p JOIN " . DB_PREFIX . "product_description pd ON (pd.product_id = p.product_id AND pd.language_id = '" . $language_id . "') JOIN " . DB_PREFIX . "product_to_store ps ON (ps.product_id = p.product_id AND ps.store_id = '" . $store_id . "') WHERE p.status = '1' AND p.date_available <= NOW() ORDER BY p.product_id")->rows as $row) {
			$this->add($this->url->link('product/product', 'product_id=' . (int)$row['product_id']), $row['date_modified'], '0.9', $row['image'], $row['name']);
		}

		// блог
		try {
			foreach ($this->db->query("SELECT a.article_id, a.image, a.date_modified, ad.name FROM " . DB_PREFIX . "article a JOIN " . DB_PREFIX . "article_description ad ON (ad.article_id = a.article_id AND ad.language_id = '" . $language_id . "') JOIN " . DB_PREFIX . "article_to_store s ON (s.article_id = a.article_id AND s.store_id = '" . $store_id . "') WHERE a.status = '1' ORDER BY a.date_added DESC")->rows as $i => $row) {
				if (!$i) {
					$this->add($links['blog'], '', '0.6');
				}

				$this->add($this->url->link('blog/article', 'article_id=' . (int)$row['article_id']), $row['date_modified'], '0.6', $row['image'], $row['name']);
			}
		} catch (\Throwable $e) {
			// блогу немає в цій збірці
		}

		foreach ($this->model_catalog_information->getInformations() as $row) {
			$this->add($this->url->link('information/information', 'information_id=' . (int)$row['information_id']), '', '0.4');
		}

		$this->add($this->url->link('information/contact'), '', '0.4');

		$this->response->addHeader('Content-Type: application/xml; charset=utf-8');

		if (preg_match('/(^|\.)touchit\.vinnica\.ua$/i', isset($this->request->server['HTTP_HOST']) ? $this->request->server['HTTP_HOST'] : '')) {
			$this->response->addHeader('X-Robots-Tag: noindex');
		}

		$this->response->setOutput('<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">' . "\n" . implode("\n", $this->rows) . "\n</urlset>\n");
	}

	private function add($href, $modified, $priority, $image = '', $name = '') {
		$loc = $this->xml($href);

		if ($loc === '' || strpos($loc, 'http') !== 0 || isset($this->rows[$loc])) {
			return;
		}

		$row = '<url><loc>' . $loc . '</loc>';
		$time = $modified ? strtotime($modified) : false;

		if ($time && $time > 0) {
			$row .= '<lastmod>' . date('Y-m-d', $time) . '</lastmod>';
		}

		$row .= '<priority>' . $priority . '</priority>';

		if ($image && is_file(DIR_IMAGE . $image)) {
			$base = $this->request->server['HTTPS'] ? $this->config->get('config_ssl') : $this->config->get('config_url');
			$row .= '<image:image><image:loc>' . $this->xml($base . 'image/' . str_replace('%2F', '/', rawurlencode($image))) . '</image:loc><image:title>' . $this->xml($name) . '</image:title></image:image>';
		}

		$this->rows[$loc] = $row . '</url>';
	}

	private function xml($text) {
		return htmlspecialchars(html_entity_decode((string)$text, ENT_QUOTES, 'UTF-8'), ENT_QUOTES | ENT_XML1, 'UTF-8');
	}
}
