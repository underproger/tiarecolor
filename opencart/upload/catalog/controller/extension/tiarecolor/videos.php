<?php
/**
 * Tiarecolor — сторінки відео:
 *   index.php?route=extension/tiarecolor/videos/learn    — навчальні відео
 *   index.php?route=extension/tiarecolor/videos/reviews  — відео-відгуки майстрів
 */
class ControllerExtensionTiarecolorVideos extends Controller {
	public function index() {
		$this->render('learn');
	}

	public function learn() {
		$this->render('learn');
	}

	public function reviews() {
		$this->render('review');
	}

	private function render($type) {
		$this->load->model('extension/tiarecolor/video');
		$this->load->model('extension/tiarecolor/blog');

		$counts = $this->model_extension_tiarecolor_video->counts();
		$blog = $this->url->link('blog/latest');

		if (empty($counts[$type])) {
			// відео ще немає — сторінка не порожня, а ведемо до блогу
			$this->response->redirect(str_replace('&amp;', '&', $blog));
		}

		$info = TiarecolorVideo::$types[$type];
		$limit = 12;
		$page = isset($this->request->get['page']) ? max(1, (int)$this->request->get['page']) : 1;
		$pages = (int)ceil($counts[$type] / $limit);
		$page = min($page, $pages);
		$blog_name = trim((string)$this->config->get('configblog_name')) ?: 'Навчання та гайди';
		$store = $this->config->get('config_name');

		$this->document->setTitle($info['name'] . ' — ' . $store);
		$this->document->setDescription($info['name'] . ' ' . $store . ': ' . mb_strtolower(mb_substr($info['sub'], 0, 1, 'UTF-8'), 'UTF-8') . mb_substr($info['sub'], 1, null, 'UTF-8') . '.');
		$this->document->addLink($this->url->link($info['route'], $page > 1 ? 'page=' . $page : ''), 'canonical');

		$videos = $this->model_extension_tiarecolor_video->videos($type, ($page - 1) * $limit, $limit);
		$pager = array('pages' => array(), 'prev' => '', 'next' => '');

		for ($i = 1; $i <= $pages; $i++) {
			$href = $this->url->link($info['route'], $i > 1 ? 'page=' . $i : '');
			$pager['pages'][] = array('num' => $i, 'href' => $href, 'active' => $i == $page);
			$pager['prev'] = $i == $page - 1 ? $href : $pager['prev'];
			$pager['next'] = $i == $page + 1 ? $href : $pager['next'];
		}

		$rubrics = $this->model_extension_tiarecolor_blog->rubrics();

		foreach ($rubrics as &$rubric) {
			$rubric['active'] = false;
		}

		unset($rubric);

		$data = array(
			'breadcrumbs' => array(
				array('text' => 'Головна', 'href' => $this->url->link('common/home')),
				array('text' => $blog_name, 'href' => $blog),
				array('text' => $info['name'], 'href' => $this->url->link($info['route']))
			),
			'tc_blog' => array(
				'eyebrow'    => 'Блог ' . $store,
				'title'      => $info['name'],
				'sub'        => $info['sub'],
				'all'        => $blog,
				'all_active' => false,
				'rubrics'    => $rubrics,
				'sections'   => $this->model_extension_tiarecolor_video->sections($type),
				'pager'      => $pager
			),
			'videos'     => $videos,
			'tall'       => $type == 'review',
			'jsonld'     => $this->jsonLd($videos, $store)
		);

		$data['content_bottom'] = $this->load->controller('common/content_bottom');
		$data['footer'] = $this->load->controller('common/footer');
		$data['header'] = $this->load->controller('common/header');

		$this->response->setOutput($this->load->view('extension/tiarecolor/videos', $data));
	}

	private function jsonLd($videos, $store) {
		$graph = array();
		$text = function ($value) {
			return trim(html_entity_decode(strip_tags((string)$value), ENT_QUOTES, 'UTF-8'));
		};

		foreach ($videos as $video) {
			if ($video['poster'] === '') {
				continue; // без обкладинки Google розмітку відео не приймає
			}

			$row = array(
				'@type' => 'VideoObject', 'name' => $text($video['title']), 'description' => $text($video['text']) ?: $text($video['title']) . ' — ' . $store,
				'thumbnailUrl' => $video['poster'], 'uploadDate' => $video['datetime']
			);

			if ($video['seconds']) {
				$row['duration'] = 'PT' . $video['seconds'] . 'S';
			}

			if ($video['file']) {
				$row['contentUrl'] = $video['file'];
			} else {
				$row['embedUrl'] = html_entity_decode($video['embed'], ENT_QUOTES, 'UTF-8');
			}

			$graph[] = $row;
		}

		return $graph ? '<script type="application/ld+json">' . json_encode(array('@context' => 'https://schema.org', '@graph' => $graph), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) . '</script>' : '';
	}
}
