<?php
/**
 * Tiarecolor — відео на вітрині: «Навчальні відео» (learn) і «Відео-відгуки майстрів» (review).
 * Додаються в адмінці: Tiarecolor → Відео.
 */
class ModelExtensionTiarecolorVideo extends Model {
	/* Скільки опублікованих відео кожного виду: array('learn' => 3, 'review' => 0) */
	public function counts() {
		if ($this->registry->has('tc_video_counts')) {
			return $this->registry->get('tc_video_counts');
		}

		require_once(DIR_SYSTEM . 'library/tiarecolor/video.php');

		$counts = array_fill_keys(array_keys(TiarecolorVideo::$types), 0);

		if ($this->db->query("SHOW TABLES LIKE '" . DB_PREFIX . "tiarecolor_video'")->num_rows) {
			foreach ($this->db->query("SELECT type, COUNT(*) AS n FROM " . DB_PREFIX . "tiarecolor_video WHERE status = '1' GROUP BY type")->rows as $row) {
				if (isset($counts[$row['type']])) {
					$counts[$row['type']] = (int)$row['n'];
				}
			}
		}

		$this->registry->set('tc_video_counts', $counts);

		return $counts;
	}

	/* Розділи з відео для пігулок блогу й посилань: [{type, name, sub, href, count, active}] */
	public function sections($active = '') {
		$out = array();

		foreach ($this->counts() as $type => $count) {
			if ($count) {
				$info = TiarecolorVideo::$types[$type];
				$out[] = array('type' => $type, 'name' => $info['name'], 'sub' => $info['sub'], 'href' => $this->url->link($info['route']), 'count' => $count, 'active' => $type === $active);
			}
		}

		return $out;
	}

	/* Відео одного виду, готові для картки */
	public function videos($type, $start = 0, $limit = 12) {
		$counts = $this->counts();

		if (empty($counts[$type])) {
			return array();
		}

		$out = array();

		foreach ($this->db->query("SELECT * FROM " . DB_PREFIX . "tiarecolor_video WHERE status = '1' AND type = '" . $this->db->escape($type) . "' ORDER BY sort_order ASC, date_added DESC, video_id DESC LIMIT " . (int)$start . "," . (int)$limit)->rows as $row) {
			$card = $this->card($row);

			if ($card) {
				$out[] = $card;
			}
		}

		return $out;
	}

	private function card($row) {
		$server = !empty($this->request->server['HTTPS']) ? HTTPS_SERVER : HTTP_SERVER;
		$card = array(
			'id'       => (int)$row['video_id'],
			'title'    => $row['title'],
			'author'   => $row['author'],
			'text'     => nl2br(trim($row['text'])),
			'time'     => TiarecolorVideo::time($row['duration']),
			'seconds'  => (int)$row['duration'],
			'datetime' => date('Y-m-d', strtotime($row['date_added'])),
			'poster'   => '',
			'tall'     => $row['type'] == 'review',
			'file'     => '',
			'embed'    => '',
			'href'     => ''
		);

		if ($row['file'] !== '') {
			$path = html_entity_decode($row['file'], ENT_QUOTES, 'UTF-8');

			if (!is_file(DIR_IMAGE . $path)) {
				return null;
			}

			$card['file'] = $card['href'] = $server . 'image/' . implode('/', array_map('rawurlencode', explode('/', $path)));
		} else {
			$link = TiarecolorVideo::parse($row['link']);

			if (!$link) {
				return null;
			}

			$card['embed'] = htmlspecialchars($link['embed'], ENT_QUOTES, 'UTF-8');
			$card['href'] = htmlspecialchars($link['link'], ENT_QUOTES, 'UTF-8');
			$card['tall'] = $card['tall'] || $link['tall'];
			$card['frame_tall'] = $link['tall'];
			$card['poster'] = $link['poster'];
		}

		// обкладинка: своя (кадр із відео або завантажене фото), інакше — від YouTube
		if ($row['poster'] !== '' && is_file(DIR_IMAGE . html_entity_decode($row['poster'], ENT_QUOTES, 'UTF-8'))) {
			$this->load->model('extension/tiarecolor/blog');
			$card['poster'] = $card['tall'] ? $this->model_extension_tiarecolor_blog->cover($row['poster'], 540, 960) : $this->model_extension_tiarecolor_blog->cover($row['poster'], 960, 540);
		}

		return $card;
	}
}
