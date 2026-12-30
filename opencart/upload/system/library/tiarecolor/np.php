<?php
/**
 * Tiarecolor — «Нова Пошта», API 2.0 (спільне для вітрини й адмінки).
 *
 *  Довідники (міста, відділення, поштомати, вулиці) і розрахунок вартості працюють і без ключа API;
 *  ключ потрібен лише для накладних (TTN): відправник, створення, друк, видалення.
 *  Довідники кешуються у файлах storage/cache/tcnp.*. Якщо Нова Пошта не відповідає, показуємо збережене раніше,
 *  а якщо немає і його — методи повертають null, і покупець вписує адресу вручну, як без модуля.
 */
class TiarecolorNp {
	const URL = 'https://api.novaposhta.ua/v2.0/json/';
	const PRINT_URL = 'https://my.novaposhta.ua/orders/';
	const POSTOMAT = 'f9316480-5f2d-425d-bc2c-ac7cd29decf0';
	const DAY = 86400;
	// поштомат (novaposhta.ua, «Отримати в поштоматі»): оголошена вартість до 29 000 грн, коробка до 60 × 40 × 30 см, одне місце
	const LOCKER_COST = 29000;
	const LOCKER_SIZE = array(60, 40, 30);

	// звичайні й вантажні відділення; пункти в магазинах і на АЗК — того самого типу, що й відділення
	private static $branch_types = array('841339c7-591a-42e2-8233-7a0a00f0ed6f', '9a68df70-0267-42a8-bb5c-37f427e36ee4');

	// Нова Пошта шукає лише українською: російські назви найбільших міст підказуємо самі
	private static $ru = array(
		'киев' => 'Київ', 'харьков' => 'Харків', 'одесса' => 'Одеса', 'днепр' => 'Дніпро', 'львов' => 'Львів', 'запорожье' => 'Запоріжжя',
		'кривой рог' => 'Кривий Ріг', 'николаев' => 'Миколаїв', 'винница' => 'Вінниця', 'чернигов' => 'Чернігів', 'черкассы' => 'Черкаси',
		'хмельницкий' => 'Хмельницький', 'черновцы' => 'Чернівці', 'житомир' => 'Житомир', 'сумы' => 'Суми', 'ровно' => 'Рівне',
		'ивано-франковск' => 'Івано-Франківськ', 'кропивницкий' => 'Кропивницький', 'тернополь' => 'Тернопіль', 'луцк' => 'Луцьк',
		'белая церковь' => 'Біла Церква', 'кременчуг' => 'Кременчук', 'бровары' => 'Бровари', 'ирпень' => 'Ірпінь', 'борисполь' => 'Бориспіль',
		'каменец' => 'Кам\'янець-Подільський', 'каменское' => 'Кам\'янське', 'мукачево' => 'Мукачево', 'вышгород' => 'Вишгород', 'вишневое' => 'Вишневе'
	);

	public $error = '';      // текст останньої помилки для людини
	public $network = false; // true — Нова Пошта не відповіла (а не відмовила)
	public $warning = '';    // накладну створено, але менеджеру варто її перевірити
	private $key;
	private $log;
	private $front;

	public function __construct($config, $log = null, $front = true) {
		$this->key = trim((string)$config->get('shipping_tiarecolor_np_key'));
		$this->log = $log;
		$this->front = $front;
	}

	public function hasKey() {
		return $this->key !== '';
	}

	public function setKey($key) {
		$this->key = trim((string)$key);
	}

	/* ---------- Міста ---------- */

	/** Населені пункти за початком назви («Іванівка херсон» — з районом чи областю); null — довідник недоступний */
	public function cities($query, $limit = 20) {
		$query = $this->cityName(str_replace(',', ' ', $this->clean($query, 60)));

		if (mb_strlen($query) < 2) {
			return array();
		}

		$rows = $this->findCities($query);

		if ($rows === array()) {
			$low = mb_strtolower($query);

			foreach (self::$ru as $ru => $uk) {
				if (mb_strlen($low) >= 3 && mb_strpos($ru, $low) === 0) {
					$rows = $this->findCities($uk);
					break;
				}
			}
		}

		// «Біла Церква» знайшлася цілою; тут — назва й уточнення: шукаємо за назвою, решту слів — у районі й області
		$words = preg_split('/\s+/u', $query);

		for ($cut = count($words) - 1; $rows === array() && $cut > 0; $cut--) {
			$rows = $this->findCities(implode(' ', array_slice($words, 0, $cut)));

			if ($rows) {
				$rest = array_slice($words, $cut);
				$rows = array_values(array_filter($rows, function ($row) use ($rest) {
					foreach ($rest as $word) {
						if (mb_strpos($this->norm($row['text']), $this->norm($word)) === false) {
							return false;
						}
					}

					return true;
				}));
				break;
			}
		}

		return $rows === null ? null : array_slice($rows, 0, $limit);
	}

	private function findCities($name) {
		$data = $this->cached('city.' . mb_strtolower($name), 7 * self::DAY, function () use ($name) {
			$data = $this->directory('Address', 'searchSettlements', array('CityName' => $name, 'Limit' => '150', 'Page' => '1'));

			if ($data === null) {
				return null;
			}

			$out = array();

			foreach (isset($data[0]['Addresses']) ? (array)$data[0]['Addresses'] : array() as $row) {
				if (empty($row['DeliveryCity']) || empty($row['Ref'])) {
					continue;
				}

				$region = trim((string)$row['Region']);
				$code = isset($row['RegionTypesCode']) ? trim((string)$row['RegionTypesCode']) : 'р-н';
				$area = trim((string)$row['Area']);
				$town = $row['SettlementTypeCode'] == 'м.';
				$label = ($town ? '' : $row['SettlementTypeCode'] . ' ') . $row['MainDescription'];

				// в адресі замовлення: обласний центр — «Львів», «Ірпінь, Київська обл.», села — з районом і областю
				if (!$town || $region !== '') {
					$label .= ($region !== '' && !($town && $code == 'міськрада') ? ', ' . $region . ' ' . $code : '') . ($area !== '' ? ', ' . $area . ' обл.' : '');
				}

				$out[] = array(
					'ref'        => $row['DeliveryCity'],   // місто доставки: для села без відділень — найближче місто
					'settlement' => $row['Ref'],
					'name'       => $row['MainDescription'],
					'label'      => $label,
					'text'       => $row['Present'],
					'points'     => (int)$row['Warehouses'],
					'courier'    => !empty($row['AddressDeliveryAllowed']),
					'streets'    => !empty($row['StreetsAvailability']),
					'area'       => $area,
					'region'     => $region,
					'type'       => $row['SettlementTypeCode']
				);
			}

			// точна назва, далі — де більше відділень: «Львів» вище за «Львівське»
			$low = $this->norm($name);

			usort($out, function ($a, $b) use ($low) {
				return array($this->norm($a['name']) !== $low, -$a['points']) <=> array($this->norm($b['name']) !== $low, -$b['points']);
			});

			return $out;
		});

		return $data;
	}

	/**
	 * Місто з форми: за кодом зі списку або за назвою, якщо вона однозначна.
	 * array — знайдено; false — немає такого або їх кілька (текст в $this->error); null — довідник недоступний.
	 */
	public function city($text, $settlement = '') {
		$text = $this->clean($text, 120);
		$parts = explode(',', $text, 2);
		$name = $this->cityName($parts[0]);
		$rows = $this->cities($name, 150);

		if ($rows === null) {
			return null;
		}

		$low = $this->norm($text);

		// повна назва зі списку («с. Іванівка, … р-н, … обл.») важливіша за код: код міг лишитися від попереднього вибору
		foreach (array('label', 'text') as $key) {
			$same = array_values(array_filter($rows, function ($row) use ($key, $low) { return $this->norm($row[$key]) === $low; }));

			if (count($same) == 1) {
				return $same[0];
			}

			foreach ($same as $row) {
				if ($settlement !== '' && $row['settlement'] === $settlement) {
					return $row;
				}
			}
		}

		$same = array();

		foreach ($rows as $row) {
			if ($this->norm($row['name']) === $this->norm($name) || isset(self::$ru[mb_strtolower($name)]) && self::$ru[mb_strtolower($name)] === $row['name']) {
				$same[] = $row;
			}
		}

		// дописали район чи область: «Городок, Львівська»
		if (count($same) > 1 && isset($parts[1]) && trim($parts[1]) !== '') {
			$words = $this->words(preg_replace('/(^|\s)(р-н|район|обл|область|міськрада)\.?(?=\s|,|$)/iu', ' ', $parts[1]));
			$same = array_values(array_filter($same, function ($row) use ($words) {
				foreach ($words as $word) {
					if (mb_strpos($this->norm($row['text']), $word) === false) {
						return false;
					}
				}

				return true;
			}));
		} elseif ($settlement !== '') {
			foreach ($same as $row) {
				if ($row['settlement'] === $settlement) {
					return $row;
				}
			}
		}

		if (!$same) {
			$this->error = 'Не знайшли такого міста. Оберіть його зі списку.';

			return false;
		}

		usort($same, function ($a, $b) {
			return $b['points'] - $a['points'];
		});

		// «Київ» — це столиця, а не однойменне село; «Городок» — уже питання
		if (count($same) == 1 || $same[0]['points'] >= 50 && $same[0]['points'] >= 10 * max(1, $same[1]['points'])) {
			return $same[0];
		}

		$this->error = 'Є кілька населених пунктів з такою назвою. Оберіть потрібний зі списку.';

		return false;
	}

	// «м. Львів» → «Львів»
	private function cityName($text) {
		return trim(preg_replace('/^\s*(м|с|смт|с-ще|сел|селище|село|місто|г|пгт)(\.\s*|\s+)(?=\p{L})/iu', '', $text));
	}

	/* ---------- Відділення й поштомати ---------- */

	/**
	 * $city — рядок з cities(): потрібні settlement і ref. $kind: branch — відділення, locker — поштомати, any — і ті, й ті.
	 * У селі без відділень — відділення міста, з якого туди возять посилки: у назві стоїть це місто, у рядку — near.
	 * null — довідник недоступний.
	 */
	public function points($city, $kind, $query = '', $limit = 40) {
		if (!isset($city['settlement']) || !self::isRef($city['settlement'])) {
			return array();
		}

		$query = $this->clean($query, 60);
		$rows = array();

		if ($kind != 'locker') {
			$rows = $this->branches($city);

			if ($rows === null) {
				return null;
			}
		}

		if ($kind != 'branch') {
			$lockers = $this->lockers($city, $query);

			if ($lockers === null) {
				return null;
			}

			$rows = array_merge($rows, $lockers);
		}

		return array_slice($this->rank($rows, $query), 0, $limit);
	}

	/** Відділення з форми: за кодом зі списку, номером або адресою. Відповідь — як у city() */
	public function point($city, $kind, $text, $ref = '') {
		$text = $this->clean($text, 160);

		if ($text !== '' && preg_match($kind == 'locker' ? '/(?<!\p{L})(відділення|отделение)/iu' : '/(?<!\p{L})(поштомат|почтомат)/iu', $text) && !preg_match($kind == 'locker' ? '/(?<!\p{L})(поштомат|почтомат)/iu' : '/(?<!\p{L})(відділення|отделение|пункт)/iu', $text)) {
			$this->error = $kind == 'locker' ? 'Це відділення, а обрано доставку до поштомату. Змініть спосіб доставки або оберіть поштомат зі списку.' : 'Це поштомат, а обрано доставку до відділення. Змініть спосіб доставки або оберіть відділення зі списку.';

			return false;
		}

		// «12», «відд. 12», «НП 12», «Відділення №12, вул. Сяйво» — номер відділення; «Миру, 12» і «Лебедєва, 1, прим. №144» — адреса
		$number = '';

		if (preg_match('/^(.*?)(?:№|#|(?<!\p{L})N)\s*(\d{1,6})/iu', $text, $m) && !preg_match('/\d|(?<!\p{L})(вул|ул|просп|пр-т|бул|бульв|пров|пл|площа|шосе|наб|буд|корп|прим|кв|оф)(?!\p{L}{3,})/iu', $m[1])) {
			$number = $m[2];
		} elseif (preg_match('/^(?:(?:нова\s+пошта|нова\s+почта|новая\s+почта|нп|відділення|відд|від|отделение|отдел|отд|поштомат|почтомат|пункт|номер|ном)[\s.,:\-]*)*(\d{1,6})(?![\p{L}\d])/iu', $text, $m)) {
			$number = $m[1];
		}

		$rows = $kind == 'locker' ? $this->lockers($city, $number !== '' ? $number : $text) : $this->branches($city);

		if ($rows === null) {
			return null;
		}

		$low = $this->norm($text);
		$found = array();

		foreach ($rows as $row) {
			// назва зі списку без змін; код сам по собі не рахується: текст могли виправити, а код лишився
			if ($this->norm($this->clean($row['title'], 160)) === $low || ($ref !== '' && $row['ref'] === $ref && $text === '')) {
				return $row;
			}

			if ($number !== '' && (string)$row['number'] === $number) {
				$found[] = $row;
			}
		}

		if (!$found && $number === '' && mb_strlen($text) >= 4) {
			$found = $this->same($rows, $text) ?: array_slice($this->rank($rows, $text), 0, 2);
			$found = count($found) == 1 && !$this->same($found, $text) ? array() : $found;
		}

		$what = $kind == 'locker' ? 'поштомата' : 'відділення';

		// той самий номер в іншому місті або відділення переїхало: дописана адреса має збігатися з довідником
		if (count($found) == 1 && $number !== '') {
			$long = array_filter($this->words(preg_replace('/^.*?' . $number . '/us', '', $text, 1)), function ($w) { return mb_strlen($w) >= 4; });
			$same = !$long;

			foreach ($long as $word) {
				// від початку слова: «8 Березня» — це не «Набережна»
				$same = $same || preg_match('/(?<!\p{L})' . preg_quote(mb_substr($word, 0, 4), '/') . '/u', $this->norm($found[0]['title']));
			}

			if (!$same) {
				// «8 Березня, 5» — це адреса, а не відділення № 8
				$other = $this->same($kind == 'locker' ? (array)$this->lockers($city, $text) : $rows, $text);

				if (count($other) == 1) {
					return $other[0];
				}

				$this->error = 'Під № ' . $number . ' у цьому місті інша адреса: ' . trim(preg_replace('/^.*?№\s*\d+,\s*/u', '', $found[0]['title'])) . '. Оберіть потрібне зі списку.';

				return false;
			}
		}

		if (count($found) == 1) {
			return $found[0];
		}

		$this->error = $found ? 'За цією адресою кілька варіантів. Оберіть потрібний зі списку.' : 'Не знайшли такого ' . $what . ' в цьому місті. Оберіть його зі списку.';

		return false;
	}

	/* Введене вручну приймаємо без запитань, лише якщо збігаються цілі слова й номер будинку: «8 Березня, 5» — це не «Березняківська, 5-В» */
	private function same($rows, $text) {
		$words = $this->words($text);

		return array_values(array_filter($rows, function ($row) use ($words) {
			$address = preg_replace('/^.*?№\s*\d+,\s*/u', '', $this->norm($row['title']));

			foreach ($words as $word) {
				$sign = ctype_digit($word) ? '/(?<!\d)' . $word . '(?!\d|\s*[\-\/]?\s*\p{L}(?!\p{L}))/u' : '/(?<![\p{L}\d])' . preg_quote($word, '/') . '(?![\p{L}\d])/u';

				if (!preg_match($sign, $address)) {
					return false;
				}
			}

			return (bool)$words;
		}));
	}

	private function branches($city) {
		$load = function ($by, $ref) {
			return $this->cached('branches.' . $by . '.' . $ref, self::DAY, function () use ($by, $ref) {
				$out = array();

				foreach (self::$branch_types as $type) {
					for ($page = 1; $page <= 5; $page++) {
						$data = $this->directory('Address', 'getWarehouses', array($by => $ref, 'TypeOfWarehouseRef' => $type, 'Limit' => '1000', 'Page' => (string)$page, 'Language' => 'UA'), 15);

						if ($data === null) {
							return null;
						}

						foreach ($data as $row) {
							if ($item = $this->compact($row, $by == 'CityRef')) {
								$out[] = $item;
							}
						}

						if (count($data) < 1000) {
							break;
						}
					}
				}

				return $out;
			});
		};

		$rows = $load('SettlementRef', $city['settlement']);

		return $rows === array() && isset($city['ref']) && self::isRef($city['ref']) ? $load('CityRef', $city['ref']) : $rows;
	}

	// у великих містах тисячі поштоматів — шукаємо на боці Нової Пошти за найдовшим словом запиту, решту слів перевіряє rank()
	private function lockers($city, $query) {
		$word = '';

		foreach ($this->words($query) as $w) {
			if (mb_strlen($w) > mb_strlen($word)) {
				$word = $w;
			}
		}

		if (mb_strlen($word) < 2 && !ctype_digit($word)) {
			$word = '';
		}

		$load = function ($by, $ref, $word) {
			return $this->cached('lockers.' . $by . '.' . $ref . '.' . $word, self::DAY, function () use ($by, $ref, $word) {
				$props = array($by => $ref, 'TypeOfWarehouseRef' => self::POSTOMAT, 'Limit' => '500', 'Page' => '1', 'Language' => 'UA');

				if ($word !== '') {
					$props['FindByString'] = $word;
				}

				$data = $this->directory('Address', 'getWarehouses', $props, 12);

				if ($data === null) {
					return null;
				}

				$out = array();

				foreach ($data as $row) {
					if ($item = $this->compact($row, $by == 'CityRef')) {
						$out[] = $item;
					}
				}

				return $out;
			});
		};

		$rows = $load('SettlementRef', $city['settlement'], $word);

		// порожньо: слово не знайшлося чи поштоматів тут немає взагалі?
		if ($rows === array() && isset($city['ref']) && self::isRef($city['ref']) && ($word === '' || $load('SettlementRef', $city['settlement'], '') === array())) {
			$rows = $load('CityRef', $city['ref'], $word);
		}

		return $rows;
	}

	// «Відділення №12 (до 30 кг): вул. Сяйво, 13» → назва для списку й адреси замовлення, примітка, межа ваги
	private function compact($row, $near = false) {
		$text = trim(preg_replace('/\s+/u', ' ', (string)(isset($row['Description']) ? $row['Description'] : '')));
		$locker = isset($row['TypeOfWarehouse']) && $row['TypeOfWarehouse'] == self::POSTOMAT;
		$category = isset($row['CategoryOfWarehouse']) ? $row['CategoryOfWarehouse'] : '';

		if (empty($row['Ref']) || $text === '' || (isset($row['WarehouseStatus']) && $row['WarehouseStatus'] != 'Working') || !empty($row['DenyToSelect'])) {
			return null;
		}

		// склади інших компаній: посилку там не видають
		if (!$locker && (in_array($category, array('Fulfillment', 'OtherOperating')) || preg_match('/закритого типу|фулфілмент/iu', $text))) {
			return null;
		}

		// поштомати в під'їздах, офісах і на закритих територіях сторонній не відкриє: показуємо їх останніми й пояснюємо чому
		$only = '';

		foreach ($locker ? array('/для\s+(мешканц|жител)/iu' => 'лише для мешканців будинку', '/для\s+(працівник|співробітник|персонал|технолог)/iu' => 'лише для працівників', '/для\s+студент/iu' => 'лише для студентів', '/закрит(ого типу|а територія)/iu' => 'закрита територія') : array() as $sign => $name) {
			if (preg_match($sign, $text)) {
				$only = $name;
				break;
			}
		}

		$text = trim(preg_replace('/\s*\(\s*(?:тільки\s+)?для мешканців(?: під.їзду)?\s*\)?/iu', '', $text));
		$total = isset($row['TotalMaxWeightAllowed']) ? (float)$row['TotalMaxWeightAllowed'] : 0;
		$place = isset($row['PlaceMaxWeightAllowed']) ? (float)$row['PlaceMaxWeightAllowed'] : 0;

		if (preg_match('/^(.*?)\s*№\s*(\d+)\s*(?:\(([^):]*)\)?)?\s*:\s*(.+)$/u', $text, $m)) {
			$title = ($locker ? 'Поштомат' : trim($m[1])) . ' №' . $m[2] . ', ' . $m[4];
		} else {
			$title = $text;
		}

		// довідник обрізає довгі назви на 99 символах
		if (mb_substr_count($title, '(') > mb_substr_count($title, ')')) {
			$title .= '…)';
		}

		if ($near && !empty($row['CityDescription'])) {
			$title = trim(preg_replace('/\s*\(.*$/u', '', $row['CityDescription'])) . ', ' . $title;
		}

		if ($locker) {
			$note = $only;
		} else {
			$note = $total > 0 && $total <= 30 ? 'до ' . $total . ' кг' : ($place > 0 && $place <= 30 ? 'до ' . $place . ' кг на одне місце' : '');
		}

		return array('ref' => $row['Ref'], 'number' => (int)$row['Number'], 'title' => $title, 'note' => $note, 'locker' => $locker, 'home' => $only !== '', 'max' => $total, 'near' => $near);
	}

	private function rank($rows, $query) {
		$words = $this->words($query);

		if (!$words) {
			usort($rows, function ($a, $b) {
				return array($a['home'], $a['locker'], $a['number']) <=> array($b['home'], $b['locker'], $b['number']);
			});

			return $rows;
		}

		$out = array();
		$only_number = count($words) == 1 && ctype_digit($words[0]);

		foreach ($rows as $row) {
			$hay = $this->norm($row['title']);
			$score = 5;

			if ($only_number) {
				if ((string)$row['number'] === $words[0]) {
					$score = 0;
				} elseif (strpos((string)$row['number'], $words[0]) === 0) {
					$score = 1;
				} elseif (!preg_match('/(^|\D)' . $words[0] . '(\D|$)/', $hay)) {
					continue;
				}
			} else {
				foreach ($words as $word) {
					if (mb_strpos($hay, $word) === false) {
						continue 2;
					}
				}
			}

			$out[] = array(($score > 1 && $row['home'] ? 10 : 0) + $score, $row['number'], $row);
		}

		usort($out, function ($a, $b) {
			return array($a[0], $a[1]) <=> array($b[0], $b[1]);
		});

		return array_map(function ($r) { return $r[2]; }, $out);
	}

	/* ---------- Вулиці (кур'єр) ---------- */

	public function streets($settlement, $query, $limit = 12) {
		$query = $this->street($this->clean($query, 80));
		$query = trim($query['name']);

		if (!self::isRef($settlement) || mb_strlen($query) < 2) {
			return array();
		}

		$rows = $this->cached('streets.' . $settlement . '.' . mb_strtolower($query), 7 * self::DAY, function () use ($settlement, $query) {
			$data = $this->directory('Address', 'searchSettlementStreets', array('StreetName' => $query, 'SettlementRef' => $settlement, 'Limit' => '30'));

			if ($data === null) {
				return null;
			}

			$out = array();

			foreach (isset($data[0]['Addresses']) ? (array)$data[0]['Addresses'] : array() as $row) {
				$out[] = array('ref' => $row['SettlementStreetRef'], 'title' => $row['Present']);
			}

			return $out;
		});

		return $rows === null ? null : array_slice($rows, 0, $limit);
	}

	// «бульвар Лесі Українки (Печерськ)» → тип «бул» і назва «лесі українки, печерськ»: у довідниках вулиць і населених пунктів їх пишуть по-різному
	private function street($text) {
		static $types = array(
			'вул' => 'вул|вулиця|ул|улица', 'пров' => 'пров|провулок|пер|переулок', 'просп' => 'просп|проспект|пр-т|пр-кт', 'бул' => 'бул|бульв|бульвар|б-р',
			'пл' => 'пл|площа|площадь', 'наб' => 'наб|набережна', 'майдан' => 'майд|майдан', 'шосе' => 'шосе|ш', 'жм' => 'ж\/м|мікрорайон|мкрн|мкр',
			'узвіз' => 'узвіз', 'проїзд' => 'проїзд|пр-д', 'алея' => 'алея', 'тупик' => 'тупик|туп', 'лінія' => 'лінія', 'дорога' => 'дорога', 'в\'їзд' => 'в\'їзд', 'квартал' => 'квартал|кв-л'
		);

		$text = preg_replace('/\s*\(([^)]*)\)/u', ', $1', $this->norm($text));

		foreach ($types as $type => $names) {
			if (preg_match('/^(?:' . $names . ')(?:\.\s*|\s+)(?=[\p{L}\d])/u', $text, $m)) {
				return array('type' => $type, 'name' => trim(mb_substr($text, mb_strlen($m[0]))));
			}
		}

		return array('type' => '', 'name' => trim($text));
	}

	/** «вул. Хрещатик, 22, кв. 5» → вулиця (з типом), будинок, квартира */
	public static function parseAddress($text) {
		$text = trim(preg_replace('/\s+/u', ' ', $text), " ,\t");
		$flat = '';

		if (preg_match('/^(.*?)[,\s]+(?:кв|квартира|оф|офіс)\.?\s*№?\s*(\S+)\s*$/iu', $text, $m)) {
			$text = $m[1];
			$flat = $m[2];
		}

		$house = '(?:буд|будинок|д)?\.?\s*№?\s*(\d+[\p{L}\d\/\-]*(?:\s*(?:к|корп|корпус)\.?\s*\d+\p{L}?)?)';

		// «Лесі Українки, 26, під'їзд 2» — будинок одразу після коми; «Шевченка, Біличі, 5» — після назви району; інакше — останнє число
		$found = preg_match('/^((?:[^,]*\p{L}[\p{L}\s.\'’\-()]*?)(?:,\s*\p{L}[\p{L}\s.\'’\-]*)?)\s*,\s*' . $house . '(?:\s*,\s*(\d+\p{L}?)\s*$)?/iu', $text, $m)
			|| preg_match('/^(.*?\p{L}[^,]*?)[,\s]+' . $house . '(?:[,\s]+(\d+\p{L}?))?\s*$/iu', $text, $m);

		return array(
			'street' => mb_substr(trim($found ? $m[1] : $text, ' ,'), 0, 120),
			'house'  => $found ? mb_substr(trim($m[2]), 0, 20) : '',
			'flat'   => mb_substr($flat !== '' ? $flat : (!empty($m[3]) ? $m[3] : ''), 0, 20)
		);
	}

	/* ---------- Вартість ---------- */

	/** Орієнтовна вартість доставки, грн; null — не порахувати (немає міста відправлення або зв'язку) */
	public function price($from, $to, $kind, $weight, $cost) {
		if (!self::isRef($from) || !self::isRef($to)) {
			return null;
		}

		$weight = max(0.5, ceil((float)$weight * 2) / 2);
		$cost = max(300, (int)ceil((float)$cost / 100) * 100);

		$value = $this->cached('price.' . implode('.', array($from, $to, $kind, $weight, $cost)), self::DAY, function () use ($from, $to, $kind, $weight, $cost) {
			$data = $this->directory('InternetDocument', 'getDocumentPrice', array(
				'CitySender' => $from, 'CityRecipient' => $to, 'Weight' => (string)$weight, 'ServiceType' => self::serviceType($kind),
				'Cost' => (string)$cost, 'CargoType' => 'Parcel', 'SeatsAmount' => '1'
			), 5);

			return $data && isset($data[0]['Cost']) ? (float)$data[0]['Cost'] : null;
		});

		return $value ? (float)$value : null;
	}

	public static function serviceType($kind) {
		return $kind == 'locker' ? 'WarehousePostomat' : ($kind == 'courier' ? 'WarehouseDoors' : 'WarehouseWarehouse');
	}

	/* ---------- Відправник і накладні (потрібен ключ) ---------- */

	public function senders() {
		$data = $this->request('Counterparty', 'getCounterparties', array('CounterpartyProperty' => 'Sender', 'Page' => '1'));

		if (!is_array($data)) {
			return null;
		}

		return array_map(function ($row) {
			return array('ref' => $row['Ref'], 'name' => trim($row['Description'] . (!empty($row['OwnershipFormDescription']) ? ' (' . $row['OwnershipFormDescription'] . ')' : '')));
		}, $data);
	}

	public function contacts($sender) {
		$data = $this->request('Counterparty', 'getCounterpartyContactPersons', array('Ref' => $sender, 'Page' => '1'));

		if (!is_array($data)) {
			return null;
		}

		return array_map(function ($row) {
			return array('ref' => $row['Ref'], 'name' => $row['Description'], 'phone' => preg_replace('/\D/', '', (string)$row['Phones']));
		}, $data);
	}

	/**
	 * Накладна. $s — відправник: sender, contact, phone, city, point; $r — отримувач: lastname, firstname, phone, kind, city (рядок з cities()), point, street, house, flat;
	 * $c — посилка: weight, seats, cost, description, payer (Recipient / Sender), payment (Cash / NonCash), date, width, length, height.
	 */
	public function createDocument($s, $r, $c) {
		$phone = preg_replace('/\D/', '', $r['phone']);
		$seats = max(1, (int)$c['seats']);

		$props = array(
			'PayerType' => $c['payer'], 'PaymentMethod' => $c['payer'] == 'Sender' ? $c['payment'] : 'Cash', 'DateTime' => $c['date'], 'CargoType' => 'Parcel',
			'Weight' => (string)$c['weight'], 'ServiceType' => self::serviceType($r['kind']), 'SeatsAmount' => (string)$seats,
			'Description' => $c['description'], 'Cost' => (string)$c['cost'],
			'CitySender' => $s['city'], 'Sender' => $s['sender'], 'SenderAddress' => $s['point'], 'ContactSender' => $s['contact'], 'SendersPhone' => $s['phone'],
			'RecipientsPhone' => $phone
		);

		// розміри: для поштомата обов'язкові, для решти — щоб вартість рахувалася за об'ємом коробки, а не за замовчуванням
		$props['OptionsSeat'] = array_fill(0, $seats, array(
			'volumetricVolume' => (string)round($c['width'] * $c['length'] * $c['height'] / 1000000, 4), 'volumetricWidth' => (string)$c['width'],
			'volumetricLength' => (string)$c['length'], 'volumetricHeight' => (string)$c['height'], 'weight' => (string)round($c['weight'] / $seats, 2)
		));

		$street = $r['kind'] == 'courier' ? $this->findStreet($r['city'], $r['street']) : '';
		$this->warning = $r['kind'] == 'courier' && $street === '' && !empty($r['city']['points']) ? 'Вулиці «' . $r['street'] . '» немає в довіднику Нової Пошти, тож адресу передано текстом. Звірте її з покупцем: у назві може бути помилка.' : '';

		if ($street === null) {
			return null;
		}

		if ($r['kind'] == 'courier' && $street === '') {
			// вулиці немає в довіднику вулиць міста (села, райони в назві): адресу передаємо текстом
			$props += array(
				'NewAddress' => '1', 'RecipientCityName' => $r['city']['name'], 'RecipientArea' => $r['city']['area'], 'RecipientAreaRegions' => $r['city']['region'],
				'RecipientAddressName' => $r['street'], 'RecipientHouse' => $r['house'], 'RecipientFlat' => $r['flat'],
				'RecipientName' => trim($r['lastname'] . ' ' . $r['firstname']), 'RecipientType' => 'PrivatePerson'
			);
		} else {
			$person = $this->request('Counterparty', 'save', array(
				'FirstName' => $r['firstname'], 'MiddleName' => '', 'LastName' => $r['lastname'], 'Phone' => $phone, 'Email' => '',
				'CounterpartyType' => 'PrivatePerson', 'CounterpartyProperty' => 'Recipient'
			));

			if (!is_array($person) || empty($person[0]['Ref']) || empty($person[0]['ContactPerson']['data'][0]['Ref'])) {
				$this->error = $this->error ?: 'Нова Пошта не прийняла дані отримувача.';

				return null;
			}

			$address = $r['point'];

			if ($r['kind'] == 'courier') {
				$saved = $this->request('Address', 'save', array('CounterpartyRef' => $person[0]['Ref'], 'StreetRef' => $street, 'BuildingNumber' => $r['house'], 'Flat' => $r['flat']));

				if (!is_array($saved) || empty($saved[0]['Ref'])) {
					$this->error = $this->error ?: 'Нова Пошта не прийняла адресу отримувача.';

					return null;
				}

				$address = $saved[0]['Ref'];
			}

			$props += array('CityRecipient' => $r['city']['ref'], 'Recipient' => $person[0]['Ref'], 'RecipientAddress' => $address, 'ContactRecipient' => $person[0]['ContactPerson']['data'][0]['Ref']);
		}

		$doc = $this->request('InternetDocument', 'save', $props, 30);

		if (!is_array($doc) || empty($doc[0]['IntDocNumber'])) {
			// відповідь не дійшла, але накладну могли створити
			$this->error = $this->network ? 'Нова Пошта не відповіла вчасно. Перевірте в її кабінеті, чи не з’явилася накладна, і лише тоді створюйте ще раз.' : ($this->error ?: 'Нова Пошта не створила накладну.');

			return null;
		}

		return array('number' => $doc[0]['IntDocNumber'], 'ref' => $doc[0]['Ref'], 'cost' => (float)$doc[0]['CostOnSite'], 'date' => $doc[0]['EstimatedDeliveryDate']);
	}

	// код вулиці в довіднику міста; '' — точного збігу немає; null — Нова Пошта не відповіла. «Просп. Шевченка» й «вул. Шевченка» — різні адреси, тож тип теж має збігтися
	private function findStreet($city, $text) {
		// у село без відділень посилки возять із сусіднього міста, і ref — код того міста: його вулиці тут ні до чого
		if (empty($city['points'])) {
			return '';
		}

		$need = $this->street($text);
		$main = trim(preg_replace('/,.*$/u', '', $need['name']));
		$rows = $this->request('Address', 'getStreet', array('CityRef' => $city['ref'], 'FindByString' => $main, 'Page' => '1', 'Limit' => '100'));

		if (!is_array($rows)) {
			return $this->network ? null : '';
		}

		$exact = $close = array();

		foreach ($rows as $row) {
			$have = $this->street((isset($row['StreetsType']) ? $row['StreetsType'] . ' ' : '') . $row['Description']);

			if ($need['type'] !== '' && $have['type'] !== $need['type']) {
				continue;
			}

			if ($have['name'] === $need['name']) {
				$exact[] = $row['Ref'];
			} elseif ($main === $need['name'] && trim(preg_replace('/,.*$/u', '', $have['name'])) === $main) {
				$close[] = $row['Ref'];   // «просп. Науки» і «просп. Науки (Леніна)»
			}
		}

		return count($exact) == 1 ? $exact[0] : (!$exact && count($close) == 1 ? $close[0] : '');
	}

	public function deleteDocument($ref) {
		return is_array($this->request('InternetDocument', 'delete', array('DocumentRefs' => array($ref))));
	}

	/** Чи знає Нова Пошта цю накладну: false — видалена або такого номера немає; null — невідомо */
	public function exists($number) {
		$rows = $this->request('TrackingDocument', 'getStatusDocuments', array('Documents' => array(array('DocumentNumber' => (string)$number, 'Phone' => ''))));

		return is_array($rows) && isset($rows[0]['StatusCode']) ? !in_array((string)$rows[0]['StatusCode'], array('2', '3'), true) : null;
	}

	/** Чому відділення чи поштомат не прийме цю посилку; '' — прийме. $size — сторони коробки, см */
	public function refuses($point, $weight, $seats, $size, $cost) {
		$what = $point['locker'] ? 'Поштомат приймає' : 'Це відділення приймає';

		if ($point['max'] > 0 && $weight / $seats > $point['max']) {
			return $what . ' посилки до ' . $point['max'] . ' кг. Оберіть інше відділення або зменште вагу.';
		}

		if (!$point['locker']) {
			return '';
		}

		rsort($size);

		foreach (self::LOCKER_SIZE as $i => $limit) {
			if ($size[$i] > $limit) {
				return 'Коробка завелика для поштомата: він приймає до ' . implode(' × ', self::LOCKER_SIZE) . ' см. Оберіть відділення або зменште розміри.';
			}
		}

		if ($seats > 1) {
			return 'У поштомат можна відправити лише одне місце. Оберіть відділення або зробіть окрему накладну на кожну коробку.';
		}

		return $cost > self::LOCKER_COST ? 'Поштомат приймає посилки з оголошеною вартістю до ' . number_format(self::LOCKER_COST, 0, '', ' ') . ' грн. Оберіть відділення.' : '';
	}

	/** PDF накладної або наклейки 100×100 — через сайт, щоб ключ API не потрапляв в адресу сторінки в браузері менеджера */
	public function pdf($ref, $label = true) {
		if (!self::isRef($ref) || !$this->hasKey()) {
			return null;
		}

		$base = defined('TC_NP_PRINT') ? TC_NP_PRINT : self::PRINT_URL;
		$ch = curl_init($base . ($label ? 'printMarking100x100' : 'printDocument') . '/orders[]/' . $ref . '/type/pdf/apiKey/' . rawurlencode($this->key));
		curl_setopt_array($ch, array(CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 3, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 25));
		$body = curl_exec($ch);

		return is_string($body) && strpos($body, '%PDF') === 0 ? $body : null;
	}

	/* ---------- Запити ---------- */

	public static function isRef($ref) {
		return is_string($ref) && (bool)preg_match('/^[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}$/i', $ref);
	}

	// довідник: з ключем, а якщо ключ недійсний — без нього (довідники відкриті)
	private function directory($model, $method, $props, $timeout = 6) {
		$data = $this->request($model, $method, $props, $timeout);

		if (!is_array($data) && !$this->network && $this->key !== '') {
			$key = $this->key;
			$this->key = '';
			$data = $this->request($model, $method, $props, $timeout);
			$this->key = $key;
		}

		return is_array($data) ? $data : null;
	}

	/** Масив data або null; причина — в $this->error */
	public function request($model, $method, $props = array(), $timeout = 12) {
		$this->error = '';
		$this->network = false;

		$pause = DIR_CACHE . 'tcnp.down';

		if ($this->front && is_file($pause) && filemtime($pause) > time() - 60) {
			$this->network = true;

			return null;
		}

		$ch = curl_init(defined('TC_NP_API') ? TC_NP_API : self::URL);
		curl_setopt_array($ch, array(
			CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 4, CURLOPT_TIMEOUT => $timeout, CURLOPT_ENCODING => '',
			CURLOPT_HTTPHEADER => array('Content-Type: application/json'),
			CURLOPT_POSTFIELDS => json_encode(array('apiKey' => $this->key, 'modelName' => $model, 'calledMethod' => $method, 'methodProperties' => $props ?: new stdClass()), JSON_UNESCAPED_UNICODE)
		));
		$body = curl_exec($ch);
		$json = is_string($body) ? json_decode($body, true) : null;

		if (!is_array($json)) {
			$this->network = true;
			$this->error = 'Нова Пошта зараз не відповідає. Спробуйте за кілька хвилин.';
			@touch($pause);
			$this->write($method . ': ' . (curl_error($ch) ?: 'HTTP ' . curl_getinfo($ch, CURLINFO_HTTP_CODE)));

			return null;
		}

		if (empty($json['success'])) {
			$this->error = $this->human(isset($json['errors']) ? (array)$json['errors'] : array(), isset($json['errorCodes']) ? (array)$json['errorCodes'] : array());
			$this->write($method . ': ' . implode('; ', array_map(function ($e) { return is_string($e) ? $e : json_encode($e, JSON_UNESCAPED_UNICODE); }, (array)$json['errors'])));

			return null;
		}

		return isset($json['data']) ? (array)$json['data'] : array();
	}

	private function human($errors, $codes) {
		$text = implode('; ', array_filter(array_map(function ($e) { return is_string($e) ? $e : ''; }, $errors)));

		if (in_array('20000101582', $codes) || in_array('20000200068', $codes) || preg_match('/api ?key|user is undefined/i', $text)) {
			return $this->key === '' ? 'Не вказано ключ API Нової Пошти.' : 'Ключ API Нової Пошти не підійшов або його строк дії закінчився.';
		}

		return 'Нова Пошта відповіла: ' . ($text !== '' ? $text : 'невідома помилка') . '.';
	}

	private function write($text) {
		if ($this->log) {
			$this->log->write('Tiarecolor, Нова Пошта: ' . $text);
		}
	}

	/* ---------- Дрібне ---------- */

	private function cached($name, $ttl, $load) {
		$file = DIR_CACHE . 'tcnp.' . md5($name) . '.json';
		$fresh = is_file($file) && filemtime($file) > time() - $ttl;

		if ($fresh) {
			$data = json_decode((string)file_get_contents($file), true);

			if ($data !== null) {
				return $data;
			}
		}

		$data = $load();

		if ($data !== null) {
			@file_put_contents($file, json_encode($data, JSON_UNESCAPED_UNICODE), LOCK_EX);

			if (mt_rand(1, 200) == 1) {
				foreach (glob(DIR_CACHE . 'tcnp.*.json') ?: array() as $old) {
					if (filemtime($old) < time() - 30 * self::DAY) {
						@unlink($old);
					}
				}
			}

			return $data;
		}

		// Нова Пошта не відповідає — краще вчорашній список, ніж ніякого
		return is_file($file) ? json_decode((string)file_get_contents($file), true) : null;
	}

	// телефони ставлять «’», а в довіднику «Кам'янець» — з прямим апострофом
	private function clean($text, $max) {
		$text = str_replace(array('’', 'ʼ', '`', '‘', '´'), "'", html_entity_decode((string)$text, ENT_QUOTES, 'UTF-8'));

		return mb_substr(trim(preg_replace('/\s+/u', ' ', preg_replace('/[^\p{L}\p{N}\s\'".,:;№#()\/\-]/u', ' ', $text))), 0, $max);
	}

	private function norm($text) {
		return mb_strtolower(trim(preg_replace('/\s+/u', ' ', str_replace(array('’', 'ʼ', '`'), "'", (string)$text))));
	}

	private function words($text) {
		$text = preg_replace('/(^|\s)(відділення|отделение|поштомат|почтомат|вул|вулиця|ул|просп|проспект|бульв|пров|буд|будинок|дом)\.?(?=\s|$)/u', ' ', $this->norm($text));

		return array_values(array_filter(preg_split('/[\s,.:;№#()"]+/u', $text), 'strlen'));
	}
}
