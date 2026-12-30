<?php
/**
 * Tiarecolor — пошук, який розуміє, що мав на увазі покупець.
 * «фанола», «фанолла», «fanolla», «афтщдф» (не та розкладка) → Fanola; «краска» → фарба; «кондиционер» → кондиціонер.
 *
 * Спочатку працює звичайний пошук OpenCart. Лише якщо він нічого не знайшов, запит виправляється:
 *   1) синоніми з налаштувань теми («Каталог і меню» → «Синоніми пошуку»);
 *   2) кожне слово звіряється зі словником магазину (назви товарів, бренди, розділи, теги) — за звучанням і з урахуванням помилок;
 *   3) слова, яких у магазині немає зовсім («купити», «ціна»), відкидаються.
 * Словник кешується і оновлюється сам після зміни товарів.
 */
class ModelExtensionTiarecolorSearch extends Model {
	const MAX_LENGTH = 80;

	private $words = null;
	private $keys = array();

	/** Запит без розмітки й керівних знаків, один пробіл між словами, не довший за 80 символів */
	public function clean($query) {
		$query = html_entity_decode((string)$query, ENT_QUOTES, 'UTF-8');
		$query = strip_tags(str_replace(array('<', '>'), ' ', $query));
		$query = preg_replace('/[\x00-\x1F\x7F{}\[\]\\\\^`|~*%_"«»“”„]+/u', ' ', $query);
		$query = trim(preg_replace('/\s+/u', ' ', (string)$query));

		if (utf8_strlen($query) > self::MAX_LENGTH) {
			$query = trim(utf8_substr($query, 0, self::MAX_LENGTH));
		}

		return preg_match('/[\p{L}\p{N}]/u', $query) ? $query : '';
	}

	/** Запит, за яким є товари: той самий або виправлений. Нічого не знайшли — повертається початковий */
	public function fix($query) {
		$query = $this->clean($query);

		if ($query === '' || $this->total($query)) {
			return $query;
		}

		$text = ' ' . utf8_strtolower($query) . ' ';

		foreach ($this->synonyms() as $from => $to) {
			$text = str_replace(' ' . $from . ' ', ' ' . $to . ' ', $text);
		}

		// крапка й риска між цифрами — частина номера відтінку («7.4», «7/4»), решта розділових знаків ділить слова
		$parts = preg_split('/(?:[\s,;:+()]|(?<!\d)[.\/]|[.\/](?!\d))+/u', trim($text), -1, PREG_SPLIT_NO_EMPTY);
		$parts = $this->brandPairs($parts);
		$skip = array('для', 'з', 'із', 'зі', 'та', 'и', 'с', 'со', 'от', 'від', 'в', 'у', 'на', 'під', 'под', 'до', 'за', 'по', 'the', 'of', 'for', 'and', 'мл', 'ml', 'л', 'г');
		$found = array();

		foreach (array_slice($parts, 0, 8) as $word) {
			if (in_array($word, $skip, true)) {
				continue;
			}

			if (preg_match('/^\d+(?:[.\/\-]\d+)*$/', $word)) {
				$match = $this->total($word) ? $word : '';   // номер відтінку, об'єм, штрихкод — або є, або ні: «схожих» чисел не буває
			} else {
				$match = $this->known($word) ? $word : $this->nearest($word);
			}

			if ($match !== '' && !in_array($match, $found, true)) {
				$found[] = $match;
			}
		}

		if (!$found) {
			return $query;
		}

		// усі слова разом; якщо такого товару немає — прибираємо по одному, починаючи з останнього, а тоді шукаємо окремі слова
		$sets = array($found);

		if (count($found) > 1) {
			for ($i = count($found) - 1; $i >= 0; $i--) {
				$rest = $found;
				unset($rest[$i]);
				$sets[] = array_values($rest);
			}

			foreach ($found as $word) {
				$sets[] = array($word);
			}
		}

		foreach ($sets as $set) {
			$candidate = implode(' ', $set);

			if ($candidate !== '' && $this->total($candidate)) {
				return $candidate;
			}
		}

		return $query;
	}

	/* бренд, написаний на слух двома словами («бі хаір», «би хейр» → be hair; «тиаре колор» → tiarecolor): окремо слова закороткі, тому звіряємо обидва разом */
	private function brandPairs($parts) {
		$brands = array();

		foreach ($this->db->query("SELECT name FROM " . DB_PREFIX . "manufacturer")->rows as $row) {
			$words = preg_split('/[^\p{L}\p{N}]+/u', utf8_strtolower(html_entity_decode($row['name'], ENT_QUOTES, 'UTF-8')), -1, PREG_SPLIT_NO_EMPTY);

			if ($words && count($words) <= 2) {
				$brands[] = $words;
			}
		}

		for ($i = 0; $i < count($parts) - 1; $i++) {
			foreach ($brands as $brand) {
				foreach ($this->keysOf($parts[$i] . $parts[$i + 1]) as $typed) {
					foreach ($this->keysOf(implode('', $brand)) as $name) {
						if (strlen($typed) >= 5 && $this->distance($typed, $name) <= (strlen($name) <= 5 || count($brand) == 1 ? 1 : 2)) {
							array_splice($parts, $i, 2, $brand);
							$i += count($brand) - 1;

							continue 4;
						}
					}
				}
			}
		}

		return $parts;
	}

	private function total($query) {
		$this->load->model('catalog/product');

		return (int)$this->model_catalog_product->getTotalProducts(array('filter_name' => htmlspecialchars($query, ENT_COMPAT, 'UTF-8'), 'filter_tag' => htmlspecialchars($query, ENT_COMPAT, 'UTF-8')));
	}

	/* «як шукають = як на сайті»; довші фрази — першими */
	private function synonyms() {
		$this->load->model('extension/tiarecolor/theme');

		$out = array();

		foreach (preg_split('/\r?\n/', html_entity_decode((string)$this->model_extension_tiarecolor_theme->get('search_synonyms'), ENT_QUOTES, 'UTF-8')) as $line) {
			$pair = explode('=', $line, 2);

			if (count($pair) == 2 && trim($pair[0]) !== '' && trim($pair[1]) !== '') {
				$out[utf8_strtolower(trim($pair[0]))] = utf8_strtolower(trim($pair[1]));
			}
		}

		uksort($out, function ($a, $b) {
			return utf8_strlen($b) - utf8_strlen($a);
		});

		return $out;
	}

	/* ---------- Словник магазину: слово => вага (бренд 4, назва 3, розділ і тег 2, артикул 1) ---------- */
	private function dictionary() {
		if ($this->words !== null) {
			return $this->words;
		}

		$language_id = (int)$this->config->get('config_language_id');
		$key = 'product.tcwords.' . (int)$this->config->get('config_store_id') . '.' . $language_id;
		$words = $this->cache->get($key);

		if (is_array($words)) {
			return $this->words = $words;
		}

		$words = array();
		$add = function ($text, $weight, $min) use (&$words) {
			$text = utf8_strtolower(strip_tags(html_entity_decode((string)$text, ENT_QUOTES, 'UTF-8')));

			foreach (preg_split('/[^\p{L}\p{N}\'’ʼ]+/u', $text, -1, PREG_SPLIT_NO_EMPTY) as $word) {
				if (utf8_strlen($word) >= $min && !preg_match('/^\d+$/', $word) && (!isset($words[$word]) || $words[$word] < $weight)) {
					$words[$word] = $weight;
				}
			}
		};

		foreach ($this->db->query("SELECT name FROM " . DB_PREFIX . "manufacturer")->rows as $row) {
			$add($row['name'], 4, 2);
		}

		foreach ($this->db->query("SELECT pd.name, pd.tag, p.sku, p.model FROM " . DB_PREFIX . "product p JOIN " . DB_PREFIX . "product_description pd ON (pd.product_id = p.product_id AND pd.language_id = '" . $language_id . "') WHERE p.status = '1'")->rows as $row) {
			$add($row['name'], 3, 3);
			$add($row['tag'], 2, 3);
			$add($row['sku'] . ' ' . $row['model'], 1, 3);
		}

		$this->cache->set($key, $words);

		return $this->words = $words;
	}

	/* слово (або його частина) уже є в словнику — виправляти не треба */
	private function known($word) {
		foreach ($this->dictionary() as $known => $weight) {
			if (strpos((string)$known, $word) !== false) {
				return true;
			}
		}

		return false;
	}

	/* найближче слово словника за звучанням; порожньо — нічого схожого */
	private function nearest($word) {
		$length = utf8_strlen($word);

		if ($length < 2) {
			return '';
		}

		// саме слово, а також воно ж, набране в іншій розкладці клавіатури («афтщдф» → fanola)
		$variants = array();

		foreach ($this->keysOf($word) as $key) {
			$variants[$key] = 0;
		}

		foreach ($this->layouts($word) as $typed) {
			if ($this->known($typed) && utf8_strlen($typed) >= 3) {
				return $typed;
			}

			foreach ($this->keysOf($typed) as $key) {
				if (!isset($variants[$key])) {
					$variants[$key] = 1;   // помилок тут допускаємо менше
				}
			}
		}

		$best = '';
		$score = 99;

		foreach ($this->dictionary() as $known => $weight) {
			$known = (string)$known;

			foreach ($this->keysOf($known) as $target) {
				foreach ($variants as $key => $strict) {
					$key = (string)$key;
					$n = strlen($key);
					$t = strlen($target);

					if ($n < 2 || $t < 2) {
						continue;
					}

					if ($key === $target) {
						$s = 0;
					} elseif ($n >= 3 && $t > $n && strpos($target, $key) === 0) {
						$s = 0.4;
					} else {
						$allowed = $n <= 3 ? 0 : ($n <= 5 ? 1 : ($n <= 8 ? 2 : 3));
						$allowed = $strict ? min(1, $allowed) : $allowed;

						if (!$allowed || abs($n - $t) > $allowed) {
							// початок довгого слова з помилкою: «вондир» → «wonder…»
							if ($allowed && $t > $n && $n >= 5) {
								$d = $this->distance($key, substr($target, 0, $n));
								$s = $d <= 1 ? $d + 0.7 : 99;
							} else {
								continue;
							}
						} else {
							$d = $this->distance($key, $target);
							$s = $d <= $allowed ? $d : 99;
						}
					}

					// однаково схожі — перевага брендам і словам з назв
					$s += (4 - $weight) * 0.05 + ($strict ? 0.3 : 0);

					if ($s < $score) {
						$score = $s;
						$best = $known;
					}
				}
			}
		}

		return $score < 90 ? $best : '';
	}

	/* Скільки помилок між словами; дві сусідні літери, переставлені місцями («мсака» → «маска»), — одна помилка, а не дві */
	private function distance($a, $b) {
		$d = levenshtein($a, $b);

		if ($d == 2 && strlen($a) == strlen($b)) {
			$i = strspn($a ^ $b, "\0");

			if (isset($a[$i + 1]) && $a[$i] === $b[$i + 1] && $a[$i + 1] === $b[$i] && substr($a, $i + 2) === substr($b, $i + 2)) {
				return 1;
			}
		}

		return $d;
	}

	/* ---------- Звучання: кирилиця й латиниця → один запис. Англійські слова — і за буквами, і приблизно як читаються (line → «лайн») ---------- */
	private function keysOf($word) {
		if (isset($this->keys[$word])) {
			return $this->keys[$word];
		}

		$out = array();

		if (preg_match('/^[a-z\'’0-9-]+$/', $word)) {
			$spoken = preg_replace(
				array('/igh/', '/ign$/', '/([bcdfghjklmnprstvwxz])i([bcdfgklmnprstvz])e$/', '/([bcdfghjklmnprstvwxz])a([bcdfgklmnprstvz])e$/', '/([bcdfghjklmnprstvwxz])o([bcdfgklmnprstvz])e$/', '/([bcdfghjklmnprstvwxz])u([bcdfgklmnprstvz])e$/', '/ee|ea/', '/oo/', '/ou|ow/', '/air/', '/ay|ai/', '/ey/'),
				array('ai', 'ain', '$1ai$2', '$1ei$2', '$1ou$2', '$1iu$2', 'i', 'u', 'au', 'eir', 'ei', 'ei'),
				$word
			);
			$out[] = $this->latinKey($word);
			$out[] = $this->latinKey($spoken);
		} else {
			$map = array('а' => 'a', 'б' => 'b', 'в' => 'v', 'г' => 'g', 'ґ' => 'g', 'д' => 'd', 'е' => 'e', 'є' => 'e', 'ё' => 'e', 'э' => 'e', 'ж' => '7', 'з' => 'z', 'и' => 'i', 'і' => 'i', 'ї' => 'i', 'й' => 'i', 'ы' => 'i',
				'к' => 'k', 'л' => 'l', 'м' => 'm', 'н' => 'n', 'о' => 'o', 'п' => 'p', 'р' => 'r', 'с' => 's', 'т' => 't', 'у' => 'u', 'ф' => 'f', 'х' => 'h', 'ц' => 'c', 'ч' => '4', 'ш' => '6', 'щ' => '6', 'ь' => '', 'ъ' => '', 'ю' => 'iu', 'я' => 'ia', '\'' => '', '’' => '', 'ʼ' => '');
			$out[] = $this->squeeze(preg_replace('/[^a-z0-9]/', '', strtr($word, $map)));
		}

		return $this->keys[$word] = array_values(array_unique(array_filter($out, 'strlen')));
	}

	private function latinKey($word) {
		$word = preg_replace('/[^a-z0-9]/', '', $word);
		$word = str_replace(array('ph', 'ck', 'sch', 'tch', 'ch', 'sh', 'zh', 'th', 'wh', 'qu', 'tz', 'ts'), array('f', 'k', '6', '4', '4', '6', '7', 't', 'v', 'kv', '#', '#'), $word);
		$word = preg_replace('/c(?=[eiy])/', 's', $word);
		$word = strtr($word, array('c' => 'k', 'q' => 'k', 'x' => 'ks', 'w' => 'v', 'y' => 'i', 'j' => 'i'));

		return $this->squeeze(str_replace('#', 'c', $word));
	}

	// подвоєні літери → одна (fanolla = fanola); дволітерні слова («rr») лишаються як є
	private function squeeze($key) {
		return strlen($key) <= 2 ? $key : preg_replace('/([a-z])\1+/', '$1', $key);
	}

	/* слово, набране не в тій розкладці: українська / російська ↔ англійська */
	private function layouts($word) {
		static $maps = null;

		if ($maps === null) {
			$en = preg_split('//u', "qwertyuiop[]asdfghjkl;'zxcvbnm,.", -1, PREG_SPLIT_NO_EMPTY);
			$uk = preg_split('//u', 'йцукенгшщзхїфівапролджєячсмитьбю', -1, PREG_SPLIT_NO_EMPTY);
			$ru = preg_split('//u', 'йцукенгшщзхъфывапролджэячсмитьбю', -1, PREG_SPLIT_NO_EMPTY);
			$maps = array(array_combine($uk, $en), array_combine($ru, $en), array_combine($en, $uk), array_combine($en, $ru));
		}

		$cyrillic = (bool)preg_match('/\p{Cyrillic}/u', $word);
		$out = array();

		foreach ($cyrillic ? array($maps[0], $maps[1]) : array($maps[2], $maps[3]) as $map) {
			$typed = strtr($word, $map);

			// у слові не повинно лишитися літер іншої абетки й розділових знаків
			if ($typed !== $word && preg_match($cyrillic ? '/^[a-z0-9]+$/' : '/^[\p{Cyrillic}0-9]+$/u', $typed)) {
				$out[] = $typed;
			}
		}

		return array_values(array_unique($out));
	}
}
