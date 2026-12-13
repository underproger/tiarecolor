<?php
/**
 * Блог «Навчання та гайди» на стандартному блозі ocStore: дані для карток і сторінки статті в оформленні теми.
 * Підзаголовок, теги й кнопка під статтею — окремі поля теми (таблиця oc_tiarecolor_article, форма статті в адмінці),
 * мета-теги лишаються для пошуковиків. Текст статті з редактора оформлюється system/library/tiarecolor/prose.php.
 */
class ModelExtensionTiarecolorBlog extends Model {
	const CARD = array(800, 600);      // .post-card__img — 4:3
	const FEATURED = array(1200, 825); // .post-featured__img — 16:11
	const COVER = array(1600, 778);    // .post__cover — 1070:520
	const COVER_M = array(900, 675);   // .post__cover на телефоні (до 767px) — 4:3
	const WPM = 180;                   // слів за хвилину для «N хв читання»
	const INLINE = 1520;               // фото в тексті статті — не більше 1520 px по більшій стороні

	private static $extra_table = null;

	private $months = array('січня', 'лютого', 'березня', 'квітня', 'травня', 'червня', 'липня', 'серпня', 'вересня', 'жовтня', 'листопада', 'грудня');

	/* Рубрики (верхній рівень блогу) для перемикача над статтями */
	public function rubrics() {
		$query = $this->db->query("SELECT c.blog_category_id, cd.name FROM " . DB_PREFIX . "blog_category c LEFT JOIN " . DB_PREFIX . "blog_category_description cd ON (c.blog_category_id = cd.blog_category_id) LEFT JOIN " . DB_PREFIX . "blog_category_to_store c2s ON (c.blog_category_id = c2s.blog_category_id) WHERE c.parent_id = '0' AND c.status = '1' AND cd.language_id = '" . (int)$this->config->get('config_language_id') . "' AND c2s.store_id = '" . (int)$this->config->get('config_store_id') . "' ORDER BY c.sort_order, LCASE(cd.name)");

		$out = array();

		foreach ($query->rows as $row) {
			$out[] = array(
				'id'   => (int)$row['blog_category_id'],
				'name' => $row['name'],
				'href' => $this->url->link('blog/category', 'blog_category_id=' . (int)$row['blog_category_id'])
			);
		}

		return $out;
	}

	/* Головна рубрика статті (позначка «головна категорія» в адмінці, інакше — перша) */
	public function rubricOf($article_id) {
		$query = $this->db->query("SELECT a2c.blog_category_id, cd.name FROM " . DB_PREFIX . "article_to_blog_category a2c LEFT JOIN " . DB_PREFIX . "blog_category c ON (a2c.blog_category_id = c.blog_category_id) LEFT JOIN " . DB_PREFIX . "blog_category_description cd ON (a2c.blog_category_id = cd.blog_category_id AND cd.language_id = '" . (int)$this->config->get('config_language_id') . "') WHERE a2c.article_id = '" . (int)$article_id . "' AND c.status = '1' ORDER BY a2c.main_blog_category DESC, c.sort_order LIMIT 1");

		if (!$query->num_rows) {
			return array('id' => 0, 'name' => '', 'href' => '');
		}

		return array(
			'id'   => (int)$query->row['blog_category_id'],
			'name' => $query->row['name'],
			'href' => $this->url->link('blog/category', 'blog_category_id=' . (int)$query->row['blog_category_id'])
		);
	}

	/* Картка статті: назва, анонс, рубрика, дата, час читання, обкладинка */
	public function card($article_id, $size = 'card') {
		$this->load->model('blog/article');

		$info = $this->model_blog_article->getArticle((int)$article_id);

		if (!$info) {
			return null;
		}

		$html = html_entity_decode($info['description'], ENT_QUOTES, 'UTF-8');
		$dims = $size == 'featured' ? self::FEATURED : self::CARD;

		return array(
			'id'       => (int)$info['article_id'],
			'name'     => $info['name'],
			'href'     => $this->url->link('blog/article', 'article_id=' . (int)$info['article_id']),
			'excerpt'  => $this->excerpt($this->extra($info['article_id'])['lead'], $html),
			'rubric'   => $this->rubricOf($info['article_id']),
			'date'     => $this->date($info['date_added']),
			'datetime' => date('Y-m-d', strtotime($info['date_added'])),
			'minutes'  => $this->minutes($html),
			'image'    => $this->cover($info['image'], $dims[0], $dims[1]),
			'width'    => $dims[0],
			'height'   => $dims[1]
		);
	}

	public function cards($ids, $first_featured = false) {
		$out = array();

		foreach (array_values($ids) as $i => $id) {
			$card = $this->card($id, $first_featured && $i == 0 ? 'featured' : 'card');

			if ($card) {
				$out[] = $card;
			}
		}

		return $out;
	}

	/* «Читайте також»: схожі статті з адмінки; якщо їх немає — свіжі з тієї ж рубрики, потім просто свіжі */
	public function related($article_id, $related_ids, $rubric_id, $limit = 3) {
		$ids = array();

		foreach ($related_ids as $id) {
			if ((int)$id != (int)$article_id && !in_array((int)$id, $ids)) {
				$ids[] = (int)$id;
			}
		}

		$base = "SELECT a.article_id FROM " . DB_PREFIX . "article a LEFT JOIN " . DB_PREFIX . "article_to_store a2s ON (a.article_id = a2s.article_id) WHERE a.status = '1' AND a.date_available <= NOW() AND a2s.store_id = '" . (int)$this->config->get('config_store_id') . "' AND a.article_id <> '" . (int)$article_id . "'";

		if (count($ids) < $limit && $rubric_id) {
			$rows = $this->db->query($base . " AND a.article_id IN (SELECT article_id FROM " . DB_PREFIX . "article_to_blog_category WHERE blog_category_id = '" . (int)$rubric_id . "') ORDER BY a.date_added DESC LIMIT " . (int)($limit * 2))->rows;

			foreach ($rows as $row) {
				if (count($ids) < $limit && !in_array((int)$row['article_id'], $ids)) {
					$ids[] = (int)$row['article_id'];
				}
			}
		}

		if (count($ids) < $limit) {
			$rows = $this->db->query($base . " ORDER BY a.date_added DESC LIMIT " . (int)($limit * 2))->rows;

			foreach ($rows as $row) {
				if (count($ids) < $limit && !in_array((int)$row['article_id'], $ids)) {
					$ids[] = (int)$row['article_id'];
				}
			}
		}

		return $this->cards(array_slice($ids, 0, $limit));
	}

	/* Текст статті з редактора → розмітка блогу (таблиці, фото з підписами, цитати, «Порада», відео, якорі H2) + зміст */
	public function prepare($html) {
		require_once(DIR_SYSTEM . 'library/tiarecolor/prose.php');

		$host = (string)parse_url((string)$this->config->get('config_url'), PHP_URL_HOST);

		return TiarecolorProse::render($html, array($this, 'inlineImage'), $host);
	}

	/* Фото в тексті: картинка з папки image/ → зменшена копія (якщо більша за INLINE) і її розміри; чужа адреса — null */
	public function inlineImage($src) {
		$path = (string)parse_url(html_entity_decode((string)$src, ENT_QUOTES, 'UTF-8'), PHP_URL_PATH);

		if (!preg_match('#(?:^|/)image/(.+)$#', $path, $m)) {
			return null;
		}

		$rel = rawurldecode($m[1]);

		if (strpos($rel, '..') !== false || !is_file(DIR_IMAGE . $rel)) {
			return null;
		}

		return $this->fit($rel, self::INLINE, self::INLINE);
	}

	/* Поля теми для статті: підзаголовок, теги, кнопка під статтею */
	public function extra($article_id) {
		$empty = array('lead' => '', 'tags' => '', 'cta_text' => '', 'cta_link' => '');

		if (self::$extra_table === null) {
			self::$extra_table = (bool)$this->db->query("SHOW TABLES LIKE '" . DB_PREFIX . "tiarecolor_article'")->num_rows;
		}

		if (!self::$extra_table) {
			return $empty;
		}

		$query = $this->db->query("SELECT `lead`, `tags`, `cta_text`, `cta_link` FROM `" . DB_PREFIX . "tiarecolor_article` WHERE `article_id` = '" . (int)$article_id . "' AND `language_id` = '" . (int)$this->config->get('config_language_id') . "'");

		if (!$query->num_rows) {
			return $empty;
		}

		$out = array();

		foreach ($empty as $key => $value) {
			$out[$key] = trim(html_entity_decode((string)$query->row[$key], ENT_QUOTES, 'UTF-8'));
		}

		return $out;
	}

	/* Кнопка під статтею: «/okysnyky», «okysnyky» чи повна адреса */
	public function cta($extra) {
		$link = trim($extra['cta_link']);

		if ($link === '') {
			return null;
		}

		if (!preg_match('#^(https?:)?//#i', $link) && !preg_match('#^(mailto|tel):#i', $link)) {
			$base = !empty($this->request->server['HTTPS']) ? $this->config->get('config_ssl') : $this->config->get('config_url');
			$link = rtrim($base, '/') . '/' . ltrim($link, '/');
		}

		return array('text' => $extra['cta_text'] !== '' ? $extra['cta_text'] : 'Перейти в каталог', 'href' => $link);
	}

	/* Теги внизу статті: поле теми «Теги» (через кому) → пошук товарів */
	public function tags($raw) {
		$out = array();

		foreach (preg_split('/\s*[,;]\s*/u', trim((string)$raw)) as $tag) {
			if ($tag !== '' && !isset($out[mb_strtolower($tag)])) {
				$out[mb_strtolower($tag)] = array('name' => $tag, 'href' => $this->url->link('product/search', 'search=' . urlencode($tag)));
			}
		}

		return array_values($out);
	}

	public function date($datetime) {
		$t = strtotime($datetime);

		return $t ? date('j', $t) . ' ' . $this->months[(int)date('n', $t) - 1] . ' ' . date('Y', $t) : '';
	}

	public function minutes($html) {
		$words = preg_split('/\s+/u', trim(html_entity_decode(strip_tags($html), ENT_QUOTES, 'UTF-8')), -1, PREG_SPLIT_NO_EMPTY);

		return max(1, (int)ceil(count($words) / self::WPM));
	}

	public function excerpt($lead, $html, $length = 180) {
		$lead = trim((string)$lead);

		if ($lead !== '') {
			return $lead;
		}

		$text = preg_match('#<p\b[^>]*>(.*?)</p>#isu', $html, $m) ? $m[1] : $html;
		$text = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($text), ENT_QUOTES, 'UTF-8')));

		if (utf8_strlen($text) <= $length) {
			return $text;
		}

		$cut = utf8_substr($text, 0, $length);
		$space = utf8_strrpos($cut, ' ');

		return rtrim(utf8_substr($cut, 0, $space ?: $length), ' ,.;:—-') . '…';
	}

	/* Обкладинка під пропорцію блока: обрізка по центру й зменшення (без розтягування малих фото), кеш у image/cache/tc-blog/ */
	public function cover($path, $w, $h) {
		$path = html_entity_decode((string)$path, ENT_QUOTES, 'UTF-8');
		$size = $path !== '' && is_file(DIR_IMAGE . $path) ? @getimagesize(DIR_IMAGE . $path) : false;

		if (!$size) {
			return $path !== '' && is_file(DIR_IMAGE . $path) ? $this->url($path) : '';
		}

		list($sw, $sh) = $size;
		$ratio = $w / $h;

		if ($sw / $sh > $ratio) {
			$ch = $sh;
			$cw = (int)round($sh * $ratio);
		} else {
			$cw = $sw;
			$ch = (int)round($sw / $ratio);
		}

		$tw = min($w, $cw);
		$th = (int)round($tw / $ratio);

		return $this->resample($path, '-' . (int)$w . 'x' . (int)$h, (int)round(($sw - $cw) / 2), (int)round(($sh - $ch) / 2), $cw, $ch, $tw, $th);
	}

	/* Фото в тексті: лише зменшення до рамки (пропорції зберігаються); повертає адресу й розміри */
	public function fit($path, $max_w, $max_h) {
		$size = @getimagesize(DIR_IMAGE . $path);

		if (!$size || !$size[0] || !$size[1]) {
			return array('url' => $this->url($path), 'width' => 0, 'height' => 0);
		}

		list($sw, $sh) = $size;
		$scale = min(1, $max_w / $sw, $max_h / $sh);

		if ($scale >= 1) {
			return array('url' => $this->url($path), 'width' => $sw, 'height' => $sh);
		}

		$tw = (int)round($sw * $scale);
		$th = (int)round($sh * $scale);

		return array('url' => $this->resample($path, '-fit' . (int)$max_w, 0, 0, $sw, $sh, $tw, $th), 'width' => $tw, 'height' => $th);
	}

	private function url($path) {
		$base = !empty($this->request->server['HTTPS']) ? $this->config->get('config_ssl') : $this->config->get('config_url');

		return $base . 'image/' . str_replace(' ', '%20', $path);
	}

	/* GD: вирізати (sx, sy, cw×ch) з оригіналу й зменшити до tw×th; кеш оновлюється, якщо оригінал новіший */
	private function resample($path, $suffix, $sx, $sy, $cw, $ch, $tw, $th) {
		$ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
		$types = array('jpg' => 'jpeg', 'jpeg' => 'jpeg', 'png' => 'png', 'webp' => 'webp', 'gif' => 'gif');

		if (!isset($types[$ext]) || !function_exists('imagecreatetruecolor') || ($types[$ext] == 'webp' && !function_exists('imagewebp'))) {
			return $this->url($path);
		}

		$out_ext = $ext == 'gif' ? 'png' : $ext;
		$new = 'cache/tc-blog/' . utf8_substr($path, 0, utf8_strrpos($path, '.')) . $suffix . '.' . $out_ext;

		if (!is_file(DIR_IMAGE . $new) || filemtime(DIR_IMAGE . $path) > filemtime(DIR_IMAGE . $new)) {
			$load = 'imagecreatefrom' . $types[$ext];
			$src = function_exists($load) ? @$load(DIR_IMAGE . $path) : false;

			if (!$src) {
				return $this->url($path);
			}

			$dst = imagecreatetruecolor($tw, $th);

			if ($out_ext != 'jpg' && $out_ext != 'jpeg') {
				imagealphablending($dst, false);
				imagesavealpha($dst, true);
				imagefill($dst, 0, 0, imagecolorallocatealpha($dst, 255, 255, 255, 127));
			}

			imagecopyresampled($dst, $src, 0, 0, $sx, $sy, $tw, $th, $cw, $ch);

			if (!is_dir(dirname(DIR_IMAGE . $new))) {
				@mkdir(dirname(DIR_IMAGE . $new), 0777, true);
			}

			if ($out_ext == 'webp') {
				imagewebp($dst, DIR_IMAGE . $new, 82);
			} elseif ($out_ext == 'png') {
				imagepng($dst, DIR_IMAGE . $new, 8);
			} else {
				imagejpeg($dst, DIR_IMAGE . $new, 85);
			}

			imagedestroy($src);
			imagedestroy($dst);
		}

		return $this->url($new);
	}
}
