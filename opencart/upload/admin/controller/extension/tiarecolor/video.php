<?php
/**
 * Tiarecolor — відео на сайті (Каталог → «Відео»): навчальні відео й відео-відгуки майстрів.
 * Відео — посилання (YouTube, Vimeo, Instagram, TikTok, Facebook) або файл mp4 / webm. Файл вантажиться частинами,
 * тож обмеження хостингу на розмір одного завантаження не заважає; обкладинка береться з кадру відео.
 * Викликається з extension/module/tiarecolor (videos, videosave, …), щоб діяли його права доступу.
 */
class ControllerExtensionTiarecolorVideo extends Controller {
	const MAX = 524288000;   // 500 МБ

	private function link($route, $args = '') {
		return $this->url->link($route, 'user_token=' . $this->session->data['user_token'] . ($args ? '&' . $args : ''), true);
	}

	private function can() {
		return $this->user->hasPermission('modify', 'extension/module/tiarecolor');
	}

	private function json($json) {
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json, JSON_UNESCAPED_UNICODE));
	}

	private function init() {
		require_once(DIR_SYSTEM . 'library/tiarecolor/video.php');
		$this->load->model('extension/module/tiarecolor');
		$this->model_extension_module_tiarecolor->videoTable();
	}

	private function imageUrl($path) {
		return ($this->request->server['HTTPS'] ? HTTPS_CATALOG : HTTP_CATALOG) . 'image/' . implode('/', array_map('rawurlencode', explode('/', $path)));
	}

	/* ---------- Список ---------- */
	public function index() {
		$this->init();
		$this->document->setTitle('Відео');

		$catalog = $this->request->server['HTTPS'] ? HTTPS_CATALOG : HTTP_CATALOG;
		$data = array('groups' => array());

		foreach (TiarecolorVideo::$types as $type => $info) {
			$rows = array();

			foreach ($this->db->query("SELECT * FROM `" . DB_PREFIX . "tiarecolor_video` WHERE type = '" . $this->db->escape($type) . "' ORDER BY sort_order ASC, date_added DESC, video_id DESC")->rows as $row) {
				$link = $row['file'] === '' ? TiarecolorVideo::parse($row['link']) : null;
				$names = array('youtube' => 'YouTube', 'vimeo' => 'Vimeo', 'instagram' => 'Instagram', 'tiktok' => 'TikTok', 'facebook' => 'Facebook');
				$file = $row['file'] !== '' && is_file(DIR_IMAGE . $row['file']);

				$rows[] = array(
					'video_id' => $row['video_id'],
					'title'    => $row['title'],
					'author'   => $row['author'],
					'thumb'    => $row['poster'] !== '' && is_file(DIR_IMAGE . $row['poster']) ? $this->imageUrl($row['poster']) : ($link ? $link['poster'] : ''),
					'source'   => $row['file'] !== '' ? ($file ? 'Файл, ' . round(filesize(DIR_IMAGE . $row['file']) / 1048576, 1) . ' МБ' : 'Файл не знайдено') : ($link ? $names[$link['kind']] : 'Посилання не розпізнано'),
					'bad'      => $row['file'] !== '' ? !$file : !$link,
					'time'     => TiarecolorVideo::time($row['duration']),
					'status'   => (int)$row['status'],
					'sort_order' => (int)$row['sort_order'],
					'date'     => date('d.m.Y', strtotime($row['date_added'])),
					'edit'     => $this->link('extension/module/tiarecolor/video', 'video_id=' . $row['video_id'])
				);
			}

			$data['groups'][] = array('type' => $type, 'name' => $info['name'], 'rows' => $rows, 'view' => $catalog . 'index.php?route=' . $info['route'], 'add' => $this->link('extension/module/tiarecolor/video', 'type=' . $type));
		}

		$data['delete'] = $this->link('extension/module/tiarecolor/videodelete');
		$data['blog'] = $catalog . 'index.php?route=blog/latest';
		$data['can_modify'] = $this->can();
		$data['success'] = '';

		if (isset($this->session->data['success'])) {
			$data['success'] = $this->session->data['success'];
			unset($this->session->data['success']);
		}

		$this->page('tiarecolor_videos', $data, array(array('Відео', 'extension/module/tiarecolor/videos')));
	}

	/* ---------- Форма ---------- */
	public function form() {
		$this->init();
		$this->document->setTitle('Відео');

		$video_id = isset($this->request->get['video_id']) ? (int)$this->request->get['video_id'] : 0;
		$row = $video_id ? $this->db->query("SELECT * FROM `" . DB_PREFIX . "tiarecolor_video` WHERE video_id = '" . $video_id . "'")->row : array();

		if ($video_id && !$row) {
			$this->response->redirect($this->link('extension/module/tiarecolor/videos'));
		}

		$type = isset($this->request->get['type']) && isset(TiarecolorVideo::$types[$this->request->get['type']]) ? $this->request->get['type'] : 'learn';
		$data = $row ? $row : array('video_id' => 0, 'type' => $type, 'title' => '', 'author' => '', 'text' => '', 'link' => '', 'file' => '', 'poster' => '', 'duration' => 0, 'sort_order' => 0, 'status' => 1);
		$errors = array();

		if ($this->request->server['REQUEST_METHOD'] == 'POST') {
			foreach (array('type', 'title', 'author', 'text', 'link', 'file', 'poster') as $key) {
				$data[$key] = isset($this->request->post[$key]) && is_string($this->request->post[$key]) ? trim($this->request->post[$key]) : '';
			}

			$source = isset($this->request->post['source']) && $this->request->post['source'] == 'file' ? 'file' : 'link';
			$data['duration'] = isset($this->request->post['duration']) ? max(0, (int)$this->request->post['duration']) : 0;
			$data['sort_order'] = isset($this->request->post['sort_order']) ? (int)$this->request->post['sort_order'] : 0;
			$data['status'] = !empty($this->request->post['status']) ? 1 : 0;

			if (!$this->can()) {
				$errors['warning'] = 'Немає прав на зміну.';
			}

			if (!isset(TiarecolorVideo::$types[$data['type']])) {
				$data['type'] = 'learn';
			}

			if (utf8_strlen($data['title']) < 2 || utf8_strlen($data['title']) > 200) {
				$errors['title'] = 'Назва — від 2 до 200 символів.';
			}

			$link = null;

			if ($source == 'file') {
				$data['link'] = '';

				if ($data['file'] === '' || strpos($data['file'], '..') !== false || strpos($data['file'], TiarecolorVideo::DIR) !== 0 || !is_file(DIR_IMAGE . $data['file'])) {
					$errors['file'] = 'Завантажте файл відео.';
				}
			} else {
				$data['file'] = '';
				$link = TiarecolorVideo::parse($data['link']);

				if ($data['link'] === '') {
					$errors['link'] = 'Вкажіть посилання на відео.';
				} elseif (!$link) {
					$errors['link'] = 'Посилання не розпізнано. Підходять відео YouTube, Vimeo, Instagram (reels або пост), TikTok і Facebook.';
				}
			}

			$data['poster'] = html_entity_decode($data['poster'], ENT_QUOTES, 'UTF-8');

			if (strpos($data['poster'], '..') !== false || ($data['poster'] !== '' && !is_file(DIR_IMAGE . $data['poster']))) {
				$data['poster'] = '';
			}

			if (!$errors) {
				// обкладинка YouTube — копія на сайті: швидше відкривається і не залежить від YouTube
				if ($data['poster'] === '' && $link && $link['kind'] == 'youtube') {
					$data['poster'] = $this->youtubePoster($link['id']);
				}

				$set = array();

				foreach (array('type', 'title', 'author', 'text', 'link', 'file', 'poster') as $key) {
					$set[] = "`" . $key . "` = '" . $this->db->escape($data[$key]) . "'";
				}

				$set = implode(', ', $set) . ", duration = '" . (int)$data['duration'] . "', sort_order = '" . (int)$data['sort_order'] . "', status = '" . (int)$data['status'] . "'";

				if ($video_id) {
					$this->db->query("UPDATE `" . DB_PREFIX . "tiarecolor_video` SET " . $set . " WHERE video_id = '" . $video_id . "'");

					if ($row['file'] !== '' && $row['file'] !== $data['file']) {
						$this->removeFile($row['file']);
					}
				} else {
					$this->db->query("INSERT INTO `" . DB_PREFIX . "tiarecolor_video` SET " . $set . ", date_added = NOW()");
				}

				$this->session->data['success'] = 'Відео збережено.';
				$this->response->redirect($this->link('extension/module/tiarecolor/videos'));
			}

			$data['source'] = $source;
		} else {
			$data['source'] = $data['file'] !== '' ? 'file' : 'link';
		}

		$this->load->model('tool/image');
		$placeholder = $this->model_tool_image->resize('no_image.png', 160, 160);

		$data['errors'] = $errors;
		$data['types'] = array();

		foreach (TiarecolorVideo::$types as $key => $info) {
			$data['types'][] = array('key' => $key, 'name' => $info['name']);
		}

		$data['placeholder'] = $placeholder;
		$data['thumb'] = $data['poster'] !== '' && is_file(DIR_IMAGE . $data['poster']) ? $this->imageUrl($data['poster']) : $placeholder;
		$data['file_url'] = $data['file'] !== '' && is_file(DIR_IMAGE . $data['file']) ? $this->imageUrl($data['file']) : '';
		$data['action'] = $this->link('extension/module/tiarecolor/video', ($video_id ? 'video_id=' . $video_id : 'type=' . $data['type']));
		$data['upload'] = str_replace('&amp;', '&', $this->link('extension/module/tiarecolor/videoupload'));
		$data['cancel'] = $this->link('extension/module/tiarecolor/videos');
		$data['max'] = self::MAX;

		// розмір однієї частини — менший за ліміти PHP на хостингу
		$limit = min($this->bytes(ini_get('upload_max_filesize')), $this->bytes(ini_get('post_max_size')) - 65536);
		$data['chunk'] = max(262144, min(2097152, (int)($limit * 0.8)));

		$this->page('tiarecolor_video', $data, array(array('Відео', 'extension/module/tiarecolor/videos'), array($video_id ? 'Редагування' : 'Нове відео', 'extension/module/tiarecolor/video')));
	}

	private function bytes($value) {
		$value = trim((string)$value);
		$number = (float)$value;
		$units = array('g' => 1073741824, 'm' => 1048576, 'k' => 1024);
		$unit = strtolower(substr($value, -1));

		return isset($units[$unit]) ? $number * $units[$unit] : ($number > 0 ? $number : 2097152);
	}

	/* ---------- Завантаження частинами: part (файл), id, index, total, name; остання частина → перевірка й перенесення в image/ ---------- */
	public function upload() {
		$this->init();

		$post = $this->request->post;

		if (!$this->can()) {
			$this->json(array('error' => 'Немає прав на зміну.'));

			return;
		}

		// обкладинка — кадр відео (JPEG з браузера)
		if (isset($this->request->files['poster'])) {
			$this->poster($this->request->files['poster']);

			return;
		}

		$part = isset($this->request->files['part']) ? $this->request->files['part'] : null;
		$id = isset($post['id']) ? preg_replace('/[^a-z0-9]/', '', (string)$post['id']) : '';
		$index = isset($post['index']) ? (int)$post['index'] : 0;
		$total = isset($post['total']) ? (int)$post['total'] : 0;

		if ($this->request->server['REQUEST_METHOD'] != 'POST' || !$part || strlen($id) < 10 || $total < 1 || $index < 0 || $index >= $total) {
			$this->json(array('error' => 'Некоректний запит.'));

			return;
		}

		if ($part['error'] != UPLOAD_ERR_OK || !is_uploaded_file($part['tmp_name'])) {
			$this->json(array('error' => 'Частина файлу не завантажилась (код ' . (int)$part['error'] . '). Спробуйте ще раз.'));

			return;
		}

		$temp = DIR_UPLOAD . 'tcvideo-' . (int)$this->user->getId() . '-' . $id . '.part';

		if ($index == 0) {
			// недовантажені файли, старші за добу
			foreach ((array)glob(DIR_UPLOAD . 'tcvideo-*.part') as $old) {
				if (is_file($old) && filemtime($old) < time() - 86400) {
					@unlink($old);
				}
			}

			@unlink($temp);
		} elseif (!is_file($temp)) {
			$this->json(array('error' => 'Завантаження перервалось. Почніть спочатку.'));

			return;
		}

		$in = fopen($part['tmp_name'], 'rb');
		$out = fopen($temp, 'ab');

		if (!$in || !$out) {
			$this->json(array('error' => 'Не вдалося записати файл на сервер: перевірте місце на хостингу.'));

			return;
		}

		stream_copy_to_stream($in, $out);
		fclose($in);
		fclose($out);
		clearstatcache();

		if (filesize($temp) > self::MAX) {
			@unlink($temp);
			$this->json(array('error' => 'Файл завеликий: до ' . (self::MAX / 1048576) . ' МБ. Довге відео краще викласти на YouTube і вставити посилання.'));

			return;
		}

		if ($index < $total - 1) {
			$this->json(array('next' => $index + 1));

			return;
		}

		$ext = $this->kind($temp);

		if (!$ext) {
			@unlink($temp);
			$this->json(array('error' => 'Це не відео mp4 або webm. Файл .mov / .avi збережіть як mp4 (H.264) — інакше його не відтворять браузери.'));

			return;
		}

		$dir = DIR_IMAGE . TiarecolorVideo::DIR;

		if (!is_dir($dir)) {
			@mkdir($dir, 0755, true);
		}

		$name = TiarecolorVideo::DIR . $this->slug(isset($post['name']) ? pathinfo((string)$post['name'], PATHINFO_FILENAME) : '') . '-' . substr($id, 0, 6) . '.' . $ext;

		if (!@rename($temp, DIR_IMAGE . $name)) {
			$this->json(array('error' => 'Не вдалося зберегти файл у папку image/' . TiarecolorVideo::DIR . ' — перевірте права на запис.'));

			return;
		}

		@chmod(DIR_IMAGE . $name, 0644);
		$this->json(array('file' => $name, 'url' => $this->imageUrl($name), 'size' => round(filesize(DIR_IMAGE . $name) / 1048576, 1)));
	}

	/* Справжній вид файлу — за вмістом, а не за розширенням */
	private function kind($file) {
		$handle = fopen($file, 'rb');
		$head = fread($handle, 64);
		fclose($handle);

		if (substr($head, 4, 4) == 'ftyp') {
			return trim(substr($head, 8, 4)) == 'qt' ? '' : 'mp4';
		}

		return substr($head, 0, 4) == "\x1A\x45\xDF\xA3" && strpos($head, 'webm') !== false ? 'webm' : '';
	}

	private function slug($name) {
		require_once(DIR_SYSTEM . 'library/tiarecolor/prose.php');

		$slug = trim(substr(TiarecolorProse::slug(html_entity_decode($name, ENT_QUOTES, 'UTF-8')), 0, 50), '-');

		return $slug !== '' ? $slug : 'video';
	}

	/* Кадр з браузера → нова картинка JPEG (перекодування відкидає все зайве) */
	private function poster($file) {
		$size = $file['error'] == UPLOAD_ERR_OK && is_uploaded_file($file['tmp_name']) ? @getimagesize($file['tmp_name']) : false;

		if (!$size || $size[2] != IMAGETYPE_JPEG || $size[0] > 4000 || $size[1] > 4000) {
			$this->json(array('error' => 'Не вдалося зберегти кадр.'));

			return;
		}

		$path = $this->savePoster(imagecreatefromjpeg($file['tmp_name']), 'kadr');
		$this->json($path ? array('poster' => $path, 'url' => $this->imageUrl($path)) : array('error' => 'Не вдалося зберегти кадр.'));
	}

	private function savePoster($image, $name) {
		if (!$image) {
			return '';
		}

		$dir = DIR_IMAGE . TiarecolorVideo::DIR;

		if (!is_dir($dir)) {
			@mkdir($dir, 0755, true);
		}

		$path = TiarecolorVideo::DIR . $name . '-' . substr(md5(uniqid('', true)), 0, 8) . '.jpg';
		$ok = @imagejpeg($image, DIR_IMAGE . $path, 86);
		imagedestroy($image);

		return $ok ? $path : '';
	}

	private function youtubePoster($id) {
		if (!function_exists('curl_init')) {
			return '';
		}

		foreach (array('maxresdefault', 'hqdefault') as $size) {
			$curl = curl_init('https://i.ytimg.com/vi/' . $id . '/' . $size . '.jpg');
			curl_setopt_array($curl, array(CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 6, CURLOPT_CONNECTTIMEOUT => 4, CURLOPT_FOLLOWLOCATION => false));
			$body = curl_exec($curl);
			$code = curl_getinfo($curl, CURLINFO_HTTP_CODE);
			curl_close($curl);

			if ($code == 200 && $body) {
				return $this->savePoster(@imagecreatefromstring($body), 'youtube-' . strtolower(preg_replace('/[^A-Za-z0-9]/', '', $id)));
			}
		}

		return '';
	}

	private function removeFile($path) {
		// видаляємо лише власні файли з папки відео, якщо їх не використовує інше відео
		if (strpos($path, TiarecolorVideo::DIR) !== 0 || strpos($path, '..') !== false) {
			return;
		}

		$used = $this->db->query("SELECT video_id FROM `" . DB_PREFIX . "tiarecolor_video` WHERE file = '" . $this->db->escape($path) . "' OR poster = '" . $this->db->escape($path) . "' LIMIT 1")->num_rows;

		if (!$used && is_file(DIR_IMAGE . $path)) {
			@unlink(DIR_IMAGE . $path);
		}
	}

	public function delete() {
		$this->init();

		$video_id = isset($this->request->post['video_id']) ? (int)$this->request->post['video_id'] : 0;

		if (!$this->can()) {
			$this->json(array('error' => 'Немає прав на зміну.'));

			return;
		}

		$row = $video_id ? $this->db->query("SELECT * FROM `" . DB_PREFIX . "tiarecolor_video` WHERE video_id = '" . $video_id . "'")->row : array();

		if (!$row) {
			$this->json(array('error' => 'Відео не знайдено.'));

			return;
		}

		$this->db->query("DELETE FROM `" . DB_PREFIX . "tiarecolor_video` WHERE video_id = '" . $video_id . "'");

		foreach (array('file', 'poster') as $key) {
			if ($row[$key] !== '') {
				$this->removeFile($row[$key]);
			}
		}

		$this->session->data['success'] = 'Відео видалено.';
		$this->json(array('success' => true));
	}

	private function page($template, $data, $crumbs) {
		$data['breadcrumbs'] = array(array('text' => 'Головна', 'href' => $this->link('common/dashboard')));

		foreach ($crumbs as $crumb) {
			$data['breadcrumbs'][] = array('text' => $crumb[0], 'href' => $this->link($crumb[1]));
		}

		$data['user_token'] = $this->session->data['user_token'];
		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('extension/module/' . $template, $data));
	}
}
