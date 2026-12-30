<?php
/**
 * Tiarecolor — розумний пошук: як порівнюються слова, індекс товарів і розбір запиту.
 * Тут самі лише масиви — без бази й OpenCart (рядки для індексу готує catalog/model/extension/tiarecolor/search.php).
 *
 * Що розуміє пошук:
 *   - форми слів і дві мови: «маски», «маску», «маской» → маска; «кондиционер» → кондиціонер (fold + stem);
 *   - слова професіоналів: «оксид», «окислювач» → окисник; «краска» → фарба (словник search_words.php і «Словник пошуку» в адмінці);
 *   - бренди на слух і не в тій розкладці: «фанола», «афтщдф» → Fanola; «бихеир» → Be Hair;
 *   - помилки в словах: «мсака», «шамуннь»; злиті й розірвані слова: «noyellow», «color zoom»;
 *   - номери відтінків «7.4» = «7/4» = «7,4» = «7-4»; об'єм «1л» = «1000 мл»; окисник «6%» = «20 vol»; артикул і штрихкод.
 * Товар підходить, якщо в ньому є кожне слово запиту: у назві, бренді, лінійці, розділі, тегах, типі волосся. Немає жодного такого — шукаємо
 * в коротких описах, а тоді без найменш важливого слова (і чесно кажемо, за яким запитом показано результати).
 */
class TiarecolorSearch {
	// де знайдено слово: позначка => вага
	const HEAD = 1;      // тип засобу в назві: «Маска …», «Шампунь …»
	const NAME = 2;
	const BRAND = 4;
	const CAT = 8;
	const LINE = 16;
	const TAG = 32;
	const TYPE = 64;     // тип волосся, ефект
	const PARENT = 128;  // розділ верхнього рівня
	const LEAD = 256;    // короткий опис
	const ALSO = 512;    // тип засобу, але не перше слово: «Освітлюючий порошок», «Мус-кондиціонер»

	private static $weights = array(self::HEAD => 14, self::ALSO => 12, self::NAME => 10, self::BRAND => 10, self::CAT => 8, self::LINE => 7, self::TAG => 5, self::TYPE => 4, self::PARENT => 4, self::LEAD => 2);
	private static $folds = array();
	private static $sounds = array();

	private $index;
	private $synonyms;   // слово (основа) => [початки слів, які означають те саме]
	private $phrases;    // словосполучення => чим його замінити

	public function __construct($index, $custom = '') {
		$this->index = $index;
		$this->synonyms = $this->phrases = array();
		$words = require(__DIR__ . '/search_words.php');

		foreach ($words['groups'] as $line) {
			$this->group(preg_split('/\s*,\s*/u', trim($line), -1, PREG_SPLIT_NO_EMPTY));
		}

		foreach ($words['phrases'] as $from => $to) {
			$this->phrases[self::plain($from)] = self::plain($to);
		}

		// «Словник пошуку» з налаштувань: «як шукають = як написано на сайті»
		foreach (preg_split('/\r?\n/', html_entity_decode((string)$custom, ENT_QUOTES, 'UTF-8')) as $line) {
			$pair = array_map('trim', explode('=', $line, 2));

			if (count($pair) == 2 && $pair[0] !== '' && $pair[1] !== '') {
				if (count(self::tokens($pair[0])) > 1 || count(self::tokens($pair[1])) > 1) {
					$this->phrases[self::plain($pair[0])] = self::plain($pair[1]);
				} else {
					$this->synonym($pair[0], $pair[1] . '*');
				}
			}
		}

		// довші словосполучення — першими
		uksort($this->phrases, function ($a, $b) { return strlen($b) - strlen($a); });
	}

	/* Слова однієї групи означають те саме; «слово*» — будь-яке слово, що так починається; слова після «>» лише впізнаються, самі в результати не додаються */
	private function group($list) {
		$known = array();
		$all = array();

		foreach ($list as $word) {
			$only = $word[0] === '>';
			$word = ltrim($word, '> ');
			$all[] = $word;

			if (!$only) {
				$known[] = $word;
			}
		}

		foreach ($all as $from) {
			foreach ($known as $to) {
				if ($from !== $to) {
					$this->synonym($from, $to);
				}
			}
		}
	}

	private function synonym($from, $to) {
		$open = substr($from, -1) === '*';
		$key = ($open ? '*' : '') . self::stem(self::fold(rtrim($from, '*')));
		$end = substr($to, -1) === '*';
		$word = self::fold(rtrim($to, '*'));
		$this->synonyms[$key][$end ? $word . '*' : self::stem($word)] = true;
	}

	/* ====================================================================== Слова */

	/** Одне слово → вигляд для порівняння: українське й російське написання збігаються, подвоєні літери — одна */
	public static function fold($word) {
		if (isset(self::$folds[$word])) {
			return self::$folds[$word];
		}

		$out = str_replace(array('ьйо', 'йо'), array('ьо', 'е'), mb_strtolower($word, 'UTF-8'));
		$out = strtr($out, array('\'' => '', '’' => '', 'ʼ' => '', '`' => '', '´' => '', 'ь' => '', 'ъ' => '', 'і' => 'и', 'ї' => 'и', 'ы' => 'и', 'є' => 'е', 'ё' => 'е', 'э' => 'е', 'ґ' => 'г',
			'é' => 'e', 'è' => 'e', 'à' => 'a', 'ò' => 'o', 'ù' => 'u', 'ì' => 'i', 'ö' => 'o', 'ü' => 'u'));

		if (mb_strlen($out, 'UTF-8') > 2) {
			$out = preg_replace('/(\p{L})\1+/u', '$1', $out);
		}

		return self::$folds[$word] = $out;
	}

	/** Основа слова без закінчення (слово вже після fold) */
	public static function stem($word) {
		static $endings = array('ями', 'ами', 'ими', 'ого', 'ому', 'его', 'ему', 'ови', 'еви', 'ием', 'ией',
			'ий', 'ой', 'ей', 'ая', 'яя', 'ое', 'ее', 'ие', 'их', 'им', 'ам', 'ям', 'ом', 'ем', 'ах', 'ях', 'ив', 'ев', 'ов', 'ою', 'ею', 'ои', 'ия', 'ии', 'ию',
			'а', 'я', 'о', 'е', 'у', 'ю', 'и', 'й');

		$length = mb_strlen($word, 'UTF-8');

		if ($length < 4) {
			return $word;
		}

		if (preg_match('/^[a-z]+$/', $word)) {
			return $length > 4 && substr($word, -1) === 's' ? substr($word, 0, -1) : $word;
		}

		foreach ($endings as $ending) {
			$cut = strlen($ending);

			if (substr($word, -$cut) === $ending && $length - $cut / 2 >= 3) {
				return substr($word, 0, -$cut);
			}
		}

		return $word;
	}

	/** Звучання слова: кирилиця й латиниця → один запис. Англійські слова — і за буквами, і приблизно як читаються (line → «лайн») */
	public static function sound($word) {
		if (isset(self::$sounds[$word])) {
			return self::$sounds[$word];
		}

		$out = array();

		if (preg_match('/^[a-z0-9]+$/', $word)) {
			$spoken = preg_replace(
				array('/igh/', '/ign$/', '/([bcdfghjklmnprstvwxz])i([bcdfgklmnprstvz])e$/', '/([bcdfghjklmnprstvwxz])a([bcdfgklmnprstvz])e$/', '/([bcdfghjklmnprstvwxz])o([bcdfgklmnprstvz])e$/', '/([bcdfghjklmnprstvwxz])u([bcdfgklmnprstvz])e$/', '/ee|ea/', '/oo/', '/ou|ow/', '/air/', '/ay|ai/', '/ey/'),
				array('ai', 'ain', '$1ai$2', '$1ei$2', '$1ou$2', '$1iu$2', 'i', 'u', 'au', 'eir', 'ei', 'ei'),
				$word
			);
			$out[] = self::latin($word);
			$out[] = self::latin($spoken);
		} else {
			static $map = array('а' => 'a', 'б' => 'b', 'в' => 'v', 'г' => 'g', 'ґ' => 'g', 'д' => 'd', 'е' => 'e', 'є' => 'e', 'ё' => 'e', 'э' => 'e', 'ж' => '7', 'з' => 'z', 'и' => 'i', 'і' => 'i', 'ї' => 'i', 'й' => 'i', 'ы' => 'i',
				'к' => 'k', 'л' => 'l', 'м' => 'm', 'н' => 'n', 'о' => 'o', 'п' => 'p', 'р' => 'r', 'с' => 's', 'т' => 't', 'у' => 'u', 'ф' => 'f', 'х' => 'h', 'ц' => 'c', 'ч' => '4', 'ш' => '6', 'щ' => '6', 'ь' => '', 'ъ' => '', 'ю' => 'iu', 'я' => 'ia');
			$out[] = self::squeeze(preg_replace('/[^a-z0-9]/', '', strtr($word, $map)));
		}

		return self::$sounds[$word] = array_values(array_unique(array_filter($out, 'strlen')));
	}

	private static function latin($word) {
		$word = str_replace(array('ph', 'ck', 'sch', 'tch', 'ch', 'sh', 'zh', 'th', 'wh', 'qu', 'tz', 'ts'), array('f', 'k', '6', '4', '4', '6', '7', 't', 'v', 'kv', '#', '#'), $word);
		$word = preg_replace('/c(?=[eiy])/', 's', $word);
		$word = strtr($word, array('c' => 'k', 'q' => 'k', 'x' => 'ks', 'w' => 'v', 'y' => 'i', 'j' => 'i'));

		return self::squeeze(str_replace('#', 'c', $word));
	}

	// подвоєні літери → одна; дволітерні слова («rr») лишаються як є
	private static function squeeze($key) {
		return strlen($key) <= 2 ? $key : preg_replace('/([a-z])\1+/', '$1', $key);
	}

	/** Той самий набір клавіш в інших розкладках: українська / російська ↔ англійська */
	public static function layouts($text) {
		static $maps = null;

		if ($maps === null) {
			$en = preg_split('//u', "qwertyuiop[]asdfghjkl;'zxcvbnm,.", -1, PREG_SPLIT_NO_EMPTY);
			$uk = preg_split('//u', 'йцукенгшщзхїфівапролджєячсмитьбю', -1, PREG_SPLIT_NO_EMPTY);
			$ru = preg_split('//u', 'йцукенгшщзхъфывапролджэячсмитьбю', -1, PREG_SPLIT_NO_EMPTY);
			$maps = array(array_combine($uk, $en), array_combine($ru, $en), array_combine($en, $uk), array_combine($en, $ru));
		}

		$text = mb_strtolower($text, 'UTF-8');
		$cyrillic = (bool)preg_match('/\p{Cyrillic}/u', $text);
		$out = array();

		foreach ($cyrillic ? array($maps[0], $maps[1]) : array($maps[2], $maps[3]) as $map) {
			$typed = strtr($text, $map);

			if ($typed !== $text) {
				$out[] = $typed;
			}
		}

		return array_values(array_unique($out));
	}

	/**
	 * Текст → слова. Об'єм, відсоток і номер відтінку — у єдиному записі: «1 л», «1000мл» → =1000ml; «6 %» → =6%; «20 vol» → =20vol;
	 * «7/4», «7,4», «7-4» → 7.4. Повертає [[слово після fold, як написано, місце в тексті], …].
	 */
	public static function tokens($text) {
		$text = mb_strtolower(strip_tags(html_entity_decode((string)$text, ENT_QUOTES, 'UTF-8')), 'UTF-8');
		$text = str_replace(array("\xc2\xa0", '™', '®', '©'), ' ', $text);
		$out = array();

		preg_match_all(
			'~(?<![\d.,/])(\d+(?:[.,]\d+)?)\s*(мл|ml|мілілітр\p{L}*|миллилитр\p{L}*|л|l|літр\p{L}*|литр\p{L}*|кг|kg|г|g|гр|gr|грам\p{L}*)(?![\p{L}\d])'   // 1, 2 — об'єм або вага
			. '|(\d+(?:[.,]\d+)?)\s*%'                                                     // 3 — відсоток
			. '|(\d+)\s*(?:vol|вол)(?![\p{L}\d])'                                          // 4 — «обсяг» окисника
			. '|(?<![\p{L}\d])((?:\p{L}{1,2}\.)?\d{1,4}(?:[.,/\\\\\-]\d{1,4})+\p{L}?|\p{L}{1,2}[./]\d{1,4})(?![\p{L}\d])'   // 5 — номер відтінку
			. '|[\p{L}\d]+(?:[\'’ʼ`´][\p{L}]+)*~u',
			$text, $all, PREG_SET_ORDER | PREG_OFFSET_CAPTURE
		);

		foreach ($all as $m) {
			$raw = $m[0][0];
			$at = $m[0][1];

			if (isset($m[1]) && $m[1][0] !== '') {
				$n = (float)str_replace(',', '.', $m[1][0]);
				$unit = $m[2][0];
				$liquid = preg_match('/^(мл|ml|мі|ми|л|l)/u', $unit);
				$big = preg_match('/^(л|l|кг|kg)/u', $unit) && !preg_match('/^(мл|ml)/u', $unit);
				$out[] = array('=' . rtrim(rtrim(number_format($n * ($big ? 1000 : 1), 2, '.', ''), '0'), '.') . ($liquid ? 'ml' : 'g'), $raw, $at);
			} elseif (isset($m[3]) && $m[3][0] !== '') {
				$out[] = array('=' . rtrim(rtrim(str_replace(',', '.', $m[3][0]), '0'), '.') . '%', $raw, $at);

				if (preg_match('/^\d+0$/', $m[3][0])) {
					$out[count($out) - 1][0] = '=' . $m[3][0] . '%';
				}
			} elseif (isset($m[4]) && $m[4][0] !== '') {
				$out[] = array('=' . (int)$m[4][0] . 'vol', $raw, $at);
			} elseif (isset($m[5]) && $m[5][0] !== '') {
				$out[] = array(preg_replace('/[,\/\\\\\-]/', '.', self::alike($m[5][0])), $raw, $at);
			} elseif (preg_match('/\d/', $raw)) {
				$out[] = array(self::alike($raw), $raw, $at);
			} else {
				$word = self::fold($raw);

				if ($word !== '') {
					$out[] = array($word, $raw, $at);
				}
			}
		}

		return $out;
	}

	// літери поруч із цифрами в кодах («Р1», «С3»): кириличні, що виглядають як латинські, — латиницею
	private static function alike($code) {
		return strtr($code, array('а' => 'a', 'в' => 'b', 'е' => 'e', 'к' => 'k', 'м' => 'm', 'н' => 'h', 'о' => 'o', 'р' => 'p', 'с' => 'c', 'т' => 't', 'у' => 'y', 'х' => 'x', 'і' => 'i'));
	}

	/** Основи слів, за якими шукають сторінки магазину: [основа => 1] */
	public static function about($texts) {
		$out = array();
		$stops = array_flip(self::stops());

		foreach ($texts as $text) {
			foreach (self::tokens($text) as $token) {
				if (!isset($stops[$token[1]]) && mb_strlen($token[0], 'UTF-8') > 2) {
					$out[self::stem($token[0])] = 1;
				}
			}
		}

		return $out;
	}

	/** Рядок зі слів після fold — для словосполучень */
	public static function plain($text) {
		return implode(' ', array_column(self::tokens($text), 0));
	}

	/* ====================================================================== Індекс */

	/**
	 * $rows — товари в порядку каталогу: id, name, brand, line, cats, parents, tags, type, lead (тексти), codes (артикул, штрихкоди),
	 * volumes і shades (групи «той самий засіб: інший об'єм / інший відтінок»), last (ще без ціни), rank (чим більше, тим вище серед рівних).
	 */
	public static function build($rows) {
		$index = array('ids' => array(), 'rank' => array(), 'place' => array(), 'volumes' => array(), 'shades' => array(), 'names' => array(), 'words' => array(), 'stems' => array(), 'sounds' => array(), 'pairs' => array(), 'codes' => array(), 'forms' => array(), 'last' => array(), 'brand' => array(), 'type' => array());
		$groups = array();
		$best = array();
		$words = require(__DIR__ . '/search_words.php');
		$types = array();

		foreach ($words['types'] as $type) {
			$types[self::fold(preg_replace('/^.*-/u', '', $type))] = $type;
		}

		foreach ($rows as $n => $row) {
			$index['ids'][] = (int)$row['id'];
			$words = array();   // слово => де воно в цьому товарі
			$name = self::nameTokens($row['name'], $row['brand']);
			$index['names'][] = implode(' ', array_column($name, 0));

			$index['brand'][$n] = html_entity_decode($row['brand'], ENT_QUOTES, 'UTF-8');
			$index['type'][$n] = '';

			foreach ($name as $token) {
				if ($token[3] != self::NAME && isset($types[$token[0]]) && ($index['type'][$n] === '' || $index['type'][$n] === 'крем')) {
					$index['type'][$n] = $types[$token[0]];
				}

				$words[$token[0]] = (isset($words[$token[0]]) ? $words[$token[0]] : 0) | $token[3];
				$index['forms'][$token[0]][$token[1]] = (isset($index['forms'][$token[0]][$token[1]]) ? $index['forms'][$token[0]][$token[1]] : 0) + 1;

				// «1000 мл» знаходить і просте число «1000»; відсоток — так само
				if ($token[0][0] === '=') {
					$number = preg_replace('/[^\d.]/', '', $token[0]);
					$words[$number] = (isset($words[$number]) ? $words[$number] : 0) | self::NAME;
				}
			}

			foreach (array('brand' => self::BRAND, 'line' => self::LINE, 'cats' => self::CAT, 'parents' => self::PARENT, 'tags' => self::TAG, 'type' => self::TYPE, 'lead' => self::LEAD) as $field => $mask) {
				foreach (self::tokens($row[$field]) as $token) {
					$words[$token[0]] = (isset($words[$token[0]]) ? $words[$token[0]] : 0) | $mask;

					if ($mask == self::BRAND || !isset($index['forms'][$token[0]])) {
						$index['forms'][$token[0]][$token[1]] = $mask == self::BRAND ? 1000000 : 1;
					}
				}
			}

			foreach ($words as $word => $mask) {
				$index['words'][$word][] = $n;
				$index['words'][$word][] = $mask;
			}

			// сусідні латинські слова назви, бренда й лінійки — разом: «noyellow», «behair», «rrline»
			foreach (array($name, self::tokens($row['brand']), self::tokens($row['line'])) as $list) {
				for ($i = 0; $i < count($list) - 1; $i++) {
					if (preg_match('/^[a-z]+$/', $list[$i][0]) && preg_match('/^[a-z]+$/', $list[$i + 1][0])) {
						$index['pairs'][$list[$i][0] . $list[$i + 1][0]] = $list[$i][0] . ' ' . $list[$i + 1][0];
					}
				}
			}

			foreach ($row['codes'] as $code) {
				$index['codes'][] = array($code, $n);
			}

			if ($row['last']) {
				$index['last'][$n] = 1;
			}

			// порядок серед рівних: товари однієї групи (відтінки, об'єми) стоять разом і за порядком каталогу
			$group = $row['shades'] !== '' ? 's' . $row['shades'] : ($row['volumes'] !== '' ? 'v' . $row['volumes'] : 'p' . $row['id']);
			$groups[$n] = $group;
			$best[$group] = max(isset($best[$group]) ? $best[$group] : 0, (float)$row['rank']);

			foreach (array('volumes', 'shades') as $key) {
				if ($row[$key] !== '') {
					$index[$key][$n] = $row[$key];
				}
			}
		}

		$first = array();

		foreach ($groups as $n => $group) {
			$first += array($group => $n);
			$index['rank'][$n] = round($best[$group], 2);
			$index['place'][$n] = $first[$group];
		}

		foreach ($index['words'] as $word => $list) {
			$word = (string)$word;

			if (!preg_match('/^\p{L}+$/u', $word)) {
				continue;
			}

			$index['stems'][self::stem($word)][] = $word;

			// слова, що є лише в описах, для виправлення помилок не годяться
			for ($i = 1, $mask = 0; $i < count($list); $i += 2) {
				$mask |= $list[$i];
			}

			if ($mask & ~self::LEAD) {
				foreach (self::sound($word) as $key) {
					$index['sounds'][$key][] = $word;
				}
			}
		}

		// як слово пишуть на сайті найчастіше (для «показуємо результати для …»)
		foreach ($index['forms'] as $word => $forms) {
			arsort($forms);
			$index['forms'][$word] = (string)key($forms);
		}

		$index['phrases'] = self::phrases($rows);

		return $index;
	}

	/* Слова назви; четверте значення — чи це тип засобу: перші кириличні слова до прийменника, «+» або двокрапки («Маска тонуюча», «Стійка крем-фарба») */
	private static function nameTokens($name, $brand) {
		$plain = html_entity_decode((string)$name, ENT_QUOTES, 'UTF-8');
		// «PassportPlex», «ColorZoom» — ще й окремими словами
		$split = preg_replace('/(?<=\p{Ll})(?=\p{Lu})/u', ' ', $plain);
		$tokens = self::tokens($plain);
		$skip = array_flip(self::stops());
		$end = preg_match('/[:+]/', mb_strtolower($plain, 'UTF-8'), $m, PREG_OFFSET_CAPTURE) ? $m[0][1] : strlen($plain);
		$head = 0;

		foreach ($tokens as $i => $token) {
			$mask = self::NAME;

			if ($head >= 0 && $token[2] < $end && preg_match('/^\p{Cyrillic}/u', $token[0])) {
				if (isset($skip[$token[1]]) || $head == 3) {
					$head = $head ? -1 : 0;
				} else {
					$mask = $head ? self::ALSO : self::HEAD;
					$head++;
				}
			}

			$tokens[$i][3] = $mask;
		}

		if ($split !== $plain) {
			foreach (self::tokens($split) as $token) {
				if (!in_array($token[0], array_column($tokens, 0), true)) {
					$tokens[] = array($token[0], $token[1], -1, self::NAME);
				}
			}
		}

		return $tokens;
	}

	public static function stops() {
		return array('для', 'з', 'із', 'зі', 'со', 'с', 'та', 'і', 'й', 'и', 'або', 'или', 'в', 'у', 'на', 'під', 'под', 'до', 'за', 'по', 'від', 'от', 'проти', 'против', 'без', 'про', 'при', 'не', 'the', 'of', 'for', 'and', 'with', 'x', 'х');
	}

	/* Готові підказки з назв товарів: «шампунь для фарбованого волосся», «маска тонуюча» — [текст, у скількох різних товарах] */
	private static function phrases($rows) {
		$found = array();
		$skip = array_flip(self::stops());

		foreach ($rows as $row) {
			$name = html_entity_decode((string)$row['name'], ENT_QUOTES, 'UTF-8');
			$name = mb_strtolower(preg_replace('/[,;:(+].*$/u', '', $name), 'UTF-8');

			// від першого кириличного слова до латинського слова, числа або кінця назви
			if (!preg_match('/(?<![\p{L}\d])\p{Cyrillic}[\p{Cyrillic}\'’ʼ\-]*(?:\s+\p{Cyrillic}[\p{Cyrillic}\'’ʼ\-]*(?![.\p{L}\d]))*/u', $name, $m)) {
				continue;
			}

			$words = preg_split('/\s+/u', trim($m[0]));
			$group = $row['shades'] !== '' ? 's' . $row['shades'] : ($row['volumes'] !== '' ? 'v' . $row['volumes'] : 'p' . $row['id']);

			for ($n = 1; $n <= min(6, count($words)); $n++) {
				$found[implode(' ', array_slice($words, 0, $n))][$group] = true;
			}
		}

		$out = array();
		$types = require(__DIR__ . '/search_words.php');
		$types = $types['types'];

		foreach ($found as $text => $list) {
			$words = explode(' ', $text);
			$last = end($words);

			// не закінчуємо прийменником чи прикметником («шампунь для сухого …»)
			if (isset($skip[$last]) || mb_strlen($last, 'UTF-8') < 3 || preg_match('/(ого|их|ої|ним|ими)$/u', $last)) {
				continue;
			}

			// у фразі має бути сам засіб: «освітлюючий порошок» — так, «освітлюючий» чи «універсальна» — ні
			if (!preg_match('/(?<![\p{L}])(' . implode('|', array_map('preg_quote', $types)) . ')(?![\p{L}])/u', $text)) {
				continue;
			}

			$count = count($list);

			// «маска для пошкодженого волосся» одна, а «маска для пошкодженого …» — дві: рахуємо разом
			if (count($words) > 3 && preg_match('/ого$/u', $words[count($words) - 2])) {
				$count = max($count, count($found[implode(' ', array_slice($words, 0, -1))]));
			}

			if ($count >= 2) {
				$out[$text] = $count;
			}
		}

		// обрізки: якщо довша фраза з тим самим початком трапляється майже так само часто, лишається вона
		foreach ($out as $text => $count) {
			if (substr_count($text, ' ') < 2) {
				continue;
			}

			foreach ($out as $longer => $times) {
				if ($times * 2 >= $count && strpos($longer, $text . ' ') === 0) {
					unset($out[$text]);
					break;
				}
			}
		}

		$list = array();

		foreach ($out as $text => $count) {
			$list[] = array($text, $count, implode(' ', array_column(self::tokens($text), 0)));
		}

		usort($list, function ($a, $b) { return $b[1] - $a[1] ?: strlen($a[0]) - strlen($b[0]); });

		return $list;
	}

	/* ====================================================================== Запит */

	/**
	 * Пошук за тим, що ввів покупець. Повертає:
	 *   ids    — товари, від найдоречнішого;
	 *   fixed  — за яким запитом показано результати (порожньо — саме за тим, що ввели);
	 *   marks  — [слово => скільки перших літер виділяти в назві (0 — усе слово)];
	 *   code   — запит є артикулом або штрихкодом (хоч би частиною), exact — повним; number — у запиті є відтінок чи об'єм; parts — слова запиту після розбору.
	 */
	public function find($query) {
		// «Артикул: 8008277310008» — слово, скопійоване разом із номером, не шукаємо
		$code = trim(preg_replace('/^\s*(?:артикул\p{L}*|арт|код(?:\s+товар\p{L}+)?|штрих\s?-?\s?код\p{L}*|sku|ean|gtin|barcode)(?![\p{L}\d])[\s.:№#-]*/iu', '', $query));
		$found = $this->exactCode($code);

		if ($found) {
			return $found;
		}

		if ($code !== '' && $code !== $query && preg_match('/\d{4,}/', preg_replace('/[\s-]/', '', $code))) {
			$query = $code;
		}

		$found = $this->search($query);

		// усе набрано не в тій розкладці, разом зі знаками: «,fkmpfv» → «бальзам»
		if (!$found['ids'] || $found['lost']) {
			foreach (self::layouts($query) as $typed) {
				$other = $this->search($typed);

				if ($other['ids'] && !$other['lost'] && !$other['weak']) {
					$other['fixed'] = $other['fixed'] !== '' ? $other['fixed'] : trim($typed);

					return $other;
				}
			}
		}

		return $found;
	}

	/* Артикул, модель або штрихкод цілком (регістр, пробіли й дефіси не важливі): саме цей товар, без схожих */
	private function exactCode($typed) {
		if (!preg_match('/^[\d\s-]{6,}$/', $typed) && !(preg_match('/^[\p{L}\d._\/-]{4,}$/u', $typed) && preg_match('/[\d-]/', $typed))) {
			return null;
		}

		$key = preg_replace('/[^\p{L}\d]/u', '', mb_strtolower($typed, 'UTF-8'));
		$ids = array();

		foreach ($key !== '' ? $this->index['codes'] : array() as $row) {
			if ($row[0] === $key) {
				$ids[] = $this->index['ids'][$row[1]];
			}
		}

		return $ids ? array('ids' => array_values(array_unique($ids)), 'fixed' => '', 'marks' => array(), 'code' => true, 'exact' => true, 'number' => false, 'lost' => false, 'weak' => false, 'parts' => array()) : null;
	}

	private function search($query) {
		if (preg_match('/^[\d\s\-]{6,}$/', $query) && strlen($code = preg_replace('/\D/', '', $query)) >= 6) {
			$query = $code;
		}

		$result = array('ids' => array(), 'fixed' => '', 'marks' => array(), 'code' => false, 'exact' => false, 'number' => false, 'lost' => false, 'weak' => false, 'parts' => array());
		$parts = $this->parse($query, $changed);

		if (!$parts) {
			return $result;
		}

		$result['parts'] = $parts;
		$known = array();

		foreach ($parts as $i => $part) {
			if ($part['docs'] || $part['lead']) {
				$known[] = $i;
				$changed = $changed || $part['kind'] == 'guess' || !empty($part['guess']);
				$result['weak'] = $result['weak'] || $part['kind'] == 'guess';
			} elseif (!$part['soft']) {
				$result['lost'] = true;
			}
		}

		$need = array_values(array_filter($known, function ($i) use ($parts) { return !$parts[$i]['soft']; }));

		if (!$need) {
			// у запиті лише загальні слова («волосся») — шукаємо за ними; а от коли головне слово невідоме, «волосся» замість нього не показуємо
			if ($result['lost']) {
				return $result;
			}

			$need = $known;
		}

		if (!$need) {
			return $result;
		}

		// усі слова → усі слова, рахуючи короткий опис → без одного з найменш важливих → окремі слова
		$use = $need;
		$scores = $this->together($parts, $use, false);

		if (count($scores) < 8) {
			$scores += $this->together($parts, $use, true);
		}

		if (!$scores && count($need) > 1) {
			foreach ($this->smaller($parts, $need) as $use) {
				$scores = $this->together($parts, $use, count($use) > 1);

				if ($scores) {
					break;
				}
			}
		}

		if (!$scores) {
			$result['lost'] = true;

			return $result;
		}

		// загальні слова не обов'язкові, але товари з ними — трохи вище
		foreach ($parts as $part) {
			if ($part['soft']) {
				foreach ($part['docs'] as $doc => $score) {
					if (isset($scores[$doc])) {
						$scores[$doc] += min(1, $score / 10);
					}
				}
			}
		}

		// введено всю назву товару — він перший
		$full = self::plain($query);

		foreach ($scores as $doc => $score) {
			if ($this->index['names'][$doc] === $full) {
				$scores[$doc] += 20;
			}
		}

		// слова стоять у назві поруч і в тому ж порядку
		$plain = array();

		foreach ($use as $i) {
			if ($parts[$i]['kind'] != 'number') {
				$plain[] = $parts[$i]['word'];
			}
		}

		if (count($plain) > 1) {
			$plain = implode(' ', $plain);

			foreach ($scores as $doc => $score) {
				if (strpos(' ' . $this->index['names'][$doc] . ' ', ' ' . $plain . ' ') !== false) {
					$scores[$doc] += 4;
				}
			}
		}

		$rank = $this->index['rank'];
		$place = $this->index['place'];
		$last = $this->index['last'];
		$docs = array_keys($scores);
		usort($docs, function ($a, $b) use ($scores, $rank, $place, $last) {
			// без ціни — після решти, як і в каталозі
			if (isset($last[$a]) != isset($last[$b])) {
				return isset($last[$a]) ? 1 : -1;
			}

			$d = round($scores[$b], 1) - round($scores[$a], 1);

			if (abs($d) > 0.05) {
				return $d > 0 ? 1 : -1;
			}

			if ($rank[$a] != $rank[$b]) {
				return $rank[$b] > $rank[$a] ? 1 : -1;
			}

			return $place[$a] - $place[$b] ?: $a - $b;
		});

		foreach ($docs as $doc) {
			$result['ids'][] = $this->index['ids'][$doc];
		}

		foreach ($use as $i) {
			$result['marks'] += $parts[$i]['marks'];
			$result['number'] = $result['number'] || $parts[$i]['kind'] == 'number';
			$result['code'] = $result['code'] || $parts[$i]['kind'] == 'code';
		}

		$result['code'] = $result['code'] && count($use) == 1;
		$result['exact'] = $result['code'] && count($parts) == 1 && max($parts[$use[0]]['docs']) == 30;

		foreach ($parts as $part) {
			if ($part['soft']) {
				$result['marks'] += $part['marks'];
			}
		}

		// чим відрізняється від того, що ввели: виправлене або пропущене слово
		if ($changed || $result['lost'] || count($use) < count($need)) {
			$text = array();

			foreach ($parts as $i => $part) {
				if (in_array($i, $use) || ($part['soft'] && $part['docs'])) {
					$text[] = trim($part['before'] . ' ' . $part['shown']);
				}
			}

			$fixed = implode(' ', $text);
			$result['fixed'] = mb_strtolower($fixed, 'UTF-8') === mb_strtolower(trim($query), 'UTF-8') ? '' : $fixed;
		}

		return $result;
	}

	/* Менші набори слів: спершу без найменш важливого, наприкінці — кожне слово окремо, від найважливішого */
	private function smaller($parts, $need) {
		$sets = array();
		$weight = array();

		foreach ($need as $i) {
			$weight[$i] = $parts[$i]['weight'] - $i * 0.01;   // серед рівних важливіше те, що ввели раніше
		}

		asort($weight);

		foreach (array_keys($weight) as $drop) {
			$sets[] = array_values(array_diff($need, array($drop)));
		}

		if (count($need) > 3) {
			$rest = array_slice(array_keys($weight), 0, 2);
			$sets[] = array_values(array_diff($need, $rest));
		}

		if (count($need) > 2) {
			foreach (array_reverse(array_keys($weight)) as $i) {
				$sets[] = array($i);
			}
		}

		return $sets;
	}

	/* Товари, у яких є всі слова $use: [номер => вага]; $lead — рахувати й короткий опис */
	private function together($parts, $use, $lead) {
		$scores = null;

		foreach ($use as $i) {
			$docs = $lead ? $parts[$i]['docs'] + $parts[$i]['lead'] : $parts[$i]['docs'];

			if ($scores === null) {
				$scores = $docs;
				continue;
			}

			$next = array();

			foreach ($scores as $doc => $score) {
				if (isset($docs[$doc])) {
					$next[$doc] = $score + $docs[$doc];
				}
			}

			$scores = $next;

			if (!$scores) {
				break;
			}
		}

		return $scores ?: array();
	}

	/* Запит → частини. Кожна: word (після fold), shown (як показати), before (прийменник перед словом), docs і lead ([товар => вага]), marks, soft, weight, kind */
	private function parse($query, &$changed) {
		$changed = false;
		$tokens = self::tokens(mb_substr((string)$query, 0, 120, 'UTF-8'));
		$ends = !preg_match('/[\p{L}\p{N}]$/u', (string)$query);   // після останнього слова вже є пробіл — воно дописане
		$words = require(__DIR__ . '/search_words.php');
		$stops = array_flip(self::stops());
		$soft = $this->softWords();
		$trade = array_flip(array_map(array(__CLASS__, 'fold'), $words['trade']));

		// словосполучення: «ноу еллоу» → no yellow, «20 vol» → 6%
		foreach ($this->phrases as $from => $to) {
			$list = explode(' ', $from);
			$n = count($list);

			for ($i = 0; $i + $n <= count($tokens); $i++) {
				if (array_column(array_slice($tokens, $i, $n), 0) === $list) {
					$new = array();

					foreach (explode(' ', $to) as $word) {
						$new[] = array($word, $word[0] === '=' ? substr($word, 1) : (isset($this->index['forms'][$word]) ? $this->index['forms'][$word] : $word), -1);
					}

					array_splice($tokens, $i, $n, $new);
					$i += count($new) - 1;
				}
			}
		}

		// відтінок без крапки: «7 4» → 7.4
		for ($i = 0; $i < count($tokens) - 1; $i++) {
			if (preg_match('/^\d{1,2}$/', $tokens[$i][0]) && preg_match('/^\d{1,3}$/', $tokens[$i + 1][0]) && isset($this->index['words'][$tokens[$i][0] . '.' . $tokens[$i + 1][0]])) {
				array_splice($tokens, $i, 2, array(array($tokens[$i][0] . '.' . $tokens[$i + 1][0], $tokens[$i][0] . '.' . $tokens[$i + 1][0], -1)));
			}
		}

		$parts = array();
		$before = '';
		$seen = array();

		foreach ($tokens as $i => $token) {
			// те саме слово вдруге або щойно почате останнє («шампунь ф») — ще не запит
			if (isset($seen[$token[0]]) || ($i && $i == count($tokens) - 1 && !$ends && preg_match('/^\p{L}$/u', $token[0]))) {
				continue;
			}

			$seen[$token[0]] = true;

			if (isset($stops[$token[1]]) && !isset($this->index['words'][$token[0]]) || isset($stops[$token[1]]) && count($tokens) > 1) {
				$before = $token[1];
				continue;
			}

			if (isset($trade[$token[0]]) && !isset($this->index['words'][$token[0]])) {
				$before = '';
				continue;
			}

			foreach ($this->part($token, $i == count($tokens) - 1 && !$ends) as $part) {
				$parts[] = $part + array('before' => $before, 'soft' => isset($soft[$part['word']]));
				$before = '';
			}

			if (count($parts) >= 12) {
				break;
			}
		}

		// «color zoom» → colorzoom, «крем фарба»: два слова поруч є в назвах одним
		for ($i = 0; $i < count($parts) - 1; $i++) {
			$joined = $parts[$i]['word'] . $parts[$i + 1]['word'];

			if (!preg_match('/^\p{L}{5,}$/u', $joined)) {
				continue;
			}

			if (!isset($this->index['words'][$joined]) && ($parts[$i]['kind'] === '' || $parts[$i + 1]['kind'] === '')) {
				$near = $this->close($joined, true);
				$joined = $near ? (string)key($near) : $joined;
			}

			if (isset($this->index['words'][$joined])) {
				$docs = $this->docs(array($joined => 1), false);

				foreach (array($i, $i + 1) as $k) {
					$parts[$k]['docs'] = $docs + $parts[$k]['docs'];
					$parts[$k]['marks'][$joined] = 0;

					if ($parts[$k]['kind'] == 'guess' || $parts[$k]['kind'] == '') {
						$parts[$k]['docs'] = $docs;
						$parts[$k]['kind'] = 'word';
						$parts[$k]['shown'] = $parts[$k]['typed'];
						$parts[$k]['marks'] = array($joined => 0);
					}
				}
			}
		}

		return $parts;
	}

	/* Одне слово запиту → частини (зазвичай одна; «noyellow» → дві) */
	private function part($token, $typing) {
		list($word, $raw) = $token;
		$part = array('word' => $word, 'typed' => $raw, 'shown' => $raw, 'docs' => array(), 'lead' => array(), 'marks' => array(), 'same' => array(), 'weight' => 1, 'kind' => '');

		// штрихкод або артикул: повністю чи частиною (від чотирьох цифр)
		$code = preg_replace('/[^\p{L}\d]/u', '', $raw);

		if (preg_match('/\d{4,}/', $code) && $word[0] !== '=' && !isset($this->index['words'][$word]) && !$this->shade($word)) {
			$docs = array();
			$whole = false;

			foreach ($this->index['codes'] as $row) {
				if ($row[0] === $code) {
					$docs[$row[1]] = 30;
					$whole = true;
				} elseif (!isset($docs[$row[1]]) && ($at = strpos($row[0], $code)) !== false) {
					$docs[$row[1]] = $at === 0 ? 20 : ($at + strlen($code) == strlen($row[0]) ? 19 : 12);
				}
			}

			// повний збіг є — схожі не потрібні
			$part['docs'] = $whole ? array_filter($docs, function ($score) { return $score == 30; }) : $docs;
			$part['weight'] = 5;
			$part['kind'] = 'code';

			return array($part);
		}

		if ($word[0] === '=' || preg_match('/\d/', $word)) {
			$cands = $this->numbers($word);
			$part['kind'] = 'number';
			$part['weight'] = strpos($word, '.') ? 4 : 2;

			if (!$cands && ($shade = $this->shade($word)) !== '') {
				$part['word'] = $part['shown'] = $shade;
				$part['weight'] = 4;
				$part['guess'] = true;
				$cands = $this->numbers($shade);
			}

			$part['docs'] = $this->docs($cands, false);
			$part['marks'] = array_fill_keys(array_keys($cands), 0);

			return array($part);
		}

		$cands = $this->words($word, $typing);
		$part['kind'] = 'word';
		$part['same'] = array_map('strval', array_keys($this->same($word, self::stem($word), $typing && !$cands)));

		// «контакти», «оплата» — слова про магазин, а не помилка в назві товару
		if (!$cands && isset($this->index['about'][self::stem($word)])) {
			$part['kind'] = '';

			return array($part);
		}

		// такого слова в магазині немає: інша розкладка, звучання, помилка
		if (!$cands) {
			if (isset($this->index['pairs'][$word])) {
				return $this->pair($this->index['pairs'][$word], $raw, 'word');
			}

			foreach (self::layouts($raw) as $typed) {
				$other = self::tokens($typed);

				if (count($other) == 1 && mb_strlen($other[0][0], 'UTF-8') >= 3) {
					$cands = $this->words($other[0][0], $typing) ?: $this->close($other[0][0], true);

					if ($cands) {
						$part['word'] = $other[0][0];
						break;
					}
				}
			}

			if (!$cands) {
				$pair = $this->closePair($word);

				if ($pair !== '') {
					return $this->pair($pair, $raw, 'guess');
				}

				$cands = $this->close($word, false);
			}

			if (!$cands) {
				$part['kind'] = '';

				return array($part);
			}

			$part['kind'] = 'guess';
			$best = (string)array_search(max($cands), $cands);

			// слово ще не дописане («фан»): краще показати бренд, ніж інший короткий збіг
			if ($typing) {
				foreach ($cands as $known => $quality) {
					if ($this->weight(array($known => 1)) == 5 && $this->weight(array($best => 1)) < 5) {
						$best = (string)$known;
					}
				}
			}

			$part['word'] = $best;
			$part['shown'] = isset($this->index['forms'][$best]) ? $this->index['forms'][$best] : $best;
		} elseif (preg_match('/^\p{Cyrillic}/u', $word) && !preg_match('/\p{Cyrillic}/u', implode('', array_keys($cands)))) {
			// «вондер» → wonder
			$best = (string)array_search(max($cands), $cands);
			$part['shown'] = isset($this->index['forms'][$best]) ? $this->index['forms'][$best] : $best;
		}

		$part['docs'] = $this->docs($cands, false);
		$part['lead'] = $this->docs($cands, true);
		$part['weight'] = $this->weight($cands);

		foreach ($cands as $found => $quality) {
			$found = (string)$found;
			$part['marks'][$found] = $part['kind'] == 'word' && $found !== $word && strpos($found, $word) === 0 ? mb_strlen($word, 'UTF-8') : 0;
		}

		return array($part);
	}

	/* Відтінок, набраний без крапки: «74» → 7.4, «1021» → 10.21; порожньо — такого відтінку немає */
	private function shade($word) {
		return preg_match('/^(1[0-2]|[1-9])(\d{1,3})$/', $word, $m) && isset($this->index['words'][$m[1] . '.' . $m[2]]) ? $m[1] . '.' . $m[2] : '';
	}

	private function pair($pair, $raw, $kind) {
		$out = array();

		foreach (explode(' ', $pair) as $word) {
			$cands = $this->words($word, false);
			$out[] = array('word' => $word, 'typed' => $raw, 'shown' => isset($this->index['forms'][$word]) ? $this->index['forms'][$word] : $word, 'docs' => $this->docs($cands, false), 'lead' => array(), 'marks' => array($word => 0), 'same' => array(), 'weight' => 3, 'kind' => $kind);
		}

		return $out;
	}

	/* Числа: відтінок «7.4» — він сам, а далі 7.43 і 7.44; «7» — усі відтінки сьомого рівня; «1000» — об'єм */
	private function numbers($word) {
		$out = array();

		if (isset($this->index['words'][$word])) {
			$out[$word] = 1;
		}

		if ($word[0] !== '=') {
			$dot = strpos($word, '.') !== false;

			foreach ($this->index['words'] as $known => $list) {
				$known = (string)$known;

				if ($known !== $word && strpos($known, $word) === 0 && strpos($known, '.') !== false && ($dot || $known[strlen($word)] === '.')) {
					$out[$known] = $dot ? 0.55 : 0.6;
				}
			}
		}

		return $out;
	}

	/* Слова магазину, що відповідають слову запиту: саме воно, його форми, початок слова, слова з тим самим значенням — [слово => якість] */
	private function words($word, $typing) {
		$out = array();
		$length = mb_strlen($word, 'UTF-8');
		$stem = self::stem($word);

		if (isset($this->index['words'][$word])) {
			$out[$word] = 1;
		}

		if (isset($this->index['stems'][$stem])) {
			foreach ($this->index['stems'][$stem] as $known) {
				$out += array($known => 0.95);
			}
		}

		if ($length >= ($typing ? 2 : 3)) {
			$this->starts($word, 0.6, 0.3, $out);
		}

		// недописане слово, якого немає в назвах («сыво» є лише в описах), — можливо, початок синоніма
		foreach ($this->same($word, $stem, $typing && !$this->docs($out, false)) as $to => $quality) {
			$to = (string)$to;

			if (substr($to, -1) === '*') {
				$this->starts(substr($to, 0, -1), $quality, 0, $out);
			} elseif (isset($this->index['stems'][$to])) {
				foreach ($this->index['stems'][$to] as $known) {
					$out += array($known => $quality);
				}
			}
		}

		return $out;
	}

	private function starts($start, $quality, $more, &$out) {
		$length = strlen($start);

		foreach ($this->index['words'] as $known => $list) {
			$known = (string)$known;

			if (!isset($out[$known]) && strncmp($known, $start, $length) === 0 && !preg_match('/\d/', $known)) {
				$out[$known] = $quality + $more * $length / strlen($known);
			}
		}
	}

	/* Слова з тим самим значенням; недописане слово («краск») теж упізнається */
	private function same($word, $stem, $typing) {
		$out = isset($this->synonyms[$stem]) ? array_fill_keys(array_keys($this->synonyms[$stem]), 0.88) : array();

		foreach ($this->synonyms as $from => $list) {
			if ($from[0] === '*' ? strncmp($word, substr($from, 1), strlen($from) - 1) === 0 : ($typing && strlen($word) >= 6 && strncmp($from, $word, strlen($word)) === 0)) {
				foreach ($list as $to => $yes) {
					$out += array($to => $from[0] === '*' ? 0.86 : 0.75);
				}
			}
		}

		return $out;
	}

	/* Найближчі за звучанням слова: «фанола» → fanola, «мсака» → маска; $strict — лише звучання й одна помилка (слово з іншої розкладки) */
	private function close($word, $strict) {
		$typed = self::sound($word);
		$best = array();
		$top = 0;

		foreach ($this->index['sounds'] as $key => $list) {
			$key = (string)$key;
			$t = strlen($key);

			foreach ($typed as $sound) {
				$n = strlen($sound);

				if ($n < 3 || $t < 3) {
					continue;
				}

				if ($sound === $key) {
					$quality = 0.85;
				} elseif ($n >= 4 && $t > $n && strncmp($key, $sound, $n) === 0) {
					$quality = 0.62 + 0.15 * $n / $t;
				} else {
					$allowed = $n <= 3 ? 0 : ($n <= 6 || $strict ? 1 : 2);

					if (!$allowed) {
						continue;
					}

					$d = 9;

					if (abs($n - $t) <= $allowed) {
						$d = self::distance($sound, $key);
						// інша перша літера — вже інше слово («estel» — не «steel»); дві помилки — лише в довгому слові
						$quality = $sound[0] !== $key[0] && $n < 7 ? 0 : ($d == 1 ? 0.6 : ($d == 2 && $allowed == 2 && $sound[0] === $key[0] ? 0.45 : 0));
					} elseif ($n >= 6 && $t > $n && self::distance($sound, substr($key, 0, $n)) == 1) {
						$quality = 0.42;
					} else {
						$quality = 0;
					}

					if ($d > $allowed && $quality != 0.42) {
						continue;
					}
				}

				if ($quality < 0.4) {
					continue;
				}

				foreach ($list as $known) {
					// однаково схожі — перевага брендам і типам засобів
					$score = $quality + $this->weight(array($known => 1)) * 0.01;

					if (!isset($best[$known]) || $best[$known] < $score) {
						$best[$known] = $score;
						$top = max($top, $score);
					}
				}
			}
		}

		// беремо найкраще слово й інші його форми, решту схожих відкидаємо
		$out = array();

		if ($best) {
			$leader = (string)array_search($top, $best);
			$stem = self::stem($leader);

			foreach ($best as $known => $score) {
				if ($known === $leader || self::stem((string)$known) === $stem) {
					$out[$known] = $score;
				}
			}

			foreach ($this->words($leader, false) as $known => $quality) {
				$out += array($known => $quality * $top);
			}

			return $out;
		}

		if (!$strict && mb_strlen($word, 'UTF-8') >= 6) {
			// «кератинова» ↔ «кератином»: спільний початок щонайменше на дві третини; «plex» усередині слова — не короткі збіги
			foreach ($this->index['words'] as $known => $list) {
				$known = (string)$known;

				if (preg_match('/\d/', $known)) {
					continue;
				}

				$same = strspn($known ^ $word, "\0");

				if ($same / max(strlen($word), strlen($known)) >= 0.7) {
					$out[$known] = 0.5;
				}
			}
		}

		return $out;
	}

	/* «бихеир» → be hair, «дизайнлук» → design look */
	private function closePair($word) {
		$typed = self::sound($word);
		$best = '';
		$top = 9;

		foreach ($this->index['pairs'] as $joined => $pair) {
			foreach (self::sound((string)$joined) as $key) {
				foreach ($typed as $sound) {
					$n = strlen($sound);

					if ($n < 5 || abs($n - strlen($key)) > 1) {
						continue;
					}

					$d = self::distance($sound, $key);

					if ($d < $top && $d <= ($n >= 8 ? 2 : 1)) {
						$top = $d;
						$best = $pair;
					}
				}
			}
		}

		return $best;
	}

	/* Скільки помилок між словами; дві сусідні літери, переставлені місцями («мсака» → «маска»), — одна помилка, а не дві */
	private static function distance($a, $b) {
		$d = levenshtein($a, $b);

		if ($d == 2 && strlen($a) == strlen($b)) {
			$i = strspn($a ^ $b, "\0");

			if (isset($a[$i + 1]) && $a[$i] === $b[$i + 1] && $a[$i + 1] === $b[$i] && substr($a, $i + 2) === substr($b, $i + 2)) {
				return 1;
			}
		}

		return $d;
	}

	/* Важливість слова запиту: бренд і тип засобу — найважливіші */
	private function weight($cands) {
		$mask = 0;

		foreach ($cands as $word => $quality) {
			$list = isset($this->index['words'][$word]) ? $this->index['words'][$word] : array();

			for ($i = 1; $i < count($list) && $quality >= 0.5; $i += 2) {
				$mask |= $list[$i];
			}
		}

		return $mask & self::BRAND ? 5 : ($mask & (self::HEAD | self::ALSO) ? 4 : ($mask & (self::NAME | self::LINE | self::CAT) ? 3 : 1));
	}

	/* [слово => якість] → [товар => вага]; $lead — лише збіги в коротких описах, інакше — у всьому, крім них */
	private function docs($cands, $lead) {
		static $best = array();
		$out = array();

		foreach ($cands as $word => $quality) {
			if (!isset($this->index['words'][$word])) {
				continue;
			}

			$list = $this->index['words'][$word];

			for ($i = 0, $n = count($list); $i < $n; $i += 2) {
				$mask = $list[$i + 1];

				if (!isset($best[$mask])) {
					$best[$mask] = 0;

					foreach (self::$weights as $bit => $weight) {
						if ($mask & $bit && $bit != self::LEAD) {
							$best[$mask] = max($best[$mask], $weight);
						}
					}
				}

				$weight = $lead ? ($mask == self::LEAD ? self::$weights[self::LEAD] : 0) : $best[$mask];

				if ($weight && (!isset($out[$list[$i]]) || $out[$list[$i]] < $weight * $quality)) {
					$out[$list[$i]] = $weight * $quality;
				}
			}
		}

		return $out;
	}

	/* ====================================================================== Підказки */

	/**
	 * Як продовжити запит: «шамп» → «шампунь», «шампунь для фарбованого волосся», «шампунь Fanola»; «fan» → «Fanola шампунь».
	 * Лише запити, за якими точно є товари: фрази беруться з назв, бренд і тип засобу — зі знайдених товарів.
	 */
	public function ideas($found, $query, $limit = 5) {
		$parts = array();
		$start = '';

		foreach ($found['parts'] as $part) {
			if ($part['kind'] == 'number' || $part['kind'] == 'code' || (!$part['docs'] && !$part['soft'])) {
				return array();
			}

			$parts[] = $part;
		}

		if (!$parts || !$found['ids']) {
			return array();
		}

		// «fanola ш» — ще одна літера наступного слова
		if (preg_match('/\s(\p{L})$/u', $query, $m)) {
			$start = mb_strtolower($m[1], 'UTF-8');
		}

		$typed = self::plain($query);
		$out = array();
		$base = '';
		$brand = false;
		$type = false;

		foreach ($parts as $part) {
			$weight = $this->weight(array($part['word'] => 1) + array_fill_keys(array_keys(array_slice($part['marks'], 0, 6, true)), 1));
			$brand = $brand || $weight == 5;
			$type = $type || $weight == 4;
		}

		foreach ($this->index['phrases'] as $phrase) {
			$tokens = explode(' ', $phrase[2]);
			$fits = 0;
			$first = false;

			foreach ($parts as $i => $part) {
				foreach ($tokens as $k => $token) {
					if (isset($part['marks'][$token]) || $token === $part['word']) {
						$fits++;
						$first = $first || ($i == 0 && $k == 0);
						break;
					}
				}
			}

			if ($fits < count($parts)) {
				continue;
			}

			// найкоротша фраза з усіма словами запиту — основа для «… Fanola»
			if ($base === '' || strlen($phrase[0]) < strlen($base)) {
				$base = $phrase[0];
			}

			if ($phrase[2] !== $typed && ($start === '' || preg_match('/(?<!\p{L})' . $start . '/u', $phrase[0]))) {
				$out[$phrase[0]] = ($first ? 100 : 0) + $phrase[1] - count($tokens) * 0.3;
			}
		}

		arsort($out);
		$out = array_slice(array_keys($out), 0, $limit);

		// знайдені товари: які бренди (для типу засобу) або які типи (для бренду)
		$index = array_flip($this->index['ids']);
		$count = array();
		$field = !$type ? 'type' : (!$brand && substr_count($base, ' ') < 2 ? 'brand' : '');

		// «сухе волосся», «випадіння» — досить самих фраз
		if ($field == 'type' && !$brand && $out) {
			$field = '';
		}

		if ($field !== '') {
			foreach ($found['ids'] as $id) {
				$value = $this->index[$field][$index[$id]];

				if ($value !== '') {
					$count[$value] = (isset($count[$value]) ? $count[$value] : 0) + 1;
				}
			}

			arsort($count);
			$add = array();

			if ($field == 'type') {
				$names = array_unique(array_filter($this->index['brand'], function ($name) use ($parts) {
					foreach ($parts as $part) {
						foreach (self::tokens($name) as $token) {
							if (isset($part['marks'][$token[0]]) || $token[0] === $part['word']) {
								return true;
							}
						}
					}

					return false;
				}));

				// «fan» → Fanola; «no yellow», «wonder» — як у назвах товарів
				$base = $brand ? (count($names) == 1 ? preg_replace('/ Cosmetics$/', '', reset($names)) : '') : implode(' ', array_column($parts, 'shown'));
			}

			foreach ($count as $value => $n) {
				if ($base !== '' && count($count) > 1 && ($start === '' || mb_stripos($value, $start, 0, 'UTF-8') === 0)) {
					$add[] = $base . ' ' . ($field == 'brand' ? preg_replace('/ Cosmetics$/', '', $value) : $value);
				}
			}

			// половина місць — фразам, решта — брендам
			$out = array_merge(array_slice($out, 0, max($limit - count($add), $field == 'type' ? 0 : $limit - 2)), $add);
		}

		return array_slice(array_values(array_unique($out)), 0, $limit);
	}

	/**
	 * Чи відповідає запиту назва розділу, бренда або сторінки: у назві є всі слова запиту або в запиті — уся назва («маска для сухого волосся» → «Маски»).
	 * $extra — інші слова, за якими цю сторінку шукають. Повертає вагу збігу, 0 — не відповідає.
	 */
	public function fits($title, $parts, $extra = '') {
		$soft = $this->softWords();
		$stops = array_flip(self::stops());
		$words = array();

		foreach (self::tokens($title) as $token) {
			if (!isset($stops[$token[1]]) && !isset($soft[$token[0]])) {
				$words[$token[0]] = 0;
			}
		}

		$other = $extra !== '' ? array_column(self::tokens($extra), 0) : array();
		$need = $had = 0;

		foreach ($parts as $part) {
			if ($part['soft'] || $part['kind'] == 'number' || $part['kind'] == 'code') {
				continue;
			}

			$need++;
			$yes = false;

			foreach ($words as $word => $n) {
				if ($this->means($part, (string)$word, true)) {
					$words[$word] = 1;
					$yes = true;
				}
			}

			foreach ($yes ? array() : $other as $word) {
				if ($this->means($part, $word, false)) {
					$yes = true;
					break;
				}
			}

			$had += $yes ? 1 : 0;
		}

		if (!$need || !$words) {
			return 0;
		}

		$full = array_sum($words) / count($words);

		return $had == $need || $full == 1 ? $had / $need + $full : 0;
	}

	/* Чи означає слово запиту те саме, що $word */
	private function means($part, $word, $wide) {
		$typed = $part['word'];

		if ($word === $typed || self::stem($word) === self::stem($typed) || (strlen($typed) >= 4 && strncmp($word, $typed, strlen($typed)) === 0)) {
			return true;
		}

		if (!$wide) {
			return false;
		}

		if (isset($part['marks'][$word])) {
			return true;
		}

		foreach ($part['same'] as $to) {
			if (substr($to, -1) === '*' ? strncmp($word, $to, strlen($to) - 1) === 0 : self::stem($word) === $to) {
				return true;
			}
		}

		// слова немає серед товарів — можливо, у ньому помилка: «дотсавка», «сертіфікат»
		if ($part['kind'] === '' && mb_strlen($typed, 'UTF-8') >= 5) {
			foreach (self::sound($word) as $a) {
				foreach (self::sound($typed) as $b) {
					if (strlen($b) >= 5 && self::distance($a, $b) <= 1) {
						return true;
					}
				}
			}
		}

		return false;
	}

	private function softWords() {
		static $soft = null;

		if ($soft === null) {
			$words = require(__DIR__ . '/search_words.php');
			$soft = array_flip(array_map(array(__CLASS__, 'fold'), $words['soft']));
		}

		return $soft;
	}

	/** Назва з виділеними збігами: текст уже безпечний для сторінки (HTML) */
	public static function mark($text, $marks) {
		$text = html_entity_decode((string)$text, ENT_QUOTES, 'UTF-8');
		$html = '';
		$at = 0;
		$lower = mb_strtolower($text, 'UTF-8');

		if ($marks && strlen($lower) === strlen($text)) {
			foreach (self::tokens($text) as $token) {
				if (!isset($marks[$token[0]]) || $token[2] < $at) {
					continue;
				}

				$length = strlen($token[1]);

				if ($marks[$token[0]] && mb_strlen($token[1], 'UTF-8') > $marks[$token[0]]) {
					$length = strlen(mb_substr($token[1], 0, $marks[$token[0]], 'UTF-8'));
				}

				$html .= htmlspecialchars(substr($text, $at, $token[2] - $at), ENT_QUOTES, 'UTF-8') . '<b>' . htmlspecialchars(substr($text, $token[2], $length), ENT_QUOTES, 'UTF-8') . '</b>';
				$at = $token[2] + $length;
			}
		}

		return $html . htmlspecialchars(substr($text, $at), ENT_QUOTES, 'UTF-8');
	}
}
