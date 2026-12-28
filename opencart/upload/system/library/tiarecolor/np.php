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
		$query = trim(preg_replace('/^(м|с|смт|сел|селище|село|місто|г|пгт)\.?\s+/iu', '', str_replace(',', ' ', $this->clean($query, 60))));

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
				$area = trim((string)$row['Area']);
				$town = $row['SettlementTypeCode'] == 'м.';

				$out[] = array(
					'ref'        => $row['DeliveryCity'],
					'settlement' => $row['Ref'],
					'name'       => $row['MainDescription'],
					// в адресі замовлення: обласний центр — «Львів», решта — з районом і областю
					'label'      => ($town ? '' : $row['SettlementTypeCode'] . ' ') . $row['MainDescription'] . ($town && $region === '' ? '' : ($region !== '' ? ', ' . $region . ' р-н' : '') . ($area !== '' ? ', ' . $area . ' обл.' : '')),
					'text'       => $row['Present'],
					'points'     => (int)$row['Warehouses'],
					'courier'    => !empty($row['AddressDeliveryAllowed'])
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
		$name = trim(preg_replace('/^(м|с|смт|сел|селище|село|місто|г|пгт)\.?\s+/iu', '', $parts[0]));
		$rows = $this->cities($name, 150);

		if ($rows === null) {
			return null;
		}

		foreach ($rows as $row) {
			if ($settlement !== '' && $row['settlement'] === $settlement) {
				return $row;
			}
		}

		$same = array();

		foreach ($rows as $row) {
			if ($this->norm($row['label']) === $this->norm($text) || $this->norm($row['text']) === $this->norm($text)) {
				return $row;
			}

			if ($this->norm($row['name']) === $this->norm($name) || isset(self::$ru[mb_strtolower($name)]) && self::$ru[mb_strtolower($name)] === $row['name']) {
				$same[] = $row;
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

	/* ---------- Відділення й поштомати ---------- */

	/** $kind: branch — відділення, locker — поштомати, any — і ті, й ті; null — довідник недоступний */
	public function points($city, $kind, $query = '', $limit = 40) {
		if (!self::isRef($city)) {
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
		$number = preg_match('/(?:№|#|N)\s*(\d{1,6})/iu', $text, $m) || preg_match('/^\D{0,14}(\d{1,6})(?:\D|$)/u', $text, $m) ? $m[1] : '';
		$rows = $kind == 'locker' ? $this->lockers($city, $number !== '' ? $number : $text) : $this->branches($city);

		if ($rows === null) {
			return null;
		}

		$found = array();

		foreach ($rows as $row) {
			if ($ref !== '' && $row['ref'] === $ref) {
				return $row;
			}

			if ($number !== '' && (string)$row['number'] === $number) {
				$found[] = $row;
			}
		}

		if (!$found && $number === '' && mb_strlen($text) >= 4) {
			$found = $this->rank($rows, $text);
		}

		// той самий номер в іншому місті або відділення переїхало: дописана адреса має збігатися з довідником
		if (count($found) == 1 && $number !== '') {
			$long = array_filter($this->words(preg_replace('/^.*?' . $number . '/us', '', $text, 1)), function ($w) { return mb_strlen($w) >= 4; });
			$same = !$long;

			foreach ($long as $word) {
				$same = $same || mb_strpos($this->norm($found[0]['title'] . ' ' . $found[0]['note']), mb_substr($word, 0, 4)) !== false;
			}

			if (!$same) {
				$this->error = 'У цьому місті під № ' . $number . ' інша адреса: ' . trim(preg_replace('/^[^,]*,\s*/u', '', $found[0]['title'])) . '. Оберіть потрібне зі списку.';

				return false;
			}
		}

		if (count($found) == 1) {
			return $found[0];
		}

		$what = $kind == 'locker' ? 'поштомата' : 'відділення';
		$this->error = $found ? 'За цією адресою кілька варіантів. Оберіть потрібний зі списку.' : 'Не знайшли такого ' . $what . ' в цьому місті. Оберіть його зі списку.';

		return false;
	}

	private function branches($city) {
		return $this->cached('branches.' . $city, self::DAY, function () use ($city) {
			$out = array();

			foreach (self::$branch_types as $type) {
				for ($page = 1; $page <= 5; $page++) {
					$data = $this->directory('Address', 'getWarehouses', array('CityRef' => $city, 'TypeOfWarehouseRef' => $type, 'Limit' => '1000', 'Page' => (string)$page, 'Language' => 'UA'), 15);

					if ($data === null) {
						return null;
					}

					foreach ($data as $row) {
						if ($item = $this->compact($row)) {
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

		return $this->cached('lockers.' . $city . '.' . $word, self::DAY, function () use ($city, $word) {
			$props = array('CityRef' => $city, 'TypeOfWarehouseRef' => self::POSTOMAT, 'Limit' => '500', 'Page' => '1', 'Language' => 'UA');

			if ($word !== '') {
				$props['FindByString'] = $word;
			}

			$data = $this->directory('Address', 'getWarehouses', $props, 12);

			if ($data === null) {
				return null;
			}

			$out = array();

			foreach ($data as $row) {
				if ($item = $this->compact($row)) {
					$out[] = $item;
				}
			}

			return $out;
		});
	}

	// «Відділення №12 (до 30 кг): вул. Сяйво, 13» → назва для списку й адреси замовлення + примітка
	private function compact($row) {
		if (empty($row['Ref']) || (isset($row['WarehouseStatus']) && $row['WarehouseStatus'] != 'Working') || !empty($row['DenyToSelect']) || (isset($row['CategoryOfWarehouse']) && $row['CategoryOfWarehouse'] == 'Fulfillment')) {
			return null;
		}

		$text = trim(preg_replace('/\s+/u', ' ', (string)$row['Description']));
		$locker = $row['TypeOfWarehouse'] == self::POSTOMAT;
		$home = (bool)preg_match('/ТІЛЬКИ ДЛЯ МЕШКАНЦІВ/u', $text);
		$text = trim(preg_replace('/\s*\(\s*ТІЛЬКИ ДЛЯ МЕШКАНЦІВ\s*\)/u', '', $text));
		$note = $home ? 'лише для мешканців будинку' : '';

		if (preg_match('/^(.*?)\s*№\s*(\d+)\s*(?:\(([^)]*)\))?\s*:\s*(.+)$/u', $text, $m)) {
			$type = $locker ? 'Поштомат' : trim($m[1]);
			$title = $type . ' №' . $m[2] . ', ' . $m[4];
			$note = $note !== '' ? $note : trim($m[3]);
		} else {
			$title = $text;
		}

		return array('ref' => $row['Ref'], 'number' => (int)$row['Number'], 'title' => $title, 'note' => $note, 'locker' => $locker, 'home' => $home);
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
		$query = $this->clean(preg_replace('/^(вул|вулиця|просп|проспект|пр-т|бульв|бульвар|б-р|пров|провулок|пл|площа|шосе|ул|улица)\.?\s+/iu', '', $this->clean($query, 80)), 60);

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
				$out[] = array('ref' => $row['SettlementStreetRef'], 'title' => $row['Present'], 'name' => $row['SettlementStreetDescription'], 'note' => '');
			}

			return $out;
		});

		return $rows === null ? null : array_slice($rows, 0, $limit);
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
	 * Накладна. $s — відправник: sender, contact, phone, city, point; $r — отримувач: lastname, firstname, phone, kind, city, point, street, house, flat;
	 * $c — посилка: weight, seats, cost, description, payer (Recipient / Sender), payment (Cash / NonCash), date, width, length, height.
	 */
	public function createDocument($s, $r, $c) {
		$phone = preg_replace('/\D/', '', $r['phone']);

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
			$street = $this->request('Address', 'getStreet', array('CityRef' => $r['city'], 'FindByString' => $r['street'], 'Page' => '1'));

			if (!is_array($street) || !$street) {
				$this->error = $this->error ?: 'Нова Пошта не знайшла вулицю «' . $r['street'] . '» у цьому місті.';

				return null;
			}

			$pick = $street[0];

			foreach ($street as $row) {
				if ($this->norm($row['Description']) === $this->norm($r['street'])) {
					$pick = $row;
					break;
				}
			}

			$saved = $this->request('Address', 'save', array('CounterpartyRef' => $person[0]['Ref'], 'StreetRef' => $pick['Ref'], 'BuildingNumber' => $r['house'], 'Flat' => $r['flat']));

			if (!is_array($saved) || empty($saved[0]['Ref'])) {
				$this->error = $this->error ?: 'Нова Пошта не прийняла адресу отримувача.';

				return null;
			}

			$address = $saved[0]['Ref'];
		}

		$props = array(
			'PayerType' => $c['payer'], 'PaymentMethod' => $c['payer'] == 'Sender' ? $c['payment'] : 'Cash', 'DateTime' => $c['date'], 'CargoType' => 'Parcel',
			'Weight' => (string)$c['weight'], 'ServiceType' => self::serviceType($r['kind']), 'SeatsAmount' => (string)$c['seats'],
			'Description' => $c['description'], 'Cost' => (string)$c['cost'],
			'CitySender' => $s['city'], 'Sender' => $s['sender'], 'SenderAddress' => $s['point'], 'ContactSender' => $s['contact'], 'SendersPhone' => $s['phone'],
			'CityRecipient' => $r['city'], 'Recipient' => $person[0]['Ref'], 'RecipientAddress' => $address, 'ContactRecipient' => $person[0]['ContactPerson']['data'][0]['Ref'], 'RecipientsPhone' => $phone
		);

		// розміри: для поштомата обов'язкові, для решти — щоб вартість рахувалася за об'ємом коробки, а не за замовчуванням
		$props['OptionsSeat'] = array_fill(0, max(1, (int)$c['seats']), array(
			'volumetricVolume' => (string)round($c['width'] * $c['length'] * $c['height'] / 1000000, 4), 'volumetricWidth' => (string)$c['width'],
			'volumetricLength' => (string)$c['length'], 'volumetricHeight' => (string)$c['height'], 'weight' => (string)round($c['weight'] / max(1, (int)$c['seats']), 2)
		));

		$doc = $this->request('InternetDocument', 'save', $props, 20);

		if (!is_array($doc) || empty($doc[0]['IntDocNumber'])) {
			$this->error = $this->error ?: 'Нова Пошта не створила накладну.';

			return null;
		}

		return array('number' => $doc[0]['IntDocNumber'], 'ref' => $doc[0]['Ref'], 'cost' => (float)$doc[0]['CostOnSite'], 'date' => $doc[0]['EstimatedDeliveryDate']);
	}

	public function deleteDocument($ref) {
		return is_array($this->request('InternetDocument', 'delete', array('DocumentRefs' => array($ref))));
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

		if ($this->front && is_file($pause) && filemtime($pause) > time() - 90) {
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
