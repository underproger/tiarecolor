<?php
/**
 * Tiarecolor — розумний пошук: дані магазину для системи пошуку (system/library/tiarecolor/search.php) і все, що показує вікно підказок:
 * товари, розділи, бренди, сторінки, готові запити, часті запити. Одним і тим самим пошуком користуються вікно підказок, сторінка результатів
 * (theme.php → oneVolumeSql, nameOrder) і лічильники фільтра, тому вони завжди показують те саме.
 * Індекс товарів лежить у кеші й оновлюється сам після зміни товарів або розділів.
 */
class ModelExtensionTiarecolorSearch extends Model {
	const MAX_LENGTH = 80;
	const VERSION = 6;   // змінити, коли змінюється будова індексу
	const READY = 'добірка: ';   // «Готові рішення»: так тег добірки передається пошуку й фільтру замість запиту

	private static $engine = null;
	private static $index = null;
	private static $found = array();

	/** Запит без розмітки й керівних знаків, один пробіл між словами, не довший за 80 символів */
	public function clean($query) {
		$query = html_entity_decode((string)$query, ENT_QUOTES, 'UTF-8');
		$query = strip_tags(str_replace(array('<', '>'), ' ', $query));
		$query = strtr($query, array("и\u{306}" => 'й', "И\u{306}" => 'Й', "і\u{308}" => 'ї', "І\u{308}" => 'Ї', "е\u{308}" => 'ё', "Е\u{308}" => 'Ё'));   // «й» двома знаками — так копіюється з macOS
		$query = preg_replace('/[\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2060}-\x{206F}\x{FE00}-\x{FE0F}\x{FEFF}\x{00AD}]+/u', '', $query);   // невидимі знаки зі скопійованого тексту
		$query = preg_replace('/[^\p{L}\p{N}\p{M}\p{P}\p{Z}+=$№°]+|[\x{10000}-\x{10FFFF}]+/u', ' ', (string)$query);                    // емодзі, стрілки, керівні знаки
		$query = preg_replace('/[\x00-\x1F\x7F\\\\^`|~*_"«»“”„]+/u', ' ', (string)$query);   // дужки й кома — це «х», «ї», «б» в іншій розкладці
		$query = trim(preg_replace('/\s+/u', ' ', (string)$query));

		if (utf8_strlen($query) > self::MAX_LENGTH) {
			$query = trim(utf8_substr($query, 0, self::MAX_LENGTH));
		}

		return preg_match('/[\p{L}\p{N}]/u', $query) ? $query : '';
	}

	/** Результат пошуку: ids — товари від найдоречнішого, fixed — за яким запитом показано (якщо не за введеним), решта — у TiarecolorSearch::find */
	public function find($query) {
		$ready = $this->ready($query);
		$query = $ready ? self::READY . implode('|', $ready) : $this->clean($query);

		if (!isset(self::$found[$query])) {
			$empty = array('ids' => array(), 'fixed' => '', 'marks' => array(), 'code' => false, 'exact' => false, 'number' => false, 'lost' => false, 'weak' => false, 'parts' => array());

			if ($query === '') {
				self::$found[$query] = $empty;
			} elseif ($ready) {
				self::$found[$query] = array_merge($empty, array('ids' => $this->tagged($ready[0], $ready[1])));
			} else {
				self::$found[$query] = $this->engine()->find($query);
			}
		}

		return self::$found[$query];
	}

	/* ====================================================================== Готові рішення */
	/** Добірка (і розділ у ній) словами для пошуку й фільтра: «добірка: сухе волосся, розділ 59» */
	public function readyQuery($tag, $category_id = 0) {
		return self::READY . $tag . ($category_id ? ', розділ ' . (int)$category_id : '');
	}

	/** Зворотне до readyQuery: array(тег, номер розділу); звичайний запит — порожній масив */
	public function ready($query) {
		$query = trim(html_entity_decode((string)$query, ENT_QUOTES, 'UTF-8'));

		return preg_match('/^' . preg_quote(trim(self::READY), '/') . '\s*(\S.*?)(?:, розділ (\d+))?$/iu', $query, $match) ? array(trim($match[1]), isset($match[2]) ? (int)$match[2] : 0) : array();
	}

	/** Адреси добірки: замість службового запиту (search=добірка…) — звичайне ?tag=сухе волосся */
	public function readyLinks($html) {
		return preg_replace_callback('/([?&;])search=([^&"\'\s<>]*)/', function ($match) {
			$ready = $this->ready(rawurldecode(str_replace('+', ' ', $match[2])));

			return $ready ? $match[1] . 'tag=' . rawurlencode($ready[0]) . ($ready[1] ? '&rozdil=' . $ready[1] : '') : $match[0];
		}, (string)$html);
	}

	/** Товари добірки й те, у яких вони розділах: all — усі, sections — номер розділу (з вкладеними) → товари */
	public function readySections($tag) {
		$ids = $this->tagged($tag);
		$out = array();

		foreach ($ids ? $this->db->query("SELECT DISTINCT cp.path_id, p2c.product_id FROM " . DB_PREFIX . "product_to_category p2c JOIN " . DB_PREFIX . "category_path cp ON (cp.category_id = p2c.category_id) WHERE p2c.product_id IN (" . implode(',', $ids) . ")")->rows : array() as $row) {
			$out[(int)$row['path_id']][] = (int)$row['product_id'];
		}

		return array('all' => $ids, 'sections' => $out);
	}

	/* Товари добірки: у тегах товару є всі слова (те саме правило, що в OpenCart для ?tag=) */
	private function tagged($tag, $category_id = 0) {
		$where = '';

		foreach (array_slice(preg_split('/\s+/u', trim($tag)), 0, 10) as $word) {
			$where .= " AND pd.tag LIKE '%" . $this->db->escape(addcslashes($word, '%_\\')) . "%'";
		}

		if ($category_id) {
			$where .= " AND EXISTS (SELECT 1 FROM " . DB_PREFIX . "product_to_category p2c JOIN " . DB_PREFIX . "category_path cp ON (cp.category_id = p2c.category_id) WHERE p2c.product_id = p.product_id AND cp.path_id = '" . (int)$category_id . "')";
		}

		return array_map('intval', array_column($this->db->query("SELECT p.product_id FROM " . DB_PREFIX . "product p JOIN " . DB_PREFIX . "product_description pd ON (pd.product_id = p.product_id AND pd.language_id = '" . (int)$this->config->get('config_language_id') . "') WHERE p.status = '1' AND p.date_available <= NOW()" . $where . " ORDER BY (p.price <= 0), p.sort_order, LCASE(pd.name), p.product_id")->rows, 'product_id'));
	}

	public function engine() {
		if (self::$engine === null) {
			require_once(DIR_SYSTEM . 'library/tiarecolor/search.php');
			$this->load->model('extension/tiarecolor/theme');
			self::$engine = new TiarecolorSearch($this->index(), $this->model_extension_tiarecolor_theme->get('search_synonyms'));
		}

		return self::$engine;
	}

	/* ====================================================================== Індекс */
	private function index() {
		if (self::$index !== null) {
			return self::$index;
		}

		$language_id = (int)$this->config->get('config_language_id');
		$key = 'product.tcsearch' . self::VERSION . '.' . (int)$this->config->get('config_store_id') . '.' . $language_id . '.' . $this->model_extension_tiarecolor_theme->searchMark();
		$index = $this->cache->get($key);

		if (!is_array($index) || !isset($index['words'])) {
			$index = TiarecolorSearch::build($this->rows($language_id));
			$index['brands'] = $this->brandRows();
			$index['pages'] = $this->pageRows($language_id);
			$about = array();

			foreach ($index['pages'] as $page) {
				if ($page[0] != 'blog/article') {
					$about[] = $page[2] . ' ' . $page[3];
				}
			}

			$index['about'] = TiarecolorSearch::about($about);
			$this->cache->set($key, $index);
		}

		return self::$index = $index;
	}

	private function rows($language_id) {
		$m = $this->model_extension_tiarecolor_theme;
		$store_id = (int)$this->config->get('config_store_id');
		list($volumes, $shades) = $m->families();
		$hits = array_flip(array_map('intval', (array)$m->get('hits')));

		// розділи товару: назви (свої й батьківського розділу)
		$names = $parents = array();

		foreach ($this->db->query("SELECT c.category_id, c.parent_id, cd.name FROM " . DB_PREFIX . "category c JOIN " . DB_PREFIX . "category_description cd ON (cd.category_id = c.category_id AND cd.language_id = '" . $language_id . "') WHERE c.status = '1'")->rows as $row) {
			$names[(int)$row['category_id']] = $row['name'];
			$parents[(int)$row['category_id']] = (int)$row['parent_id'];
		}

		$cats = array();

		foreach ($this->db->query("SELECT product_id, category_id FROM " . DB_PREFIX . "product_to_category")->rows as $row) {
			$cats[(int)$row['product_id']][] = (int)$row['category_id'];
		}

		// характеристики: лінійка, тип волосся, ефект, короткий опис
		$fields = array('line' => array(), 'type' => array(), 'lead' => array());

		foreach ($this->db->query("SELECT pa.product_id, pa.text, ad.name FROM " . DB_PREFIX . "product_attribute pa JOIN " . DB_PREFIX . "attribute_description ad ON (ad.attribute_id = pa.attribute_id AND ad.language_id = pa.language_id) WHERE pa.language_id = '" . $language_id . "' AND (ad.name IN ('Лінійка', 'Тип волосся', 'Ефект') OR ad.name LIKE 'Короткий опис%')")->rows as $row) {
			$field = $row['name'] == 'Лінійка' ? 'line' : (strpos($row['name'], 'Короткий') === 0 ? 'lead' : 'type');
			$id = (int)$row['product_id'];
			$fields[$field][$id] = (isset($fields[$field][$id]) ? $fields[$field][$id] . ' ' : '') . $row['text'];
		}

		// штрихкоди відтінків і об'ємів
		$codes = array();

		if ($this->db->query("SHOW TABLES LIKE '" . DB_PREFIX . "tiarecolor_unit'")->num_rows) {
			foreach ($this->db->query("SELECT product_id, ean FROM `" . DB_PREFIX . "tiarecolor_unit` WHERE ean <> ''")->rows as $row) {
				$codes[(int)$row['product_id']][] = $row['ean'];
			}
		}

		// що купують і дивляться
		$sold = array();

		foreach ($this->db->query("SELECT op.product_id, SUM(op.quantity) AS total FROM " . DB_PREFIX . "order_product op JOIN `" . DB_PREFIX . "order` o ON (o.order_id = op.order_id AND o.order_status_id > '0') GROUP BY op.product_id")->rows as $row) {
			$sold[(int)$row['product_id']] = (int)$row['total'];
		}

		// відтінки, задані варіантами товару
		$options = array();

		foreach ($this->db->query("SELECT pov.product_id, ovd.name FROM " . DB_PREFIX . "product_option_value pov JOIN " . DB_PREFIX . "option_value_description ovd ON (ovd.option_value_id = pov.option_value_id AND ovd.language_id = '" . $language_id . "')")->rows as $row) {
			$options[(int)$row['product_id']] = (isset($options[(int)$row['product_id']]) ? $options[(int)$row['product_id']] . ' ' : '') . $row['name'];
		}

		$sql = "SELECT p.product_id, p.model, p.sku, p.ean, p.mpn, p.price, p.quantity, p.image, p.viewed, pd.name, pd.tag, m.name AS brand FROM " . DB_PREFIX . "product p JOIN " . DB_PREFIX . "product_description pd ON (pd.product_id = p.product_id AND pd.language_id = '" . $language_id . "') JOIN " . DB_PREFIX . "product_to_store p2s ON (p2s.product_id = p.product_id AND p2s.store_id = '" . $store_id . "') LEFT JOIN " . DB_PREFIX . "manufacturer m ON (m.manufacturer_id = p.manufacturer_id) WHERE p.status = '1' AND p.date_available <= NOW()";
		$out = array();

		foreach ($this->db->query($sql . " ORDER BY " . $m->nameOrder("p.sort_order ASC, LCASE(pd.name) ASC"))->rows as $row) {
			$id = (int)$row['product_id'];
			$own = $upper = array();

			foreach (isset($cats[$id]) ? $cats[$id] : array() as $category_id) {
				if (!isset($names[$category_id])) {
					continue;
				}

				if ($parents[$category_id]) {
					$own[] = $names[$category_id];
				}

				for ($up = $category_id, $n = 0; $up && isset($names[$up]) && $n < 5; $up = $parents[$up], $n++) {
					if (!$parents[$up]) {
						$upper[] = $names[$up];
					}
				}
			}

			$list = isset($codes[$id]) ? $codes[$id] : array();

			foreach (array('sku', 'model', 'ean', 'mpn') as $field) {
				// артикул, складений автоматично з назви, покупець не бачить — шукати за ним нема сенсу
				if ($row[$field] !== '' && ($field == 'sku' || preg_match('/\d{3,}/', $row[$field])) && ($field != 'model' || !$m->autoCode($row['model'], $row['name']))) {
					$list[] = $row[$field];
				}
			}

			$out[] = array(
				'id'      => $id,
				'name'    => $row['name'] . (isset($options[$id]) ? ' ' . $options[$id] : ''),
				'brand'   => (string)$row['brand'],
				'line'    => isset($fields['line'][$id]) ? $fields['line'][$id] : '',
				'cats'    => implode(' ', array_unique($own)),
				'parents' => implode(' ', array_unique($upper)),
				'tags'    => $row['tag'],
				'type'    => isset($fields['type'][$id]) ? $fields['type'][$id] : '',
				'lead'    => isset($fields['lead'][$id]) ? $fields['lead'][$id] : '',
				'codes'   => array_values(array_unique(array_map(function ($code) { return preg_replace('/[^\p{L}\d]/u', '', utf8_strtolower($code)); }, $list))),
				'volumes' => isset($volumes[$id]) ? (string)$volumes[$id] : '',
				'shades'  => isset($shades[$id]) ? (string)$shades[$id] : '',
				'last'    => (float)$row['price'] <= 0,
				'rank'    => ((int)$row['quantity'] > 0 ? 2 : 0) + ($row['image'] !== '' && is_file(DIR_IMAGE . $row['image']) ? 1 : 0) + (isset($hits[$id]) ? 0.5 : 0) + min(2, log10(1 + (int)$row['viewed'] + 20 * (isset($sold[$id]) ? $sold[$id] : 0)) / 2)
			);
		}

		return $out;
	}

	/* [id, назва, скільки товарів] — від найбільшого */
	private function brandRows() {
		$out = array();

		foreach ($this->db->query("SELECT m.manufacturer_id, m.name, COUNT(*) AS total FROM " . DB_PREFIX . "manufacturer m JOIN " . DB_PREFIX . "product p ON (p.manufacturer_id = m.manufacturer_id AND p.status = '1' AND p.date_available <= NOW()) JOIN " . DB_PREFIX . "product_to_store p2s ON (p2s.product_id = p.product_id AND p2s.store_id = '" . (int)$this->config->get('config_store_id') . "') GROUP BY m.manufacturer_id, m.name ORDER BY total DESC")->rows as $row) {
			$out[] = array((int)$row['manufacturer_id'], $row['name'], (int)$row['total']);
		}

		return $out;
	}

	/* Сторінки й статті: [адреса (маршрут, параметри), назва, додаткові слова] */
	private function pageRows($language_id) {
		$out = array();
		$store_id = (int)$this->config->get('config_store_id');
		$words = require(DIR_SYSTEM . 'library/tiarecolor/search_words.php');
		$info = array_flip(array_map('intval', (array)$this->model_extension_tiarecolor_theme->get('info')));

		foreach ($this->db->query("SELECT i.information_id, id.title FROM " . DB_PREFIX . "information i JOIN " . DB_PREFIX . "information_description id ON (id.information_id = i.information_id AND id.language_id = '" . $language_id . "') JOIN " . DB_PREFIX . "information_to_store i2s ON (i2s.information_id = i.information_id AND i2s.store_id = '" . $store_id . "') WHERE i.status = '1' ORDER BY i.sort_order, i.information_id")->rows as $row) {
			$key = isset($info[(int)$row['information_id']]) ? $info[(int)$row['information_id']] : '';
			$out[] = array('information/information', 'information_id=' . (int)$row['information_id'], $row['title'], isset($words['pages'][$key]) ? $words['pages'][$key] : '');
		}

		foreach (array('contact' => array('information/contact', 'Контакти'), 'special' => array('product/special', 'Акції'), 'latest' => array('extension/tiarecolor/products/latest', 'Новинки'), 'hits' => array('extension/tiarecolor/products/hits', 'Бестселери'), 'brands' => array('product/manufacturer', 'Бренди'), 'voucher' => array('account/voucher', 'Подарункові сертифікати')) as $key => $page) {
			$out[] = array($page[0], '', $page[1], $words['pages'][$key]);
		}

		if ($this->db->query("SHOW TABLES LIKE '" . DB_PREFIX . "article_description'")->num_rows) {
			foreach ($this->db->query("SELECT a.article_id, ad.name FROM " . DB_PREFIX . "article a JOIN " . DB_PREFIX . "article_description ad ON (ad.article_id = a.article_id AND ad.language_id = '" . $language_id . "') WHERE a.status = '1' ORDER BY a.sort_order, a.date_added DESC LIMIT 500")->rows as $row) {
				$out[] = array('blog/article', 'article_id=' . (int)$row['article_id'], $row['name'], '');
			}
		}

		return $out;
	}

	/* ====================================================================== Вікно підказок */

	/** Усе для вікна підказок: $typed — що введено просто зараз (порожньо — часті запити) */
	public function panel($typed) {
		$query = $this->clean($typed);
		$data = array('query' => htmlspecialchars($query, ENT_QUOTES, 'UTF-8'), 'save' => '', 'fixed' => '', 'lost' => false, 'total' => 0, 'all' => '', 'ideas' => array(), 'cats' => array(), 'brands' => array(), 'ready' => array(), 'pages' => array(), 'goods' => array(), 'popular' => array());

		// одна літера — ще не запит (цифра — уже рівень відтінку)
		if ($query === '' || (utf8_strlen($query) < 2 && !preg_match('/\d/', $query))) {
			$data['popular'] = $this->popular();

			return $data;
		}

		$engine = $this->engine();
		$found = $this->find($query);
		// пробіл наприкінці означає, що слово дописане
		$ideas = $engine->ideas($found, $query . (preg_match('/\s$/u', (string)$typed) ? ' ' : ''));

		foreach ($ideas as $idea) {
			$data['ideas'][] = array('html' => $this->tail($idea, $query), 'href' => $this->href($idea), 'text' => htmlspecialchars($idea, ENT_QUOTES, 'UTF-8'));
		}

		$data['total'] = count($found['ids']);
		$data['fixed'] = htmlspecialchars($found['fixed'], ENT_QUOTES, 'UTF-8');
		$data['lost'] = $found['lost'];
		$data['all'] = $this->href($query);

		// що запам'ятати в історії: недописане «шамп» — як «шампунь»
		$data['save'] = $found['ids'] ? ($found['fixed'] !== '' ? $found['fixed'] : ($ideas && utf8_strpos(utf8_strtolower($ideas[0]), utf8_strtolower($query)) === 0 && strpos($ideas[0], ' ') === false ? $ideas[0] : $query)) : '';
		$data['save'] = htmlspecialchars($data['save'], ENT_QUOTES, 'UTF-8');

		$data = $this->places($found['parts'], !$found['number']) + $data;

		foreach ($this->pick($found) as $id) {
			$row = $this->row($id, $found);

			if ($row) {
				$data['goods'][] = $row;
			}
		}

		if (!$data['goods']) {
			$data['popular'] = $this->popular();
		}

		return $data;
	}

	/** Адреса сторінки результатів для запиту */
	public function href($query) {
		return $this->url->link('product/search', 'search=' . urlencode(html_entity_decode($query, ENT_QUOTES, 'UTF-8')));
	}

	/* Готовий запит: жирним — те, що додається до введеного */
	private function tail($idea, $query) {
		$rest = utf8_strpos(utf8_strtolower($idea), utf8_strtolower($query)) === 0 ? utf8_substr($idea, utf8_strlen($query)) : '';

		if ($rest === '' || utf8_strlen($query) >= utf8_strlen($idea)) {
			return htmlspecialchars($idea, ENT_QUOTES, 'UTF-8');
		}

		return htmlspecialchars(utf8_substr($idea, 0, utf8_strlen($query)), ENT_QUOTES, 'UTF-8') . '<b>' . htmlspecialchars($rest, ENT_QUOTES, 'UTF-8') . '</b>';
	}

	/** Розділи, бренди, готові рішення, сторінки й статті, що відповідають запиту. $articles = false — без статей: у запиті номер відтінку чи об'єм */
	public function places($parts, $articles = true) {
		$engine = $this->engine();
		$m = $this->model_extension_tiarecolor_theme;
		$cats = $brands = $ready = $pages = array();

		if (!$parts) {
			return array();
		}

		foreach ($m->categories() as $category) {
			foreach (array_merge(array($category + array('parent' => '')), array_map(function ($child) use ($category) { return $child + array('parent' => $category['name']); }, $category['children'])) as $row) {
				if ($row['total'] && ($score = $engine->fits($row['name'], $parts))) {
					$cats[] = array('name' => $row['name'], 'parent' => $row['parent'], 'href' => $row['href'], 'total' => (int)$row['total'], 'score' => $score);
				}
			}
		}

		$index = $this->index();

		foreach ($index['brands'] as $brand) {
			if ($score = $engine->fits($brand[1], $parts)) {
				$brands[] = array('name' => $brand[1], 'href' => $this->url->link('product/manufacturer/info', 'manufacturer_id=' . $brand[0]), 'total' => $brand[2], 'score' => $score);
			}
		}

		foreach ((array)$m->get('ready') as $item) {
			if (!empty($item['name']) && !empty($item['tag']) && ($score = $engine->fits($item['name'], $parts))) {
				$ready[] = array('name' => $item['name'], 'href' => $this->url->link('product/search', 'tag=' . urlencode(html_entity_decode($item['tag'], ENT_QUOTES, 'UTF-8'))), 'score' => $score);
			}
		}

		foreach ($index['pages'] as $page) {
			if ($score = $engine->fits($page[2], $parts, $page[3])) {
				$article = $page[0] == 'blog/article';

				// стаття — лише коли в її назві є весь запит
				if (!$article || ($articles && $score >= 1)) {
					$pages[] = array('name' => $page[2], 'href' => $this->url->link($page[0], $page[1], strpos($page[0], 'account/') === 0), 'article' => $article, 'score' => $score + ($article ? 0 : 1));
				}
			}
		}

		$sort = function ($a, $b) {
			return $a['score'] == $b['score'] ? (isset($b['total']) ? $b['total'] - $a['total'] : 0) : ($b['score'] > $a['score'] ? 1 : -1);
		};

		usort($cats, $sort);
		usort($brands, $sort);
		usort($ready, $sort);
		usort($pages, $sort);

		return array('cats' => array_slice($cats, 0, 4), 'brands' => array_slice($brands, 0, 2), 'ready' => array_slice($ready, 0, 2), 'pages' => array_slice($pages, 0, 2));
	}

	/* Які зі знайдених товарів показати у вікні: по одному з кожного засобу, щоб не було шести об'ємів чи відтінків поспіль; запит із номером відтінку або
	   об'ємом — як є. Місця лишилися — решта за порядком */
	private function pick($found, $limit = 6) {
		$ids = $found['ids'];

		if (count($ids) <= $limit || $found['number'] || $found['code']) {
			return array_slice($ids, 0, $limit);
		}

		$index = $this->index();
		$place = array_flip($index['ids']);
		$first = $rest = $seen = array();

		foreach (array_slice($ids, 0, 400) as $id) {
			$n = $place[$id];
			$same = false;

			foreach (array('volumes', 'shades') as $key) {
				if (isset($index[$key][$n])) {
					$same = $same || isset($seen[$key . $index[$key][$n]]);
					$seen[$key . $index[$key][$n]] = true;
				}
			}

			if ($same) {
				$rest[] = $id;
			} else {
				$first[] = $id;
			}

			if (count($first) >= $limit) {
				break;
			}
		}

		return array_slice(array_merge($first, $rest), 0, $limit);
	}

	/* Рядок товару: ті самі назва, ціна й наявність, що й на картці каталогу */
	private function row($product_id, $found) {
		$m = $this->model_extension_tiarecolor_theme;
		$this->load->model('catalog/product');
		$product = $this->model_catalog_product->getProduct($product_id);

		if (!$product) {
			return array();
		}

		$card = $m->cardData($product);
		$index = $this->index();
		$n = array_search($product_id, $index['ids']);
		$shades = !$found['number'] && !$found['code'] && isset($index['shades'][$n]) ? count(array_keys($index['shades'], $index['shades'][$n])) : 0;
		$volume = '';

		foreach ($card['volumes'] as $row) {
			if ($row['active']) {
				$volume = $row['text'];
			}
		}

		list($w, $h) = $m->imageSize('cart');

		return array(
			'product_id' => $card['product_id'],
			'href'       => $card['href'],
			'name'       => $card['name'],
			'title'      => TiarecolorSearch::mark($card['title'], $found['marks']),
			'brand'      => TiarecolorSearch::mark($card['brand'], $found['marks']),
			'volume'     => $volume,
			'shades'     => $shades > 1 ? $shades . ' ' . $m->plural($shades, 'відтінок', 'відтінки', 'відтінків') : '',
			'thumb'      => $m->photo($m->image($product_id, $product['image']), $w, $h),
			'swatch'     => $card['swatch'],
			'price'      => $card['price'],
			'special'    => $card['special'],
			'from'       => $card['from'],
			'master'     => $card['master'],
			'in_stock'   => $card['in_stock'],
			'ask'        => $card['ask'] !== '',
			'stock'      => $card['stock'],
			'options'    => $card['has_options']
		);
	}

	/* ====================================================================== Що шукають */

	/** Часті запити: список із налаштувань теми, інакше — справжня статистика, а поки її немає — бренди й найбільші групи засобів магазину */
	public function popular($limit = 8) {
		$this->engine();
		$m = $this->model_extension_tiarecolor_theme;
		$list = array();

		foreach (preg_split('/\r?\n/', html_entity_decode((string)$m->get('search_popular'), ENT_QUOTES, 'UTF-8')) as $line) {
			if (trim($line) !== '') {
				$list[] = trim($line);
			}
		}

		if (!$list) {
			$key = 'product.tcpopular.' . (int)$this->config->get('config_store_id') . '.' . $m->searchMark();
			$list = $this->cache->get($key);

			if (!is_array($list)) {
				$list = $this->frequent($limit);
				$this->cache->set($key, $list);
			}
		}

		$out = array();

		foreach (array_slice($list, 0, $limit) as $text) {
			$out[] = array('text' => htmlspecialchars($text, ENT_QUOTES, 'UTF-8'), 'href' => $this->href($text));
		}

		return $out;
	}

	private function frequent($limit) {
		$list = array();

		// запити покупців за два місяці — лише такі, за якими є товари і в яких усі слова знайдено: стороннє слово сюди не потрапить
		if ($this->table()) {
			foreach ($this->db->query("SELECT IF(fixed <> '', fixed, query) AS text, SUM(times) AS total FROM `" . DB_PREFIX . "tiarecolor_search` WHERE day > DATE_SUB(CURDATE(), INTERVAL 60 DAY) AND found > '0' GROUP BY text HAVING total >= 5 ORDER BY total DESC LIMIT 30")->rows as $row) {
				$found = $this->find($row['text']);

				if ($found['ids'] && !$found['lost'] && !$found['weak'] && !$found['code'] && $found['fixed'] === '' && count($list) < $limit) {
					$list[] = $row['text'];
				}
			}
		}

		$index = $this->index();
		$types = array_count_values(array_filter($index['type']));
		arsort($types);
		$types = array_keys($types);
		$brands = array_map(function ($row) { return preg_replace('/ Cosmetics$/', '', html_entity_decode($row[1], ENT_QUOTES, 'UTF-8')); }, $index['brands']);

		for ($i = 0; $i < $limit && count($list) < $limit; $i++) {
			foreach (array($types, $brands) as $names) {
				if (isset($names[$i]) && count($list) < $limit && !in_array(utf8_strtolower($names[$i]), array_map('utf8_strtolower', $list), true)) {
					$list[] = $names[$i];
				}
			}
		}

		return $list;
	}

	private function table() {
		static $ready = null;

		if ($ready === null) {
			$ready = (bool)$this->db->query("SHOW TABLES LIKE '" . DB_PREFIX . "tiarecolor_search'")->num_rows;
		}

		return $ready;
	}

	/**
	 * Статистика для сторінки «Пошук на сайті» в адмінці: скільки разів за день шукали й чи знайшли. Без адрес, імен і акаунтів покупців.
	 * Той самий запит від одного відвідувача рахується раз на пів години; роботи не рахуються.
	 * $click: 1 — відкрив щось із підказок; 2 — відкрив із підказок сторінку результатів, пошук порахує вона (обидва запити йдуть одночасно).
	 */
	public function log($typed, $click = 0) {
		$query = utf8_strtolower($this->clean($typed));
		$agent = isset($this->request->server['HTTP_USER_AGENT']) ? $this->request->server['HTTP_USER_AGENT'] : '';

		if (utf8_strlen($query) < 2 || !$this->table() || $agent === '' || preg_match('/bot|crawl|spider|slurp|preview|monitor|curl|wget|python|headless/i', $agent) || preg_match('#https?:|www\.|\.(com|net|ru|xyz|top)\b#i', $query)) {
			return;
		}

		// пошта чи телефон, введені сюди помилково, у статистику не потрапляють
		if (strpos($query, '@') !== false || preg_match('/^\+?(?:38)?0\d{9}$/', preg_replace('/[\s()\-]/', '', $query))) {
			return;
		}

		$seen = isset($this->session->data['tc_searched']) ? (array)$this->session->data['tc_searched'] : array();
		$key = md5($query);
		$again = isset($seen[$key]) && $seen[$key] > time() - 1800;

		if ($again && !$click) {
			return;
		}

		// не більше 60 різних запитів від одного відвідувача за пів години
		$seen = array_filter($seen, function ($time) { return $time > time() - 1800; });

		if (!$again && count($seen) >= 60) {
			return;
		}

		// і не більше 3000 різних запитів за день з усього сайту: сміттєві запити не роздмухують базу
		if ($this->db->query("SELECT COUNT(*) AS n FROM `" . DB_PREFIX . "tiarecolor_search` WHERE day = CURDATE()")->row['n'] >= 3000 && !$this->db->query("SELECT 1 FROM `" . DB_PREFIX . "tiarecolor_search` WHERE day = CURDATE() AND query = '" . $this->db->escape($query) . "'")->num_rows) {
			return;
		}

		if ($click != 2) {
			$seen[$key] = isset($seen[$key]) ? $seen[$key] : time();
			$this->session->data['tc_searched'] = $seen;
		}

		$found = $this->find($query);
		$fixed = utf8_strtolower($found['fixed']);
		// «доставка», «контакти»: товарів немає, але сторінку магазину показали — це не «не знайшли»
		$lost = $found['ids'] ? (int)$found['lost'] : (array_filter($this->places($found['parts'])) ? 0 : 1);

		$this->db->query("INSERT INTO `" . DB_PREFIX . "tiarecolor_search` SET day = CURDATE(), query = '" . $this->db->escape($query) . "', fixed = '" . $this->db->escape($fixed) . "', found = '" . ($found['lost'] && $fixed === '' ? 0 : count($found['ids'])) . "', lost = '" . $lost . "', times = '" . ($again || $click == 2 ? 0 : 1) . "', clicks = '" . ($click ? 1 : 0) . "', date_modified = NOW() ON DUPLICATE KEY UPDATE fixed = VALUES(fixed), found = VALUES(found), lost = VALUES(lost), times = times + VALUES(times), clicks = clicks + VALUES(clicks), date_modified = NOW()");

		if (mt_rand(1, 200) == 1) {
			$this->db->query("DELETE FROM `" . DB_PREFIX . "tiarecolor_search` WHERE day < DATE_SUB(CURDATE(), INTERVAL 1 YEAR)");
		}
	}
}
