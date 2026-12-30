<?php
/**
 * Tiarecolor — інформаційні сторінки з вёрстки як набір полів (замість HTML в описі статті).
 * Схема полів — тут; вміст за замовчуванням (з вёрстки) — pages/<ключ>.json; збережений вміст — таблиця oc_tiarecolor_page.
 * Ключі збігаються з налаштуванням теми «Сторінки»: яка стаття (information_id) — «Про компанію», «Доставка» тощо.
 *
 * Типи полів: text — рядок; textarea — кілька рядків (Enter = новий рядок); rich — візуальний редактор;
 * image — фото з менеджера зображень; link — посилання (адреса сайту або повна URL); icon — іконка зі списку;
 * topic — тема з поля «Теми» (FAQ); list — повторювані блоки з власними полями.
 * Значення зберігаються так, як їх подає OpenCart після форми (HTML-символи закодовані).
 * У будь-якому тексті працюють підстановки з налаштувань теми: {сума} і {сума_майстрам} — від якої суми доставка безкоштовна
 * (покупцям / майстрам), {кешбек} — відсоток реферальної програми, {знижка} — найбільша накопичувальна знижка покупців,
 * {мінімум_майстра} — від якої суми діють ціни майстра (не задана — речення з нею не показується).
 */
class TiarecolorPages {
	public static function icons() {
		return array(
			'info-truck' => 'Доставка (вантажівка)', 'info-calendar' => 'Календар', 'info-card' => 'Картка', 'info-shield' => 'Щит / безпека',
			'info-return' => 'Повернення', 'info-ask' => 'Питання', 'info-xcircle' => 'Заборона', 'info-warning' => 'Увага',
			'loy-piggy' => 'Скарбничка', 'loy-wallet' => 'Гаманець', 'loy-userplus' => 'Запросити друга', 'loy-coins' => 'Монети',
			'loy-calendar' => 'Календар (бонуси)', 'loy-alert' => 'Знак оклику', 'loy-gift' => 'Подарунок',
			'mp-gift' => 'Подарунок (майстри)', 'mp-pct' => 'Відсоток', 'mp-piggy' => 'Скарбничка (майстри)',
			'adv-truck' => 'Доставка (переваги)', 'adv-chat' => 'Консультація', 'adv-shield' => 'Оригінальна продукція', 'adv-gift' => 'Бонуси', 'adv-card' => 'Онлайн-оплата'
		);
	}

	public static function labels() {
		return array(
			'about' => 'Про компанію', 'delivery' => 'Доставка і оплата', 'returns' => 'Обмін і повернення', 'faq' => 'Часті питання',
			'loyalty' => 'Система лояльності', 'masters' => 'Для майстрів', 'offer' => 'Публічна оферта', 'privacy' => 'Політика конфіденційності'
		);
	}

	public static function schema($key) {
		$f = function ($k, $t, $l, $e = array()) {
			return TiarecolorPages::field($k, $t, $l, $e);
		};

		$info = array(
			$f('title', 'text', 'Заголовок (H1)'),
			$f('subtitle', 'textarea', 'Підзаголовок'),
			$f('sections', 'list', 'Розділи', array('item' => 'Розділ', 'fields' => array(
				$f('icon', 'icon', 'Іконка'),
				$f('title', 'text', 'Заголовок розділу'),
				$f('text', 'rich', 'Текст'),
				$f('image', 'image', 'Логотип / фото праворуч від тексту', array('help' => 'Необов’язково. Як логотип «Нової Пошти» в розділі доставки.')),
				$f('steps', 'list', 'Кроки (необов’язково)', array('item' => 'Крок', 'help' => 'Нумеровані кроки 01 → 02 → 03 замість тексту.', 'fields' => array(
					$f('title', 'text', 'Назва кроку'),
					$f('text', 'textarea', 'Опис')
				)))
			)))
		);

		$legal = array(
			$f('title', 'text', 'Заголовок (H1)'),
			$f('subtitle', 'textarea', 'Підзаголовок'),
			$f('date', 'text', 'Редакція від', array('help' => 'Дата у форматі 10.12.2026. Порожньо — рядок не показується.')),
			$f('notice', 'textarea', 'Попередження над текстом', array('help' => 'Жовта плашка («Тестовий текст…»). Порожньо — не показується.')),
			$f('sections', 'list', 'Розділи', array('item' => 'Розділ', 'help' => 'Зміст ліворуч складається із заголовків розділів автоматично.', 'fields' => array(
				$f('title', 'text', 'Заголовок розділу'),
				$f('text', 'rich', 'Текст')
			)))
		);

		$schemas = array(
			'about' => array(
				$f('eyebrow', 'text', 'Надзаголовок'),
				$f('title', 'textarea', 'Заголовок (H1)'),
				$f('hero', 'image', 'Головне фото', array('help' => '2140×700.')),
				$f('hero_alt', 'text', 'Опис головного фото (alt)'),
				$f('intro_title', 'text', 'Заголовок вступу'),
				$f('intro_text', 'rich', 'Текст вступу'),
				$f('stats', 'list', 'Цифри', array('item' => 'Цифра', 'help' => 'Біля кожної цифри — фото 580×332 (необов’язково). Остання цифра — велика.', 'fields' => array(
					$f('value', 'text', 'Число', array('placeholder' => '500+')),
					$f('label', 'text', 'Підпис'),
					$f('image', 'image', 'Фото після цифри')
				))),
				$f('story_image', 'image', 'Історія: вертикальне фото', array('help' => 'Вертикальне, 660×854.')),
				$f('story_text', 'rich', 'Історія: текст'),
				$f('story_button', 'text', 'Історія: текст кнопки'),
				$f('story_href', 'link', 'Історія: посилання кнопки'),
				$f('story_image2', 'image', 'Історія: горизонтальне фото', array('help' => 'Горизонтальне, 660×436.')),
				$f('mission', 'textarea', 'Місія (великий текст унизу)'),
				$f('advantages', 'list', 'Переваги (смуга внизу)', array('item' => 'Перевага', 'fields' => array(
					$f('icon', 'icon', 'Іконка'),
					$f('text', 'textarea', 'Текст'),
					$f('href', 'link', 'Посилання (необов’язково)')
				)))
			),
			'delivery' => $info,
			'returns'  => $info,
			'faq' => array(
				$f('title', 'text', 'Заголовок (H1)'),
				$f('subtitle', 'textarea', 'Підзаголовок'),
				$f('topics', 'list', 'Теми (кнопки-фільтри)', array('item' => 'Тема', 'help' => 'Нову тему можна обрати в питаннях після збереження.', 'fields' => array(
					$f('name', 'text', 'Назва теми')
				))),
				$f('items', 'list', 'Питання', array('item' => 'Питання', 'fields' => array(
					$f('question', 'text', 'Питання'),
					$f('answer', 'rich', 'Відповідь'),
					$f('topic', 'topic', 'Тема'),
					$f('topic2', 'topic', 'Друга тема (необов’язково)')
				)))
			),
			'loyalty' => array(
				$f('title', 'text', 'Заголовок (H1)'),
				$f('text', 'textarea', 'Текст на банері'),
				$f('button', 'text', 'Текст кнопки'),
				$f('href', 'link', 'Посилання кнопки'),
				$f('image', 'image', 'Банер (комп’ютер)', array('help' => '2140×700, текст ліворуч — лишайте там спокійне тло.')),
				$f('image_m', 'image', 'Банер (телефон)', array('help' => 'Горизонтальний, 1500×840, головне — по центру. Порожньо — береться банер для комп’ютера.')),
				$f('referral_label', 'text', 'Програма 1: назва', array('help' => 'Дві картки під банером — щоб одразу було видно, що це дві окремі програми.')),
				$f('referral_short', 'text', 'Програма 1: коротко'),
				$f('levels_label', 'text', 'Програма 2: назва'),
				$f('levels_short', 'text', 'Програма 2: коротко'),
				$f('steps_title', 'text', 'Реферальна програма: заголовок'),
				$f('steps_lead', 'textarea', 'Реферальна програма: вступ'),
				$f('steps', 'list', 'Реферальна програма: кроки', array('item' => 'Крок', 'fields' => array(
					$f('icon', 'icon', 'Іконка'),
					$f('title', 'text', 'Назва'),
					$f('text', 'textarea', 'Опис')
				))),
				$f('terms_title', 'text', 'Реферальна програма: заголовок умов'),
				$f('terms_lead', 'textarea', 'Реферальна програма: вступ до умов'),
				$f('terms', 'list', 'Реферальна програма: умови', array('item' => 'Умова', 'fields' => array(
					$f('icon', 'icon', 'Іконка'),
					$f('title', 'text', 'Назва'),
					$f('text', 'textarea', 'Опис')
				))),
				$f('levels_title', 'text', 'Накопичувальна знижка: заголовок', array('help' => 'Рівні, відсотки й назви рівнів — з налаштувань теми → «Бонуси й майстри» → «Накопичувальна знижка»: ті самі, що діють у кошику.')),
				$f('levels_lead', 'textarea', 'Накопичувальна знижка: вступ'),
				$f('levels_word', 'text', 'Підпис під відсотком', array('placeholder' => 'знижка'))
			),
			'masters' => array(
				$f('title', 'text', 'Заголовок (H1)'),
				$f('text', 'textarea', 'Текст на банері'),
				$f('button', 'text', 'Текст кнопки'),
				$f('href', 'link', 'Посилання кнопки'),
				$f('image', 'image', 'Банер (комп’ютер)', array('help' => '2140×700.')),
				$f('image_m', 'image', 'Банер (телефон)', array('help' => 'Горизонтальний, 1500×840, головне — по центру. Порожньо — береться банер для комп’ютера.')),
				$f('perks', 'list', 'Переваги', array('item' => 'Перевага', 'fields' => array(
					$f('icon', 'icon', 'Іконка'),
					$f('title', 'text', 'Назва'),
					$f('text', 'textarea', 'Опис')
				))),
				$f('steps_title', 'text', 'Заголовок «Як це працює»'),
				$f('steps', 'list', 'Кроки', array('item' => 'Крок', 'fields' => array(
					$f('title', 'textarea', 'Назва'),
					$f('text', 'textarea', 'Опис')
				))),
				$f('cta_title', 'text', 'Банер унизу: заголовок'),
				$f('cta_text', 'textarea', 'Банер унизу: текст'),
				$f('cta_button', 'text', 'Банер унизу: текст кнопки'),
				$f('cta_href', 'link', 'Банер унизу: посилання'),
				$f('cta_image', 'image', 'Банер унизу: фото (комп’ютер)', array('help' => '2140×490, текст ліворуч.')),
				$f('cta_image_m', 'image', 'Банер унизу: фото (телефон)', array('help' => '1500×760, головне — по центру.'))
			),
			'offer'   => $legal,
			'privacy' => $legal
		);

		return isset($schemas[$key]) ? $schemas[$key] : array();
	}

	public static function field($key, $type, $label, $extra = array()) {
		return array_merge(array('key' => $key, 'type' => $type, 'label' => $label), $extra);
	}

	public static function defaults($key) {
		$file = __DIR__ . '/pages/' . basename($key) . '.json';
		$data = is_file($file) ? json_decode(file_get_contents($file), true) : array();

		return is_array($data) ? $data : array();
	}

	/** Дані з форми → збережений формат (лише поля зі схеми; порожні блоки списку відкидаються). */
	public static function normalize($fields, $input) {
		$out = array();
		$input = is_array($input) ? $input : array();

		foreach ($fields as $field) {
			$value = isset($input[$field['key']]) ? $input[$field['key']] : '';

			if ($field['type'] == 'list') {
				$rows = array();

				foreach (is_array($value) ? $value : array() as $row) {
					$row = self::normalize($field['fields'], $row);

					if (self::filled($row)) {
						$rows[] = $row;
					}
				}

				$out[$field['key']] = $rows;
			} elseif ($field['type'] == 'icon') {
				$out[$field['key']] = is_string($value) && isset(self::icons()[$value]) ? $value : '';
			} elseif ($field['type'] == 'textarea') {
				$out[$field['key']] = trim(str_replace("\r\n", "\n", is_string($value) ? $value : ''));
			} else {
				$out[$field['key']] = is_string($value) ? trim($value) : '';
			}
		}

		return $out;
	}

	private static function filled($row) {
		foreach ($row as $key => $value) {
			if ($key == 'icon') {
				continue;
			}

			if (is_array($value) ? (bool)$value : $value !== '') {
				return true;
			}
		}

		return false;
	}

	/**
	 * Збережений формат → дані для шаблону сторінки на вітрині.
	 * $base — адреса сайту з / на кінці; $image — функція шлях → URL фото.
	 */
	public static function prepare($fields, $data, $base, $image) {
		$out = array();

		foreach ($fields as $field) {
			$value = isset($data[$field['key']]) ? $data[$field['key']] : ($field['type'] == 'list' ? array() : '');

			switch ($field['type']) {
				case 'list':
					$rows = array();

					foreach ((array)$value as $row) {
						$rows[] = self::prepare($field['fields'], (array)$row, $base, $image);
					}

					$out[$field['key']] = $rows;
					break;
				case 'textarea':
					$out[$field['key']] = preg_replace('/\r?\n/', "<br>\n", trim(html_entity_decode((string)$value, ENT_QUOTES, 'UTF-8')));
					break;
				case 'rich':
					$out[$field['key']] = self::absolute(html_entity_decode((string)$value, ENT_QUOTES, 'UTF-8'), $base);
					break;
				case 'image':
					$out[$field['key']] = $value !== '' ? call_user_func($image, $value) : '';
					break;
				case 'link':
					$out[$field['key']] = htmlspecialchars(self::url($value, $base), ENT_QUOTES, 'UTF-8');
					break;
				default:
					$out[$field['key']] = $value;
			}
		}

		return $out;
	}

	/** «katalog» → https://сайт/katalog; повні адреси, якорі, mailto:, tel: — як є. */
	public static function url($href, $base) {
		$href = trim(html_entity_decode((string)$href, ENT_QUOTES, 'UTF-8'));

		if ($href === '' || preg_match('#^([a-z][a-z0-9+.-]*:|//|\#)#i', $href)) {
			return $href;
		}

		return $base . ltrim($href, '/');
	}

	/** Відносні посилання й картинки в тексті з редактора → від кореня сайту (інакше ламаються на адресах зі слешем у кінці). */
	public static function absolute($html, $base) {
		return preg_replace_callback('#\b(href|src)=(["\'])(.*?)\2#i', function ($m) use ($base) {
			return $m[1] . '=' . $m[2] . TiarecolorPages::url($m[3], $base) . $m[2];
		}, $html);
	}
}
