<?php
/**
 * Блог «Навчання та гайди» на стандартному блозі ocStore: дані для карток і сторінки статті в оформленні теми.
 * Підзаголовки — з полів «Мета-тег Description» (статті, рубрики, налаштувань блогу), теги — з «Ключових слів».
 */
class ModelExtensionTiarecolorBlog extends Model {
	const CARD = array(800, 600);      // .post-card__img — 4:3
	const FEATURED = array(1200, 825); // .post-featured__img — 16:11
	const COVER = array(1600, 778);    // .post__cover — 1070:520
	const COVER_M = array(900, 675);   // .post__cover на телефоні (до 767px) — 4:3
	const WPM = 180;                   // слів за хвилину для «N хв читання»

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
			'excerpt'  => $this->excerpt($info['meta_description'], $html),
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

	/* Текст статті: заголовкам H2 — якорі (якщо їх немає), зміст — зі списку H2 */
	public function prepare($html) {
		$toc = array();
		$used = array();

		$html = preg_replace_callback('#<h2\b([^>]*)>(.*?)</h2>#isu', function ($m) use (&$toc, &$used) {
			$attrs = $m[1];
			$text = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($m[2]), ENT_QUOTES, 'UTF-8')));

			if ($text === '') {
				return $m[0];
			}

			if (preg_match('/\bid\s*=\s*"([^"]+)"/i', $attrs, $id)) {
				$anchor = $id[1];
			} else {
				$anchor = $this->slug($text) ?: 'section';
				$base = $anchor;

				for ($n = 2; isset($used[$anchor]); $n++) {
					$anchor = $base . '-' . $n;
				}

				$attrs = ' id="' . $anchor . '"' . $attrs;
			}

			$used[$anchor] = true;
			$toc[] = array('id' => $anchor, 'text' => $text);

			return '<h2' . $attrs . '>' . $m[2] . '</h2>';
		}, $html);

		// іконки, які редактор адмінки може прибрати: стрілка в кнопці каталогу, знак у блоці «Порада»
		$html = preg_replace('#(<a\b[^>]*class="[^"]*\bpost__cta\b[^"]*"[^>]*>)((?:(?!<svg)(?!</a>).)*)(</a>)#isu', '$1$2<svg class="icon icon--arrow-ur" aria-hidden="true"><use href="#i-arrow-ur"></use></svg>$3', $html);
		$html = preg_replace('#(<aside\b[^>]*class="[^"]*\bprose__tip\b[^"]*"[^>]*>)(?!\s*<svg)#isu', '$1<svg class="icon icon--warning" aria-hidden="true"><use href="#i-warning"></use></svg>', $html);

		return array('html' => $html, 'toc' => $toc);
	}

	/* Теги статті: поле «Теги», а якщо порожнє — «Ключові слова» */
	public function tags($info) {
		$raw = trim(isset($info['tag']) && trim($info['tag']) !== '' ? $info['tag'] : (isset($info['meta_keyword']) ? $info['meta_keyword'] : ''));
		$out = array();

		foreach (preg_split('/\s*,\s*/u', html_entity_decode($raw, ENT_QUOTES, 'UTF-8')) as $tag) {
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

	public function excerpt($meta, $html, $length = 180) {
		$meta = trim(html_entity_decode((string)$meta, ENT_QUOTES, 'UTF-8'));

		if ($meta !== '') {
			return $meta;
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

		if ($path === '' || !is_file(DIR_IMAGE . $path)) {
			return '';
		}

		$base = !empty($this->request->server['HTTPS']) ? $this->config->get('config_ssl') : $this->config->get('config_url');
		$ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
		$types = array('jpg' => 'jpeg', 'jpeg' => 'jpeg', 'png' => 'png', 'webp' => 'webp', 'gif' => 'gif');

		if (!isset($types[$ext]) || !function_exists('imagecreatetruecolor') || ($types[$ext] == 'webp' && !function_exists('imagewebp'))) {
			return $base . 'image/' . str_replace(' ', '%20', $path);
		}

		$out_ext = $ext == 'gif' ? 'png' : $ext;
		$new = 'cache/tc-blog/' . utf8_substr($path, 0, utf8_strrpos($path, '.')) . '-' . (int)$w . 'x' . (int)$h . '.' . $out_ext;

		if (!is_file(DIR_IMAGE . $new) || filemtime(DIR_IMAGE . $path) > filemtime(DIR_IMAGE . $new)) {
			$size = @getimagesize(DIR_IMAGE . $path);
			$load = 'imagecreatefrom' . $types[$ext];
			$src = $size && function_exists($load) ? @$load(DIR_IMAGE . $path) : false;

			if (!$src) {
				return $base . 'image/' . str_replace(' ', '%20', $path);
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

			$sx = (int)round(($sw - $cw) / 2);
			$sy = (int)round(($sh - $ch) / 2);
			$tw = min($w, $cw);
			$th = (int)round($tw / $ratio);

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

		return $base . 'image/' . str_replace(' ', '%20', $new);
	}

	private function slug($text) {
		$map = array('а' => 'a', 'б' => 'b', 'в' => 'v', 'г' => 'h', 'ґ' => 'g', 'д' => 'd', 'е' => 'e', 'є' => 'ie', 'ж' => 'zh', 'з' => 'z', 'и' => 'y', 'і' => 'i', 'ї' => 'i', 'й' => 'i',
			'к' => 'k', 'л' => 'l', 'м' => 'm', 'н' => 'n', 'о' => 'o', 'п' => 'p', 'р' => 'r', 'с' => 's', 'т' => 't', 'у' => 'u', 'ф' => 'f', 'х' => 'kh', 'ц' => 'ts', 'ч' => 'ch',
			'ш' => 'sh', 'щ' => 'shch', 'ь' => '', 'ю' => 'iu', 'я' => 'ia', 'ы' => 'y', 'э' => 'e', 'ё' => 'io', 'ъ' => '', "'" => '', '’' => '', 'ʼ' => '');
		$text = strtr(mb_strtolower($text), $map);
		$text = preg_replace('/[^a-z0-9]+/', '-', $text);

		return trim(substr($text, 0, 60), '-');
	}
}
